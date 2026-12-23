<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Semester;

/** Menyalin data dari semester sebelumnya ke semester Draft. */
final class SalinSemesterService
{
    public const BAGIAN = [
        'kelas' => 'Kelas dan wali kelas',
        'anggota' => 'Anggota kelas',
        'sekretaris' => 'Sekretaris kelas',
        'jam' => 'Jam pelajaran',
        'jadwal' => 'Jadwal pelajaran',
    ];

    /** Bagian lain yang harus ikut disalin, atau sudah terisi. */
    public const SYARAT = ['anggota' => ['kelas'], 'sekretaris' => ['anggota'], 'jadwal' => ['kelas', 'jam']];

    /** Saat ganti tahun ajaran, siswa ditempatkan lewat kenaikan kelas. */
    private const LEWAT_KENAIKAN = ['anggota', 'sekretaris'];

    public function __construct(
        private readonly Database $db,
        private readonly SiswaService $siswa,
        private readonly AuditService $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $asal
     * @param array<string, mixed> $tujuan
     * @return array<string, array{label: string, jumlah: int, terisi: bool, bisa: bool, centang: bool}>
     */
    public function pilihan(array $asal, array $tujuan): array
    {
        $gantiTahun = $asal['tahun_ajaran'] !== $tujuan['tahun_ajaran'];
        $hasil = [];
        foreach (self::BAGIAN as $bagian => $label) {
            $jumlah = $this->jumlah($bagian, $asal['id']);
            $terisi = $this->jumlah($bagian, $tujuan['id']) > 0;
            $bisa = !$terisi && $jumlah > 0 && !($gantiTahun && in_array($bagian, self::LEWAT_KENAIKAN, true));
            $hasil[$bagian] = compact('label', 'jumlah', 'terisi', 'bisa') + ['centang' => $bisa && (!$gantiTahun || $bagian === 'jam')];
        }

        return $hasil;
    }

    /**
     * @param list<string> $dipilih
     * @return array<string, int> jumlah yang tersalin per bagian; bagian yang sudah terisi tidak ada di sini
     */
    public function salin(int $semesterId, array $dipilih): array
    {
        return $this->db->transaksi(function () use ($semesterId, $dipilih): array {
            $tujuan = $this->db->satu('SELECT * FROM semester WHERE id = ? FOR UPDATE', [$semesterId])
                ?? throw new AturanException('Semester tidak ditemukan. Mungkin sudah dihapus.');
            if ($tujuan['status'] !== 'draft') {
                throw new AturanException('Data hanya bisa disalin ke semester Draft.');
            }
            $asal = (new Semester($this->db))->sebelum($tujuan)
                ?? throw new AturanException('Belum ada semester sebelumnya yang bisa disalin.');

            // Urutan BAGIAN sudah sesuai ketergantungannya.
            $dipilih = array_values(array_intersect(array_keys(self::BAGIAN), $dipilih));
            if ($dipilih === []) {
                throw new AturanException('Belum ada bagian yang dicentang.');
            }
            $gantiTahun = $asal['tahun_ajaran'] !== $tujuan['tahun_ajaran'];
            $terisi = [];
            foreach (array_keys(self::BAGIAN) as $b) {
                $terisi[$b] = $this->jumlah($b, $semesterId) > 0;
            }
            foreach ($dipilih as $b) {
                if ($gantiTahun && in_array($b, self::LEWAT_KENAIKAN, true)) {
                    throw new AturanException(self::BAGIAN[$b] . ' tidak disalin saat ganti tahun ajaran. Tempatkan siswa lewat Kenaikan Kelas.');
                }
                foreach (self::SYARAT[$b] ?? [] as $syarat) {
                    if (!$terisi[$syarat] && !in_array($syarat, $dipilih, true)) {
                        throw new AturanException(self::BAGIAN[$b] . ' membutuhkan ' . mb_strtolower(self::BAGIAN[$syarat]) . '. Centang juga bagian itu.');
                    }
                }
            }

            $hasil = [];
            foreach ($dipilih as $b) {
                if ($terisi[$b]) {
                    continue;
                }
                $hasil[$b] = match ($b) {
                    'kelas' => $this->salinKelas($asal['id'], $semesterId),
                    'anggota' => $this->salinAnggota($asal['id'], $semesterId),
                    'sekretaris' => $this->salinSekretaris($asal['id'], $semesterId),
                    'jam' => $this->salinJam($asal, $semesterId),
                    'jadwal' => $this->salinJadwal($asal['id'], $semesterId),
                };
            }
            if (isset($hasil['anggota'])) {
                $this->siswa->urutkanAbsenSemester($semesterId);
            }
            if ($hasil !== []) {
                $this->audit->catat('salin_semester', 'semester', $semesterId, null, ['asal' => $asal['id']] + $hasil);
            }

            return $hasil;
        });
    }

    private function jumlah(string $bagian, int $semesterId): int
    {
        return (int) $this->db->nilai(match ($bagian) {
            'kelas' => 'SELECT COUNT(*) FROM kelas WHERE semester_id = ?',
            'anggota' => 'SELECT COUNT(*) FROM anggota_kelas WHERE semester_id = ? AND tgl_keluar IS NULL',
            'sekretaris' => 'SELECT COUNT(*) FROM sekretaris_kelas sk JOIN kelas k ON k.id = sk.kelas_id WHERE k.semester_id = ?',
            'jam' => 'SELECT COUNT(*) FROM jam_pelajaran WHERE semester_id = ?',
            'jadwal' => 'SELECT COUNT(*) FROM jadwal WHERE semester_id = ? AND berlaku_sampai IS NULL',
            default => throw new \LogicException("Bagian '$bagian' tidak dikenal."),
        }, [$semesterId]);
    }

    private function salinKelas(int $asal, int $tujuan): int
    {
        return $this->db->jalankan(
            "INSERT INTO kelas (semester_id, nama, tingkat, wali_kelas_id)
             SELECT ?, k.nama, k.tingkat, g.id FROM kelas k LEFT JOIN guru g ON g.id = k.wali_kelas_id AND g.status = 'aktif'
             WHERE k.semester_id = ? ORDER BY k.id",
            [$tujuan, $asal],
        )->rowCount();
    }

    /** Kelas lama dan baru dipasangkan lewat namanya. */
    private function salinAnggota(int $asal, int $tujuan): int
    {
        return $this->db->jalankan(
            "INSERT INTO anggota_kelas (semester_id, kelas_id, siswa_id)
             SELECT b.semester_id, b.id, a.siswa_id FROM anggota_kelas a
             JOIN siswa s ON s.id = a.siswa_id AND s.status = 'aktif' AND s.dihapus_at IS NULL
             JOIN kelas l ON l.id = a.kelas_id JOIN kelas b ON b.semester_id = ? AND b.nama = l.nama
             WHERE a.semester_id = ? AND a.tgl_keluar IS NULL",
            [$tujuan, $asal],
        )->rowCount();
    }

    private function salinSekretaris(int $asal, int $tujuan): int
    {
        return $this->db->jalankan(
            'INSERT INTO sekretaris_kelas (kelas_id, siswa_id, user_id)
             SELECT b.id, sk.siswa_id, sk.user_id FROM sekretaris_kelas sk
             JOIN users u ON u.id = sk.user_id AND u.aktif = 1
             JOIN kelas l ON l.id = sk.kelas_id AND l.semester_id = ?
             JOIN kelas b ON b.semester_id = ? AND b.nama = l.nama
             JOIN anggota_kelas a ON a.kelas_id = b.id AND a.siswa_id = sk.siswa_id',
            [$asal, $tujuan],
        )->rowCount();
    }

    /** @param array<string, mixed> $asal */
    private function salinJam(array $asal, int $tujuan): int
    {
        $this->db->perbarui('semester', $tujuan, ['hari_sekolah' => $asal['hari_sekolah']]);

        return $this->db->jalankan(
            'INSERT INTO jam_pelajaran (semester_id, hari, jam_ke, jam_mulai, jam_selesai)
             SELECT ?, hari, jam_ke, jam_mulai, jam_selesai FROM jam_pelajaran WHERE semester_id = ?',
            [$tujuan, $asal['id']],
        )->rowCount();
    }

    /** Hanya jadwal terakhir, dari guru aktif yang masih mengampu mapelnya, pada jam yang ada di semester baru. */
    private function salinJadwal(int $asal, int $tujuan): int
    {
        // Halaman jadwal yang sudah terbuka harus dimuat ulang sebelum bisa menyimpan.
        $this->db->jalankan('UPDATE kelas SET jadwal_versi = jadwal_versi + 1 WHERE semester_id = ?', [$tujuan]);

        return $this->db->jalankan(
            "INSERT INTO jadwal (semester_id, kelas_id, hari, jam_ke, mapel_id, guru_id)
             SELECT b.semester_id, b.id, j.hari, j.jam_ke, j.mapel_id, j.guru_id FROM jadwal j
             JOIN guru g ON g.id = j.guru_id AND g.status = 'aktif'
             JOIN guru_mapel gm ON gm.guru_id = j.guru_id AND gm.mapel_id = j.mapel_id
             JOIN kelas l ON l.id = j.kelas_id JOIN kelas b ON b.semester_id = ? AND b.nama = l.nama
             JOIN jam_pelajaran p ON p.semester_id = b.semester_id AND p.hari = j.hari AND p.jam_ke = j.jam_ke
             WHERE j.semester_id = ? AND j.berlaku_sampai IS NULL",
            [$tujuan, $asal],
        )->rowCount();
    }
}

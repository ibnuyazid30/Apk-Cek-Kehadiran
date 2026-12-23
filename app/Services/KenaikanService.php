<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Waktu;
use App\Models\Semester;

/**
 * Kenaikan kelas saat ganti tahun ajaran. Aplikasi tidak pernah menebak tujuan siswa:
 * siswa tanpa pilihan dihitung "belum punya tujuan" dan menahan proses serta aktivasi.
 *
 * @phpstan-type Siswa array{siswa_id: int, nama: string, no_absen: int|null, kelas_id: int, tujuan: string|null, kelas_tujuan_id: int|null, diatur_per_siswa: int}
 */
final class KenaikanService
{
    public const STATUS = ['lulus' => 'Lulus', 'pindah' => 'Pindah', 'keluar' => 'Keluar'];

    public function __construct(
        private readonly Database $db,
        private readonly SiswaService $siswa,
        private readonly AuditService $audit,
    ) {
    }

    /** @return array{baru: array<string, mixed>, asal: array<string, mixed>} */
    public function semester(int $semesterId, bool $kunci = false): array
    {
        $baru = $this->db->satu('SELECT * FROM semester WHERE id = ?' . ($kunci ? ' FOR UPDATE' : ''), [$semesterId])
            ?? throw new AturanException('Semester tidak ditemukan. Mungkin sudah dihapus.');
        $asal = (new Semester($this->db))->sebelum($baru);

        return match (true) {
            $baru['status'] !== 'draft' => throw new AturanException('Kenaikan kelas hanya untuk semester Draft.'),
            $asal === null => throw new AturanException('Belum ada semester sebelumnya, sehingga tidak ada siswa yang perlu dinaikkan.'),
            $asal['tahun_ajaran'] === $baru['tahun_ajaran'] => throw new AturanException('Kenaikan kelas hanya dilakukan saat ganti tahun ajaran. Untuk tahun ajaran yang sama, salin anggota kelasnya.'),
            $asal['status'] !== 'aktif' => throw new AturanException('Kenaikan kelas dimulai dari semester aktif. Aktifkan dulu ' . Semester::label($asal) . ', atau hapus bila tidak dipakai.'),
            default => ['baru' => $baru, 'asal' => $asal],
        };
    }

    /**
     * Siswa yang harus punya tujuan: anggota kelas semester asal yang masih aktif.
     * Pilihan yang dibuat saat siswa masih di kelas lain tidak berlaku lagi.
     *
     * @return list<Siswa>
     */
    public function daftarSiswa(int $asalId, int $baruId, ?int $kelasId = null): array
    {
        return $this->db->semua(
            "SELECT a.siswa_id, s.nama, a.no_absen, a.kelas_id, d.tujuan, d.kelas_tujuan_id, COALESCE(d.diatur_per_siswa, 0) AS diatur_per_siswa
             FROM anggota_kelas a JOIN siswa s ON s.id = a.siswa_id AND s.status = 'aktif' AND s.dihapus_at IS NULL
             LEFT JOIN kenaikan_draft d ON d.siswa_id = a.siswa_id AND d.semester_baru_id = ? AND d.kelas_asal_id = a.kelas_id
             WHERE a.semester_id = ? AND a.tgl_keluar IS NULL" . ($kelasId === null ? '' : ' AND a.kelas_id = ?') . ' ORDER BY s.nama, s.id',
            [$baruId, $asalId, ...($kelasId === null ? [] : [$kelasId])],
        );
    }

    /** @param Siswa $s */
    public static function punyaTujuan(array $s): bool
    {
        return $s['tujuan'] !== null && ($s['kelas_tujuan_id'] !== null || isset(self::STATUS[$s['tujuan']]));
    }

    /** @param list<Siswa> $siswa */
    public static function tanpaTujuan(array $siswa): int
    {
        return count(array_filter($siswa, static fn (array $s): bool => !self::punyaTujuan($s)));
    }

    /**
     * Pilihan satu tujuan per kelas asal, berlaku untuk siswa yang tidak diatur sendiri.
     *
     * @param array<int, string> $pilihan kelas asal => ID kelas baru, "lulus", atau "" bila belum dipilih
     */
    public function simpanPerKelas(int $semesterId, array $pilihan): void
    {
        $this->ubah($semesterId, function (array $asal, array $baru, array $kelasBaru) use ($pilihan): void {
            $galat = [];
            foreach ($this->daftarSiswa($asal['id'], $baru['id']) as $s) {
                if ($s['diatur_per_siswa'] === 1 || !isset($pilihan[$s['kelas_id']])) {
                    continue;
                }
                $nilai = $pilihan[$s['kelas_id']];
                if ($nilai !== '' && $nilai !== 'lulus' && !isset($kelasBaru[$nilai])) {
                    $galat["kelas_{$s['kelas_id']}"] = 'Pilih tujuan dari daftar.';
                    continue;
                }
                $this->tulis($baru['id'], $s, match ($nilai) {
                    '' => [null, null],
                    'lulus' => ['lulus', null],
                    default => ['kelas', (int) $nilai],
                }, false);
            }
            ValidasiException::bilaAda($galat);
        });
    }

    /**
     * Pilihan per siswa mengalahkan pilihan kelas.
     *
     * @param array<int, string> $pilihan siswa => "" (ikuti kelas), "belum", "kelas:ID", "tinggal:ID", "tinggal", "lulus", "pindah", atau "keluar"
     */
    public function simpanPerSiswa(int $semesterId, int $kelasAsalId, array $pilihan): void
    {
        $this->ubah($semesterId, function (array $asal, array $baru, array $kelasBaru) use ($kelasAsalId, $pilihan): void {
            $kelas = $this->db->satu('SELECT id, tingkat FROM kelas WHERE id = ? AND semester_id = ?', [$kelasAsalId, $asal['id']])
                ?? throw new AturanException('Kelas asal tidak ditemukan. Muat ulang halaman.');
            $siswa = $this->daftarSiswa($asal['id'], $baru['id'], $kelasAsalId);
            $ikutKelas = self::tujuanKelas($siswa);
            $galat = [];
            foreach ($siswa as $s) {
                $nilai = $pilihan[$s['siswa_id']] ?? null;
                if ($nilai === null) {
                    continue;
                }
                if ($nilai === '') {
                    $this->tulis($baru['id'], $s, $ikutKelas, false);
                    continue;
                }
                if ($nilai === 'belum') {
                    $this->tulis($baru['id'], $s, [null, null], true);
                    continue;
                }
                [$tujuan, $id] = explode(':', $nilai, 2) + [1 => ''];
                $tingkat = $kelasBaru[$id]['tingkat'] ?? null;
                $sah = match (true) {
                    isset(self::STATUS[$tujuan]) => $id === '',
                    $tujuan === 'tinggal' => $id === '' || $tingkat === $kelas['tingkat'],
                    $tujuan === 'kelas' => $tingkat !== null,
                    default => false,
                };
                if (!$sah) {
                    $galat["siswa_{$s['siswa_id']}"] = "{$s['nama']}: pilih tujuan dari daftar.";
                    continue;
                }
                $this->tulis($baru['id'], $s, [$tujuan, $id === '' ? null : (int) $id], true);
            }
            ValidasiException::bilaAda($galat);
        });
    }

    /**
     * Tujuan yang sedang berlaku untuk satu kelas asal, dibaca dari siswa yang mengikuti kelasnya.
     *
     * @param list<Siswa> $siswa siswa dari satu kelas
     * @return array{string|null, int|null}
     */
    public static function tujuanKelas(array $siswa): array
    {
        foreach ($siswa as $s) {
            if ($s['diatur_per_siswa'] === 0 && $s['tujuan'] !== null) {
                return [$s['tujuan'], $s['kelas_tujuan_id']];
            }
        }

        return [null, null];
    }

    /** Tempatkan siswa ke kelas barunya. Status Lulus/Pindah/Keluar baru berlaku saat aktivasi. Aman diulang. */
    public function proses(int $semesterId): int
    {
        return $this->db->transaksi(function () use ($semesterId): int {
            ['baru' => $baru, 'asal' => $asal] = $this->semester($semesterId, kunci: true);
            $siswa = $this->daftarSiswa($asal['id'], $baru['id']);
            $belum = self::tanpaTujuan($siswa);
            if ($siswa === []) {
                throw new AturanException('Tidak ada siswa aktif di ' . Semester::label($asal) . ' yang bisa dinaikkan.');
            }
            if ($belum > 0) {
                throw new AturanException("Masih ada $belum siswa yang belum punya tujuan. Lengkapi dulu pilihannya.");
            }

            // Hapus hasil proses sebelumnya. Siswa baru yang ditambahkan langsung ke semester ini tidak tersentuh.
            $this->db->jalankan(
                'DELETE FROM anggota_kelas WHERE semester_id = ? AND siswa_id IN (SELECT siswa_id FROM kenaikan_draft WHERE semester_baru_id = ?)',
                [$baru['id'], $baru['id']],
            );
            // Buang pilihan siswa yang sementara itu keluar atau berpindah kelas.
            $this->db->jalankan(
                "DELETE d FROM kenaikan_draft d
                 LEFT JOIN anggota_kelas a ON a.siswa_id = d.siswa_id AND a.kelas_id = d.kelas_asal_id AND a.semester_id = ? AND a.tgl_keluar IS NULL
                 LEFT JOIN siswa s ON s.id = d.siswa_id AND s.status = 'aktif' AND s.dihapus_at IS NULL
                 WHERE d.semester_baru_id = ? AND (a.id IS NULL OR s.id IS NULL)",
                [$asal['id'], $baru['id']],
            );
            $jumlah = $this->db->jalankan(
                'INSERT INTO anggota_kelas (semester_id, kelas_id, siswa_id)
                 SELECT semester_baru_id, kelas_tujuan_id, siswa_id FROM kenaikan_draft WHERE semester_baru_id = ? AND kelas_tujuan_id IS NOT NULL',
                [$baru['id']],
            )->rowCount();
            $this->db->jalankan(
                'DELETE FROM sekretaris_kelas WHERE kelas_id IN (SELECT id FROM kelas WHERE semester_id = ?)
                 AND NOT EXISTS (SELECT 1 FROM anggota_kelas a WHERE a.kelas_id = sekretaris_kelas.kelas_id AND a.siswa_id = sekretaris_kelas.siswa_id)',
                [$baru['id']],
            );
            $this->siswa->urutkanAbsenSemester($baru['id']);
            $this->db->perbarui('semester', $baru['id'], ['kenaikan_diproses_at' => Waktu::db()]);
            $this->audit->catat('proses_kenaikan', 'semester', $baru['id'], null, array_count_values(array_map(static fn (array $s): string => (string) $s['tujuan'], $siswa)));

            return $jumlah;
        });
    }

    /**
     * Terapkan perubahan pilihan. Bila ada yang benar-benar berubah, kenaikan harus diproses ulang.
     *
     * @param callable(array<string, mixed>, array<string, mixed>, array<int|string, array{id: int, nama: string, tingkat: string}>): void $kerja
     */
    private function ubah(int $semesterId, callable $kerja): void
    {
        $this->db->transaksi(function () use ($semesterId, $kerja): void {
            ['baru' => $baru, 'asal' => $asal] = $this->semester($semesterId, kunci: true);
            $sebelum = $this->daftarSiswa($asal['id'], $baru['id']);
            $kerja($asal, $baru, array_column($this->db->semua('SELECT id, nama, tingkat FROM kelas WHERE semester_id = ?', [$baru['id']]), null, 'id'));
            if ($baru['kenaikan_diproses_at'] !== null && $sebelum !== $this->daftarSiswa($asal['id'], $baru['id'])) {
                $this->db->perbarui('semester', $baru['id'], ['kenaikan_diproses_at' => null]);
            }
        });
    }

    /**
     * @param Siswa $s
     * @param array{string|null, int|null} $tujuan
     */
    private function tulis(int $baruId, array $s, array $tujuan, bool $perSiswa): void
    {
        $this->db->jalankan(
            'INSERT INTO kenaikan_draft (semester_baru_id, siswa_id, kelas_asal_id, tujuan, kelas_tujuan_id, diatur_per_siswa) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE kelas_asal_id = VALUES(kelas_asal_id), tujuan = VALUES(tujuan),
                kelas_tujuan_id = VALUES(kelas_tujuan_id), diatur_per_siswa = VALUES(diatur_per_siswa)',
            [$baruId, $s['siswa_id'], $s['kelas_id'], $tujuan[0], $tujuan[1], $perSiswa],
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Waktu;
use App\Models\Semester;

/** Menjadikan semester Draft sebagai semester aktif; semester aktif yang lama menjadi Arsip. */
final class AktivasiService
{
    public function __construct(
        private readonly Database $db,
        private readonly KenaikanService $kenaikan,
        private readonly AuditService $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $semester
     * @return array{larangan: list<string>, peringatan: list<string>}
     */
    public function kesiapan(array $semester): array
    {
        $larangan = [];
        $peringatan = [];
        $asal = (new Semester($this->db))->sebelum($semester);
        $aktif = $this->db->satu("SELECT * FROM semester WHERE status = 'aktif'");

        if ($semester['status'] !== 'draft') {
            return ['larangan' => ['Hanya semester Draft yang bisa diaktifkan.'], 'peringatan' => []];
        }
        if ($this->db->nilai('SELECT 1 FROM kelas WHERE semester_id = ? LIMIT 1', [$semester['id']]) === null) {
            $larangan[] = 'Semester ini belum punya kelas.';
        }
        if ($aktif !== null && $aktif['tgl_mulai'] > $semester['tgl_mulai']) {
            $larangan[] = 'Tanggalnya lebih awal dari semester aktif (' . Semester::label($aktif) . ').';
        } elseif ($asal !== null && $asal['status'] === 'draft') {
            $larangan[] = 'Masih ada ' . Semester::label($asal) . ' (Draft) sebelum semester ini. Aktifkan dulu, atau hapus bila tidak dipakai.';
        } elseif ($aktif !== null && $aktif['tahun_ajaran'] !== $semester['tahun_ajaran']) {
            $siswa = $this->kenaikan->daftarSiswa($aktif['id'], $semester['id']);
            $belum = KenaikanService::tanpaTujuan($siswa);
            if ($belum > 0) {
                $larangan[] = "$belum siswa belum punya tujuan di kenaikan kelas.";
            }
            if ($siswa !== [] && $semester['kenaikan_diproses_at'] === null) {
                $larangan[] = 'Kenaikan kelas belum diproses, atau pilihannya berubah setelah diproses.';
            }
        }

        $tanpaKelas = (int) $this->db->nilai(
            "SELECT COUNT(*) FROM siswa s WHERE s.status = 'aktif' AND s.dihapus_at IS NULL
               AND NOT EXISTS (SELECT 1 FROM anggota_kelas a WHERE a.siswa_id = s.id AND a.semester_id = ?)
               AND NOT EXISTS (SELECT 1 FROM kenaikan_draft d WHERE d.siswa_id = s.id AND d.semester_baru_id = ? AND d.tujuan IN ('lulus', 'pindah', 'keluar'))",
            [$semester['id'], $semester['id']],
        );
        if ($tanpaKelas > 0 && $larangan === []) {
            $peringatan[] = "$tanpaKelas siswa aktif belum punya kelas di semester ini.";
        }
        $tanpaWali = (int) $this->db->nilai('SELECT COUNT(*) FROM kelas WHERE semester_id = ? AND wali_kelas_id IS NULL', [$semester['id']]);
        if ($tanpaWali > 0) {
            $peringatan[] = "$tanpaWali kelas belum punya wali kelas.";
        }
        if ($this->db->nilai('SELECT 1 FROM jadwal WHERE semester_id = ? LIMIT 1', [$semester['id']]) === null) {
            $peringatan[] = 'Jadwal pelajaran masih kosong.';
        }
        if ($aktif !== null && Waktu::sekarang()->format('Y-m-d') <= $aktif['tgl_selesai']) {
            $peringatan[] = Semester::label($aktif) . ' baru berakhir ' . Waktu::tanggal($aktif['tgl_selesai']) . '. Setelah aktivasi, kehadirannya tidak bisa diisi atau dikoreksi lagi.';
        }

        return ['larangan' => $larangan, 'peringatan' => $peringatan];
    }

    /** @return string label semester yang sekarang aktif */
    public function aktifkan(int $id): string
    {
        return $this->db->transaksi(function () use ($id): string {
            // Mengunci semua semester terbuka menahan perubahan siswa dan jadwal selama aktivasi.
            $terbuka = array_column($this->db->semua("SELECT * FROM semester WHERE status <> 'arsip' ORDER BY id FOR UPDATE"), null, 'id');
            $baru = $terbuka[$id] ?? throw new AturanException('Semester ini tidak ditemukan atau sudah menjadi arsip.');
            $larangan = $this->kesiapan($baru)['larangan'];
            if ($larangan !== []) {
                throw new AturanException('Semester belum bisa diaktifkan. ' . implode(' ', $larangan));
            }
            $lama = array_values(array_filter($terbuka, static fn (array $s): bool => $s['status'] === 'aktif'))[0] ?? null;

            $status = [];
            if ($lama !== null) {
                if ($lama['tahun_ajaran'] !== $baru['tahun_ajaran']) {
                    $status = $this->terapkanStatus($lama['id'], $id);
                }
                $this->db->perbarui('semester', $lama['id'], ['status' => 'arsip']);
            }
            $this->db->perbarui('semester', $id, ['status' => 'aktif']);
            $this->rapikanSekretaris($id);
            $this->audit->catat('aktifkan', 'semester', $id, ['semester_aktif' => $lama['id'] ?? null], ['semester_aktif' => $id] + $status);

            return Semester::label($baru);
        });
    }

    /**
     * Lulus, Pindah, dan Keluar baru berlaku sekarang. Keanggotaan di semester lama tidak
     * diberi tanggal keluar, karena siswa memang ada sampai semester itu berakhir.
     *
     * @return array<string, list<int>> siswa per status, untuk audit log
     */
    private function terapkanStatus(int $lamaId, int $semesterId): array
    {
        $hasil = [];
        // Dibaca dari daftar siswa yang masih berlaku, bukan langsung dari draft: siswa yang
        // sudah berstatus Pindah atau Keluar tidak boleh berubah menjadi Lulus.
        foreach ($this->kenaikan->daftarSiswa($lamaId, $semesterId) as $s) {
            if (isset(KenaikanService::STATUS[$s['tujuan'] ?? ''])) {
                $this->db->perbarui('siswa', $s['siswa_id'], ['status' => $s['tujuan']]);
                $hasil[$s['tujuan']][] = $s['siswa_id'];
            }
        }
        $this->db->jalankan(
            "DELETE a FROM anggota_kelas a JOIN siswa s ON s.id = a.siswa_id AND s.status <> 'aktif' WHERE a.semester_id = ?",
            [$semesterId],
        );

        return $hasil;
    }

    /** Akun sekretaris hanya hidup selama menjabat di semester aktif. */
    private function rapikanSekretaris(int $semesterId): void
    {
        $this->db->jalankan(
            'DELETE sk FROM sekretaris_kelas sk JOIN kelas k ON k.id = sk.kelas_id AND k.semester_id = ? JOIN users u ON u.id = sk.user_id
             LEFT JOIN anggota_kelas a ON a.kelas_id = sk.kelas_id AND a.siswa_id = sk.siswa_id
             WHERE u.aktif = 0 OR a.id IS NULL',
            [$semesterId],
        );
        $this->db->jalankan(
            "UPDATE users SET aktif = 0 WHERE tipe = 'siswa' AND aktif = 1 AND id NOT IN (
                SELECT user_id FROM (SELECT sk.user_id FROM sekretaris_kelas sk JOIN kelas k ON k.id = sk.kelas_id WHERE k.semester_id = ?) x)",
            [$semesterId],
        );
    }
}

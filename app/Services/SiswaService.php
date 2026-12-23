<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Waktu;
use App\Models\Semester;

/**
 * Data siswa beserta keanggotaan kelasnya. Status siswa berlaku umum, sedangkan
 * kelas berlaku per semester dan hanya bisa diubah di semester Aktif atau Draft.
 */
final class SiswaService
{
    public const STATUS = ['aktif' => 'Aktif', 'pindah' => 'Pindah', 'lulus' => 'Lulus', 'keluar' => 'Keluar'];

    public function __construct(private readonly Database $db, private readonly AuditService $audit)
    {
    }

    /**
     * @param array{nama: string, jenis_kelamin: string, nis: string, nisn: string, status: string,
     *     kelas_id: int|null, tgl_masuk: string, tgl_keluar: string} $isi
     * @param int|null $semesterId semester tempat kelas dipilih; null bila belum ada semester
     * @param bool $urutkan false untuk import, yang mengurutkan nomor absen sekali di akhir
     */
    public function simpan(?int $id, ?int $semesterId, array $isi, bool $urutkan = true): int
    {
        return $this->db->transaksi(function () use ($id, $semesterId, $isi, $urutkan): int {
            $semester = $semesterId === null ? null : $this->semesterTerbuka($semesterId);
            $lama = $id === null ? null : $this->ambil($id, $semesterId);
            $this->periksa($id, $semester, $isi);

            $data = [
                'nama' => $isi['nama'],
                'jenis_kelamin' => $isi['jenis_kelamin'],
                'nis' => $isi['nis'] === '' ? null : $isi['nis'],
                'nisn' => $isi['nisn'],
                'status' => $isi['status'],
            ];
            $kelasTersentuh = $id === null ? [] : $this->kelasTerbuka($id);
            if ($id === null) {
                $id = $this->db->sisipkan('siswa', $data);
            } else {
                $this->db->perbarui('siswa', $id, $data);
                // Username sekretaris mengikuti NIS, atau NISN bila NIS kosong.
                $this->db->jalankan('UPDATE users SET username = ? WHERE siswa_id = ?', [$data['nis'] ?? $data['nisn'], $id]);
            }

            if ($semester !== null) {
                $this->aturKelas($id, $semester, $isi['kelas_id'], $isi['tgl_masuk'], $isi['status'] === 'aktif');
            }
            $this->aturStatus($id, $isi['status'], $isi['tgl_keluar']);

            foreach ($urutkan ? array_unique([...$kelasTersentuh, ...$this->kelasTerbuka($id)]) : [] as $kelasId) {
                $this->urutkanAbsen($kelasId);
            }

            $baru = $this->ambil($id, $semesterId);
            if ($lama !== $baru) {
                $this->audit->catat($lama === null ? 'tambah' : 'ubah', 'siswa', $id, $lama, $baru);
            }

            return $id;
        });
    }

    /** @return array{nama: string, permanen: bool} */
    public function hapus(int $id): array
    {
        return $this->db->transaksi(function () use ($id): array {
            $siswa = $this->ambil($id, null);
            if ($this->tercatatDiSemesterBerjalan($id)) {
                throw new AturanException("{$siswa['nama']} sudah tercatat di kehadiran semester berjalan. "
                    . 'Siswa baru bisa dihapus setelah semester ini berganti. Untuk sekarang, ubah statusnya menjadi Pindah atau Keluar.');
            }
            $arsip = $this->db->semua(
                "SELECT a.kelas_id, s.tahun_ajaran, s.semester, s.tgl_mulai, s.tgl_selesai
                 FROM anggota_kelas a JOIN semester s ON s.id = a.semester_id AND s.status = 'arsip' WHERE a.siswa_id = ?",
                [$id],
            );
            foreach ($arsip as $a) {
                if (!$this->pdfArsipLengkap($a)) {
                    throw new AturanException("{$siswa['nama']} belum bisa dihapus karena PDF rekap bulanan dan semesteran "
                        . Semester::label($a) . ' belum lengkap tersimpan.');
                }
            }

            $kelas = $this->kelasTerbuka($id);
            $this->db->jalankan('DELETE FROM kenaikan_draft WHERE siswa_id = ?', [$id]);
            $this->lepasSekretaris($id);
            $this->db->jalankan(
                "DELETE FROM anggota_kelas WHERE siswa_id = ? AND semester_id IN (SELECT id FROM semester WHERE status <> 'arsip')",
                [$id],
            );

            $permanen = $arsip === [] && !$this->punyaJejak($id);
            if ($permanen) {
                $this->db->jalankan('DELETE FROM users WHERE siswa_id = ?', [$id]);
                $this->db->jalankan('DELETE FROM siswa WHERE id = ?', [$id]);
            } else {
                $this->db->jalankan('UPDATE users SET aktif = 0 WHERE siswa_id = ?', [$id]);
                $this->db->perbarui('siswa', $id, ['dihapus_at' => Waktu::db()]);
            }
            foreach ($kelas as $kelasId) {
                $this->urutkanAbsen($kelasId);
            }
            $this->audit->catat('hapus', 'siswa', $id, $siswa, ['permanen' => $permanen]);

            return ['nama' => $siswa['nama'], 'permanen' => $permanen];
        });
    }

    public function pulihkan(int $id): string
    {
        return $this->db->transaksi(function () use ($id): string {
            $nama = $this->db->nilai('SELECT nama FROM siswa WHERE id = ? AND dihapus_at IS NOT NULL FOR UPDATE', [$id])
                ?? throw new AturanException('Siswa ini tidak ada di daftar terhapus.');
            $this->db->perbarui('siswa', $id, ['dihapus_at' => null]);
            $this->audit->catat('pulihkan', 'siswa', $id);

            return $nama;
        });
    }

    /** @return array<string, mixed> data siswa beserta kelasnya di semester itu */
    public function ambil(int $id, ?int $semesterId): array
    {
        return $this->db->satu(
            'SELECT s.id, s.nama, s.jenis_kelamin, s.nis, s.nisn, s.status, a.kelas_id, a.tgl_masuk, a.tgl_keluar
             FROM siswa s LEFT JOIN anggota_kelas a ON a.siswa_id = s.id AND a.semester_id = ?
             WHERE s.id = ? AND s.dihapus_at IS NULL',
            [$semesterId ?? 0, $id],
        ) ?? throw new AturanException('Siswa tidak ditemukan. Mungkin sudah dihapus.');
    }

    /**
     * @param array<string, mixed>|null $semester
     * @param array<string, mixed> $isi
     */
    private function periksa(?int $id, ?array $semester, array $isi): void
    {
        $galat = [
            'nama' => Periksa::teks($isi['nama'], 'Nama', 100),
            'jenis_kelamin' => Periksa::pilihan($isi['jenis_kelamin'], 'jenis kelamin', ['L', 'P']),
            'nisn' => preg_match('/^[0-9]{10}$/D', $isi['nisn']) ? $this->nomorDipakai('nisn', $isi['nisn'], $id ?? 0) : 'NISN harus 10 digit angka.',
            'nis' => match (true) {
                $isi['nis'] === '' => null,
                !preg_match('/^[0-9]{1,20}$/D', $isi['nis']) => 'NIS hanya boleh angka, maksimal 20 digit.',
                default => $this->nomorDipakai('nis', $isi['nis'], $id ?? 0),
            },
            'status' => Periksa::pilihan($isi['status'], 'status', array_keys(self::STATUS)),
        ];
        $username = $isi['nis'] !== '' ? $isi['nis'] : $isi['nisn'];
        $punyaAkun = $id !== null && $this->db->nilai('SELECT id FROM users WHERE siswa_id = ?', [$id]) !== null;
        if ($punyaAkun && $galat['nis'] === null && $galat['nisn'] === null
            && $this->db->nilai('SELECT id FROM users WHERE username = ? AND (siswa_id IS NULL OR siswa_id <> ?)', [$username, $id]) !== null) {
            $galat[$isi['nis'] !== '' ? 'nis' : 'nisn'] = "Nomor $username sudah menjadi username akun lain, sehingga tidak bisa dipakai.";
        }
        if ($isi['kelas_id'] !== null && $this->db->nilai('SELECT id FROM kelas WHERE id = ? AND semester_id = ?', [$isi['kelas_id'], $semester['id'] ?? 0]) === null) {
            $galat['kelas_id'] = 'Pilih kelas dari daftar semester ini.';
        }
        foreach (['tgl_masuk' => 'Tanggal masuk kelas', 'tgl_keluar' => 'Hari terakhir di kelas'] as $k => $label) {
            $galat[$k] = $isi[$k] === '' ? null : Periksa::tanggal($isi[$k], $label);
        }
        if ($isi['tgl_masuk'] !== '' && $galat['tgl_masuk'] === null && $semester !== null
            && ($isi['tgl_masuk'] < $semester['tgl_mulai'] || $isi['tgl_masuk'] > $semester['tgl_selesai'])) {
            $galat['tgl_masuk'] = 'Tanggal masuk kelas harus di dalam semester (' . Waktu::tanggal($semester['tgl_mulai']) . ' – ' . Waktu::tanggal($semester['tgl_selesai']) . ').';
        }
        ValidasiException::bilaAda($galat);
    }

    private function nomorDipakai(string $kolom, string $nomor, int $kecuali): ?string
    {
        $b = $this->db->satu(
            "SELECT s.nama, s.dihapus_at, (
                SELECT k.nama FROM anggota_kelas a JOIN kelas k ON k.id = a.kelas_id
                JOIN semester m ON m.id = a.semester_id AND m.status = 'aktif' WHERE a.siswa_id = s.id
             ) AS kelas FROM siswa s WHERE s.`$kolom` = ? AND s.id <> ?",
            [$nomor, $kecuali],
        );
        if ($b === null) {
            return null;
        }
        $label = strtoupper($kolom);

        return $b['dihapus_at'] !== null
            ? "$label ini milik {$b['nama']} yang sudah dihapus. Admin bisa memulihkannya lewat Siswa, filter status Dihapus."
            : "$label sudah dipakai {$b['nama']} (" . ($b['kelas'] === null ? 'tanpa kelas di semester aktif' : "kelas {$b['kelas']}") . ').';
    }

    /** @param array<string, mixed> $semester */
    private function aturKelas(int $id, array $semester, ?int $kelasId, string $masuk, bool $aktif): void
    {
        $kini = $this->db->satu('SELECT * FROM anggota_kelas WHERE semester_id = ? AND siswa_id = ? FOR UPDATE', [$semester['id'], $id]);
        if ($semester['status'] === 'draft') {
            $masuk = '';
            if (!$aktif) {
                return; // Keanggotaan draft siswa nonaktif dihapus di aturStatus().
            }
        }

        if ($kini !== null && $kelasId === $kini['kelas_id']) {
            if ($masuk !== '') {
                $this->db->perbarui('anggota_kelas', $kini['id'], [
                    'tgl_masuk' => self::tanggalMasuk($masuk, $semester),
                    // Tanggal keluar yang jadi lebih awal dari tanggal masuk dihitung ulang di aturStatus().
                    'tgl_keluar' => $kini['tgl_keluar'] !== null && $kini['tgl_keluar'] < $masuk ? null : $kini['tgl_keluar'],
                ]);
            }

            return;
        }
        if ($kelasId === null) {
            if ($kini === null) {
                return;
            }
            if ($this->tercatatDiSemesterBerjalan($id)) {
                throw new ValidasiException(['kelas_id' => 'Siswa sudah tercatat di kehadiran semester ini, sehingga kelasnya tidak bisa dikosongkan. '
                    . 'Pilih kelas lain, atau ubah statusnya menjadi Pindah atau Keluar.']);
            }
            $this->db->jalankan('DELETE FROM anggota_kelas WHERE id = ?', [$kini['id']]);
        } else {
            $masuk = $masuk !== ''
                ? self::tanggalMasuk($masuk, $semester)
                : $this->masukOtomatis($semester, array_filter([$kelasId, $kini['kelas_id'] ?? null]));
            if ($kini === null) {
                $this->db->sisipkan('anggota_kelas', [
                    'semester_id' => $semester['id'], 'kelas_id' => $kelasId, 'siswa_id' => $id, 'tgl_masuk' => $masuk,
                ]);

                return;
            }
            $this->db->perbarui('anggota_kelas', $kini['id'], ['kelas_id' => $kelasId, 'tgl_masuk' => $masuk, 'tgl_keluar' => null]);
        }
        // Pindah kelas melepas jabatan sekretaris di kelas lamanya.
        $this->lepasSekretaris($id, $semester['id']);
    }

    /**
     * Tanpa tanggal, siswa dianggap ada sejak awal semester bila kelasnya belum punya
     * data kehadiran. Bila sudah, ia dihitung mulai hari ini supaya tidak otomatis Hadir di hari sebelumnya.
     *
     * @param array<string, mixed> $semester
     * @param array<int> $kelas
     */
    private function masukOtomatis(array $semester, array $kelas): ?string
    {
        $hariIni = Waktu::sekarang()->format('Y-m-d');
        foreach ($kelas as $kelasId) {
            if ($this->db->nilai('SELECT 1 FROM sesi_kehadiran WHERE kelas_id = ? AND tanggal < ? LIMIT 1', [$kelasId, $hariIni]) !== null) {
                return min($hariIni, $semester['tgl_selesai']);
            }
        }

        return null;
    }

    /** @param array<string, mixed> $semester */
    private static function tanggalMasuk(string $tanggal, array $semester): ?string
    {
        return $tanggal === $semester['tgl_mulai'] ? null : $tanggal;
    }

    private function aturStatus(int $id, string $status, string $keluar): void
    {
        $kini = $this->db->satu(
            "SELECT a.id, a.tgl_masuk, a.tgl_keluar, s.tgl_mulai, s.tgl_selesai FROM anggota_kelas a
             JOIN semester s ON s.id = a.semester_id AND s.status = 'aktif' WHERE a.siswa_id = ?",
            [$id],
        );
        if ($status === 'aktif') {
            if ($kini !== null && $kini['tgl_keluar'] !== null) {
                $this->db->perbarui('anggota_kelas', $kini['id'], ['tgl_keluar' => null]);
            }

            return;
        }

        if ($kini !== null) {
            $awal = $kini['tgl_masuk'] ?? $kini['tgl_mulai'];
            if ($keluar !== '' && ($keluar < $awal || $keluar > $kini['tgl_selesai'])) {
                throw new ValidasiException(['tgl_keluar' => 'Hari terakhir di kelas harus antara ' . Waktu::tanggal($awal) . ' dan ' . Waktu::tanggal($kini['tgl_selesai']) . '.']);
            }
            if ($keluar === '') {
                $keluar = $kini['tgl_keluar'] ?? max($awal, min(Waktu::sekarang()->format('Y-m-d'), $kini['tgl_selesai']));
            }
            $this->db->perbarui('anggota_kelas', $kini['id'], ['tgl_keluar' => $keluar]);
        }
        $this->lepasSekretaris($id);
        $this->db->jalankan(
            "DELETE FROM anggota_kelas WHERE siswa_id = ? AND semester_id IN (SELECT id FROM semester WHERE status = 'draft')",
            [$id],
        );
    }

    /** Lepas jabatan di semester itu (atau semua semester terbuka). Akunnya mati bila bukan lagi sekretaris di semester aktif. */
    private function lepasSekretaris(int $id, ?int $semesterId = null): void
    {
        $syarat = $semesterId === null ? "s.status <> 'arsip'" : 's.id = ?';
        $this->db->jalankan(
            "DELETE FROM sekretaris_kelas WHERE siswa_id = ? AND kelas_id IN (
                SELECT k.id FROM kelas k JOIN semester s ON s.id = k.semester_id WHERE $syarat)",
            $semesterId === null ? [$id] : [$id, $semesterId],
        );
        $masih = $this->db->nilai(
            "SELECT 1 FROM sekretaris_kelas sk JOIN kelas k ON k.id = sk.kelas_id
             JOIN semester s ON s.id = k.semester_id AND s.status = 'aktif' WHERE sk.siswa_id = ? LIMIT 1",
            [$id],
        );
        if ($masih === null) {
            $this->db->jalankan('UPDATE users SET aktif = 0 WHERE siswa_id = ?', [$id]);
        }
    }

    /** Nomor absen menurut abjad. Siswa yang sudah keluar tidak diberi nomor. */
    private function urutkanAbsen(int $kelasId): void
    {
        $this->db->jalankan('UPDATE anggota_kelas SET no_absen = NULL WHERE kelas_id = ? AND tgl_keluar IS NOT NULL', [$kelasId]);
        $this->db->jalankan(
            'UPDATE anggota_kelas a JOIN (
                SELECT x.id, ROW_NUMBER() OVER (ORDER BY s.nama, s.id) AS nomor
                FROM anggota_kelas x JOIN siswa s ON s.id = x.siswa_id
                WHERE x.kelas_id = ? AND x.tgl_keluar IS NULL
             ) u ON u.id = a.id SET a.no_absen = u.nomor',
            [$kelasId],
        );
    }

    /** Setelah import: nama siswa bisa berubah, jadi kelasnya di semester terbuka lain ikut diurutkan. */
    public function urutkanAbsenSemester(int $semesterId): void
    {
        $kelas = $this->db->semua(
            "SELECT DISTINCT k.id FROM kelas k JOIN semester s ON s.id = k.semester_id AND s.status <> 'arsip'
             JOIN anggota_kelas a ON a.kelas_id = k.id
             WHERE k.semester_id = ? OR a.siswa_id IN (SELECT siswa_id FROM anggota_kelas WHERE semester_id = ?)",
            [$semesterId, $semesterId],
        );
        foreach ($kelas as $k) {
            $this->urutkanAbsen($k['id']);
        }
    }

    /** @return list<int> kelas siswa di semester Aktif dan Draft */
    private function kelasTerbuka(int $id): array
    {
        return array_column($this->db->semua(
            "SELECT a.kelas_id FROM anggota_kelas a JOIN semester s ON s.id = a.semester_id AND s.status <> 'arsip' WHERE a.siswa_id = ?",
            [$id],
        ), 'kelas_id');
    }

    /** Termasuk hadir: kelasnya punya sesi selama siswa menjadi anggota. */
    private function tercatatDiSemesterBerjalan(int $id): bool
    {
        return (bool) $this->db->nilai(
            "SELECT EXISTS (
                SELECT 1 FROM anggota_kelas a JOIN semester s ON s.id = a.semester_id AND s.status <> 'arsip'
                JOIN sesi_kehadiran h ON h.kelas_id = a.kelas_id
                    AND h.tanggal >= COALESCE(a.tgl_masuk, s.tgl_mulai) AND h.tanggal <= COALESCE(a.tgl_keluar, s.tgl_selesai)
                WHERE a.siswa_id = ?
             ) OR EXISTS (
                SELECT 1 FROM kehadiran k JOIN sesi_kehadiran h ON h.id = k.sesi_id
                JOIN semester s ON s.id = h.semester_id AND s.status <> 'arsip' WHERE k.siswa_id = ?
             )",
            [$id, $id],
        );
    }

    /** Data yang masih merujuk ke siswa atau akunnya, sehingga barisnya tidak boleh hilang. */
    private function punyaJejak(int $id): bool
    {
        return (bool) $this->db->nilai(
            'SELECT EXISTS (SELECT 1 FROM kehadiran WHERE siswa_id = ?)
                OR EXISTS (SELECT 1 FROM sekretaris_kelas WHERE siswa_id = ?)
                OR EXISTS (SELECT 1 FROM sesi_kehadiran h JOIN users u ON u.id = h.diisi_oleh WHERE u.siswa_id = ?)',
            [$id, $id, $id],
        );
    }

    /** @param array<string, mixed> $a kelas arsip beserta tanggal semesternya */
    private function pdfArsipLengkap(array $a): bool
    {
        $ada = array_column($this->db->semua('SELECT bulan FROM arsip_rekap WHERE kelas_id = ?', [$a['kelas_id']]), 'bulan');
        $perlu = ['']; // rekap semesteran
        for ($b = new \DateTimeImmutable(substr($a['tgl_mulai'], 0, 7) . '-01'); $b->format('Y-m-d') <= $a['tgl_selesai']; $b = $b->modify('+1 month')) {
            $perlu[] = $b->format('Y-m');
        }

        return array_diff($perlu, $ada) === [];
    }

    /** @return array<string, mixed> */
    private function semesterTerbuka(int $id): array
    {
        $s = $this->db->satu('SELECT * FROM semester WHERE id = ? FOR UPDATE', [$id])
            ?? throw new AturanException('Semester tidak ditemukan. Muat ulang halaman.');
        if ($s['status'] === 'arsip') {
            throw new AturanException('Data siswa di semester arsip tidak bisa diubah. Pilih semester aktif atau draft.');
        }

        return $s;
    }
}

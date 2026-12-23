<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Pengaturan;

/** Pembuat data uji langsung di database. */
final class Pabrik
{
    public const PASSWORD = 'sandi-uji';

    private static int $urut = 0;

    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string, mixed> $ubah */
    public function semester(string $status = 'aktif', array $ubah = []): int
    {
        return $this->db->sisipkan('semester', $ubah + [
            'tahun_ajaran' => '2026/2027',
            'semester' => 'ganjil',
            'tgl_mulai' => '2026-07-13',
            'tgl_selesai' => '2026-12-18',
            'status' => $status,
        ]);
    }

    public function semesterArsip(): int
    {
        return $this->semester('arsip', [
            'tahun_ajaran' => '2025/2026',
            'semester' => 'genap',
            'tgl_mulai' => '2026-01-05',
            'tgl_selesai' => '2026-06-19',
        ]);
    }

    public function kelas(int $semesterId, string $nama = 'X-1', ?int $waliId = null): int
    {
        return $this->db->sisipkan('kelas', [
            'semester_id' => $semesterId, 'nama' => $nama, 'tingkat' => 'X', 'wali_kelas_id' => $waliId,
        ]);
    }

    /** @param array<string, mixed> $akun */
    public function guru(string $nama = 'Budi Santoso', array $akun = []): int
    {
        $id = $this->db->sisipkan('guru', ['nama' => $nama]);
        $this->akun('guru', $akun + ['guru_id' => $id]);

        return $id;
    }

    public function siswa(string $nama = 'Siti Aminah', ?int $kelasId = null): int
    {
        $nisn = str_pad((string) ++self::$urut, 10, '0', STR_PAD_LEFT);
        $id = $this->db->sisipkan('siswa', ['nama' => $nama, 'jenis_kelamin' => 'P', 'nisn' => $nisn]);
        if ($kelasId !== null) {
            $this->db->sisipkan('anggota_kelas', [
                'semester_id' => $this->db->nilai('SELECT semester_id FROM kelas WHERE id = ?', [$kelasId]),
                'kelas_id' => $kelasId,
                'siswa_id' => $id,
            ]);
        }

        return $id;
    }

    /** @param array<string, mixed> $akun */
    public function sekretaris(int $kelasId, array $akun = []): int
    {
        $siswaId = $this->siswa('Sekretaris', $kelasId);
        $userId = $this->akun('siswa', $akun + ['siswa_id' => $siswaId]);
        $this->db->sisipkan('sekretaris_kelas', ['kelas_id' => $kelasId, 'siswa_id' => $siswaId, 'user_id' => $userId]);

        return $siswaId;
    }

    /** @param array<string, mixed> $ubah */
    public function akun(string $tipe, array $ubah = []): int
    {
        return $this->db->sisipkan('users', $ubah + [
            'username' => $tipe === 'siswa' ? (string) (90000 + ++self::$urut) : $tipe . ++self::$urut,
            'password_hash' => password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]),
            'tipe' => $tipe,
            'wajib_ganti_password' => 0,
        ]);
    }

    public function mapel(string $kode = 'MTK'): int
    {
        return $this->db->sisipkan('mapel', ['kode' => $kode, 'nama' => 'Mapel ' . $kode]);
    }

    public function jadwal(int $kelasId, int $guruId, int $hari = 3, int $jamKe = 1): int
    {
        $semesterId = $this->db->nilai('SELECT semester_id FROM kelas WHERE id = ?', [$kelasId]);
        $this->db->jalankan(
            'INSERT INTO jam_pelajaran (semester_id, hari, jam_ke, jam_mulai, jam_selesai) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE jam_ke = jam_ke',
            [$semesterId, $hari, $jamKe, sprintf('%02d:00', 6 + $jamKe), sprintf('%02d:45', 6 + $jamKe)],
        );

        return $this->db->sisipkan('jadwal', [
            'semester_id' => $semesterId, 'kelas_id' => $kelasId, 'hari' => $hari, 'jam_ke' => $jamKe,
            'mapel_id' => $this->mapel('M' . ++self::$urut), 'guru_id' => $guruId,
        ]);
    }

    /** Password default guru dan sekretaris, keduanya "default1". */
    public function passwordDefault(): void
    {
        foreach (['guru', 'sekretaris'] as $k) {
            (new Pengaturan($this->db))->simpan("password_default_$k", password_hash('default1', PASSWORD_BCRYPT, ['cost' => 4]));
        }
    }

    public function sesi(int $kelasId, int $userId, ?int $jadwalId = null, string $tanggal = '2026-09-16'): int
    {
        return $this->db->sisipkan('sesi_kehadiran', [
            'semester_id' => $this->db->nilai('SELECT semester_id FROM kelas WHERE id = ?', [$kelasId]),
            'kelas_id' => $kelasId,
            'tanggal' => $tanggal,
            'jenis' => $jadwalId === null ? 'harian' : 'per_jam',
            'jam_ke' => $jadwalId === null ? 0 : $this->db->nilai('SELECT jam_ke FROM jadwal WHERE id = ?', [$jadwalId]),
            'jadwal_id' => $jadwalId,
            'diisi_oleh' => $userId,
            'peran_pengisi' => 'admin',
        ]);
    }
}

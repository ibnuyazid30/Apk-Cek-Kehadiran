<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Halaman;

final class User extends Model
{
    private const PILIH = "SELECT u.id, u.username, u.password_hash, u.tipe, u.guru_id, u.siswa_id,
            u.wajib_ganti_password, u.aktif, COALESCE(g.nama, s.nama, 'Administrator') AS nama,
            COALESCE(g.status, s.status, 'aktif') AS status_pemilik, s.dihapus_at AS pemilik_dihapus_at
        FROM users u
        LEFT JOIN guru g ON g.id = u.guru_id
        LEFT JOIN siswa s ON s.id = u.siswa_id";

    /** @return array<string, mixed>|null */
    public function cari(int $id): ?array
    {
        return $this->db->satu(self::PILIH . ' WHERE u.id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function cariUsername(string $username): ?array
    {
        return $this->db->satu(self::PILIH . ' WHERE u.username = ?', [$username]);
    }

    /**
     * Akun harus aktif, dan guru atau siswa pemiliknya juga berstatus aktif.
     *
     * @param array<string, mixed> $baris
     */
    public static function bolehMasuk(array $baris): bool
    {
        return (bool) $baris['aktif'] && $baris['status_pemilik'] === 'aktif' && $baris['pemilik_dihapus_at'] === null;
    }

    /** Akun milik siswa yang sudah dihapus tidak ditampilkan. */
    public function daftar(string $cari, string $tipe, string $status, int $halaman): Halaman
    {
        $dari = 'users u LEFT JOIN guru g ON g.id = u.guru_id LEFT JOIN siswa s ON s.id = u.siswa_id WHERE s.dihapus_at IS NULL';
        $param = [];
        if ($cari !== '') {
            $dari .= ' AND (u.username LIKE ? OR g.nama LIKE ? OR s.nama LIKE ?)';
            array_push($param, ...array_fill(0, 3, Halaman::mengandung($cari)));
        }
        if (in_array($tipe, ['admin', 'guru', 'siswa'], true)) {
            $dari .= ' AND u.tipe = ?';
            $param[] = $tipe;
        }
        $dari .= match ($status) {
            'aktif' => ' AND u.aktif = 1',
            'nonaktif' => ' AND u.aktif = 0',
            'default' => ' AND u.wajib_ganti_password = 1',
            default => '',
        };

        return Halaman::ambil(
            $this->db,
            "u.id, u.username, u.tipe, u.aktif, u.wajib_ganti_password, u.last_login_at,
                COALESCE(g.nama, s.nama, 'Administrator') AS nama, COALESCE(g.status, s.status, 'aktif') AS status_pemilik",
            $dari,
            $param,
            "FIELD(u.tipe, 'admin', 'guru', 'siswa'), nama, u.id",
            $halaman,
        );
    }
}

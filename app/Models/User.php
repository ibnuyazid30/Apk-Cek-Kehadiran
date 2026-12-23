<?php

declare(strict_types=1);

namespace App\Models;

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
}

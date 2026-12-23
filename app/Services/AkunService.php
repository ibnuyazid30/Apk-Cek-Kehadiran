<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class AkunService
{
    public function __construct(
        private readonly Database $db,
        private readonly PasswordService $password,
        private readonly AuditService $audit,
    ) {
    }

    /** @return string username yang di-reset */
    public function reset(int $id): string
    {
        return $this->db->transaksi(function () use ($id): string {
            $akun = $this->ambil($id);
            if ($akun['tipe'] === 'admin') {
                throw new AturanException('Password admin tidak bisa di-reset dari sini. Pakai perintah php bin/buat-admin.php di server.');
            }
            $this->db->perbarui('users', $id, [
                'password_hash' => $this->password->hashDefault($akun['tipe']),
                'wajib_ganti_password' => 1,
                'password_changed_at' => null,
            ]);
            $this->audit->catat('reset_password', 'users', $id, null, ['username' => $akun['username']]);

            return $akun['username'];
        });
    }

    /** @return string username yang diubah */
    public function aturAktif(int $id, bool $aktif, int $pelakuId): string
    {
        return $this->db->transaksi(function () use ($id, $aktif, $pelakuId): string {
            $akun = $this->ambil($id);
            if ($id === $pelakuId) {
                throw new AturanException('Anda tidak bisa menonaktifkan akun sendiri.');
            }
            if ((bool) $akun['aktif'] !== $aktif) {
                $this->db->perbarui('users', $id, ['aktif' => $aktif]);
                $this->audit->catat($aktif ? 'aktifkan_akun' : 'nonaktifkan_akun', 'users', $id, ['aktif' => !$aktif], ['aktif' => $aktif]);
            }

            return $akun['username'];
        });
    }

    /** @return array<string, mixed> */
    private function ambil(int $id): array
    {
        return $this->db->satu(
            'SELECT u.id, u.username, u.tipe, u.aktif FROM users u LEFT JOIN siswa s ON s.id = u.siswa_id
             WHERE u.id = ? AND s.dihapus_at IS NULL',
            [$id],
        ) ?? throw new AturanException('Akun tidak ditemukan. Mungkin sudah dihapus.');
    }
}

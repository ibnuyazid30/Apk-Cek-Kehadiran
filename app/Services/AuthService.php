<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Waktu;
use App\Models\User;

final class AuthService
{
    public const MAKS_GAGAL = 5;

    public const MENIT_KUNCI = 5;

    public function __construct(
        private readonly Database $db,
        private readonly User $user,
        private readonly int $bcryptCost,
    ) {
    }

    /** @return array{user: array<string, mixed>|null, pesan: string} user null berarti login ditolak */
    public function masuk(string $username, string $password, string $ip): array
    {
        $username = mb_strtolower($username);
        $kunci = hash('sha256', $username . '|' . $ip);

        // Percobaan dihitung SEBELUM password diperiksa, supaya permintaan yang
        // dikirim bersamaan tidak bisa melewati batas.
        $sisa = $this->catatPercobaan($kunci);
        if ($sisa === null) {
            return self::tolak(self::pesanTerkunci());
        }

        $baris = $this->user->cariUsername($username);
        // Tetap menghitung bcrypt untuk username yang tidak ada, supaya lama responsnya tidak membocorkan.
        $hash = $baris['password_hash'] ?? password_hash('', PASSWORD_BCRYPT, ['cost' => $this->bcryptCost]);
        $cocok = password_verify($password, $hash) && strlen($password) <= PasswordService::MAKS_BYTE;

        if ($baris === null || !$cocok) {
            return self::tolak($sisa === 0
                ? self::pesanTerkunci()
                : "Username atau password salah. Sisa percobaan: $sisa.");
        }

        $this->db->jalankan('DELETE FROM login_gagal WHERE kunci = ? OR terakhir_at < ?', [
            $kunci,
            Waktu::db(Waktu::sekarang()->modify('-1 day')),
        ]);

        if (!User::bolehMasuk($baris)) {
            return self::tolak('Akun Anda tidak aktif. Hubungi Admin sekolah untuk mengaktifkannya kembali.');
        }

        $this->db->perbarui('users', $baris['id'], ['last_login_at' => Waktu::db()]);

        return ['user' => $baris, 'pesan' => ''];
    }

    /** @return int|null sisa percobaan setelah percobaan ini, atau null bila sedang terkunci */
    private function catatPercobaan(string $kunci): ?int
    {
        return $this->db->transaksi(function () use ($kunci): ?int {
            $sekarang = Waktu::sekarang();
            $this->db->jalankan(
                'INSERT INTO login_gagal (kunci, jumlah, terakhir_at) VALUES (?, 0, ?)
                 ON DUPLICATE KEY UPDATE kunci = kunci',
                [$kunci, Waktu::db($sekarang)],
            );
            $b = $this->db->satu('SELECT * FROM login_gagal WHERE kunci = ? FOR UPDATE', [$kunci]);
            \assert($b !== null);

            if ($b['terkunci_sampai'] !== null && $b['terkunci_sampai'] > Waktu::db($sekarang)) {
                return null;
            }

            // Hitungan dimulai lagi setelah kunci berakhir atau setelah 5 menit tanpa percobaan.
            $batas = Waktu::db($sekarang->modify('-' . self::MENIT_KUNCI . ' minutes'));
            $jumlah = $b['terkunci_sampai'] !== null || $b['terakhir_at'] <= $batas ? 1 : $b['jumlah'] + 1;
            $sampai = $jumlah >= self::MAKS_GAGAL ? $sekarang->modify('+' . self::MENIT_KUNCI . ' minutes') : null;

            $this->db->jalankan(
                'UPDATE login_gagal SET jumlah = ?, terakhir_at = ?, terkunci_sampai = ? WHERE kunci = ?',
                [$jumlah, Waktu::db($sekarang), $sampai === null ? null : Waktu::db($sampai), $kunci],
            );

            return self::MAKS_GAGAL - $jumlah;
        });
    }

    /** @return array{user: null, pesan: string} */
    private static function tolak(string $pesan): array
    {
        return ['user' => null, 'pesan' => $pesan];
    }

    private static function pesanTerkunci(): string
    {
        return 'Terlalu banyak percobaan gagal. Login dikunci selama ' . self::MENIT_KUNCI . ' menit, lalu coba lagi.';
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Pengguna;
use App\Core\Waktu;
use App\Models\Pengaturan;

final class PasswordService
{
    public const MIN = 5;

    public const MIN_ADMIN = 8;

    /** bcrypt mengabaikan byte setelah yang ke-72. */
    public const MAKS_BYTE = 72;

    private const UMUM = [
        'password', 'passw0rd', 'administrator', 'admin', 'sekolah', 'kehadiran', 'rahasia', 'qwerty', 'qwertyuiop',
        'indonesia', 'merdeka', 'bismillah', 'iloveyou', 'sayang', 'welcome', 'letmein', 'gantipassword',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly Pengaturan $pengaturan,
        private readonly int $bcryptCost,
    ) {
    }

    public function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => $this->bcryptCost]);
    }

    /** @return array{galat: array<string, string>, hash: string|null} */
    public function ganti(Pengguna $p, string $lama, string $baru, string $konfirmasi, AuditService $audit): array
    {
        $galat = [];
        $hashLama = (string) $this->db->nilai('SELECT password_hash FROM users WHERE id = ?', [$p->id]);
        if (!password_verify($lama, $hashLama)) {
            $galat['password_lama'] = 'Password lama salah. Ketik password yang Anda pakai untuk masuk.';
        }
        $pesan = $this->periksaBaru($baru, $p->tipe === 'admin', $p->username);
        if ($pesan !== null) {
            $galat['password_baru'] = $pesan;
        }
        if ($baru !== $konfirmasi) {
            $galat['konfirmasi'] = 'Konfirmasi tidak sama dengan password baru. Ketik ulang keduanya.';
        }
        if ($galat !== []) {
            return ['galat' => $galat, 'hash' => null];
        }

        $hash = $this->hash($baru);
        $this->db->transaksi(function () use ($p, $hash, $audit): void {
            $this->db->perbarui('users', $p->id, [
                'password_hash' => $hash,
                'wajib_ganti_password' => 0,
                'password_changed_at' => Waktu::db(),
            ]);
            $audit->catat('ganti_password', 'users', $p->id);
        });

        return ['galat' => [], 'hash' => $hash];
    }

    /** @return string|null pesan kesalahan, atau null bila password boleh dipakai */
    public function periksaBaru(string $password, bool $admin, string $username): ?string
    {
        $min = $admin ? self::MIN_ADMIN : self::MIN;
        if (mb_strlen($password) < $min) {
            return "Password baru minimal $min karakter.";
        }
        if (strlen($password) > self::MAKS_BYTE) {
            return 'Password baru terlalu panjang. Maksimal ' . self::MAKS_BYTE . ' byte (sekitar 72 huruf atau angka).';
        }
        foreach (['password_default_guru', 'password_default_sekretaris'] as $kunci) {
            $default = $this->pengaturan->ambil($kunci);
            if ($default !== null && $default !== '' && password_verify($password, $default)) {
                return 'Password baru tidak boleh sama dengan password default. Pilih password lain.';
            }
        }
        if ($admin && self::mudahDitebak($password, $username)) {
            return 'Password terlalu mudah ditebak. Hindari kata umum, urutan seperti 12345678, dan username Anda.';
        }

        return null;
    }

    public static function periksaDefault(string $password): ?string
    {
        return match (true) {
            mb_strlen($password) < self::MIN => 'Password default minimal ' . self::MIN . ' karakter.',
            strlen($password) > self::MAKS_BYTE => 'Password default maksimal ' . self::MAKS_BYTE . ' byte.',
            default => null,
        };
    }

    /** Hash password default untuk tipe akun guru atau siswa. */
    public function hashDefault(string $tipe): string
    {
        [$kunci, $label] = $tipe === 'guru'
            ? ['password_default_guru', 'Password Default Guru']
            : ['password_default_sekretaris', 'Password Default Sekretaris'];
        $hash = $this->pengaturan->ambil($kunci);
        if ($hash === null || $hash === '') {
            throw new AturanException("$label belum diatur. Isi dulu di menu Pengaturan Sekolah, lalu ulangi.");
        }

        return $hash;
    }

    public static function mudahDitebak(string $password, string $username): bool
    {
        $p = mb_strtolower($password);
        // Satu atau dua karakter yang diulang-ulang, misalnya "aaaaaaaa" atau "12121212".
        if (count(array_unique(mb_str_split($p))) <= 2) {
            return true;
        }
        foreach (['01234567890123456789', 'abcdefghijklmnopqrstuvwxyz', 'qwertyuiopasdfghjklzxcvbnm'] as $urutan) {
            if (str_contains($urutan, $p) || str_contains(strrev($urutan), $p)) {
                return true;
            }
        }
        // Kata umum atau username yang hanya ditambahi angka/tanda baca, misalnya "Admin123!".
        $inti = preg_replace('/^[^a-z]+|[^a-z]+$/', '', $p);

        return in_array($p, self::UMUM, true)
            || in_array($inti, self::UMUM, true)
            || ($username !== '' && ($p === $username || $inti === preg_replace('/^[^a-z]+|[^a-z]+$/', '', $username)));
    }
}

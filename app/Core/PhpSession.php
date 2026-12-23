<?php

declare(strict_types=1);

namespace App\Core;

final class PhpSession extends Session
{
    public function __construct(string $folder, int $menit, bool $secure)
    {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) ($menit * 60));
        // Debian/Ubuntu mematikan pembersihan sesi bawaan untuk folder di luar /var/lib/php.
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
        session_save_path($folder);
        session_name('kehadiran_sesi');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        if (!session_start()) {
            throw new \RuntimeException('Sesi tidak bisa dimulai. Periksa izin folder storage/sesi.');
        }

        $this->data = &$_SESSION;

        $terakhir = $this->data['aktivitas'] ?? null;
        if (is_int($terakhir) && time() - $terakhir > $menit * 60) {
            $this->kosongkan();
        }
        $this->data['aktivitas'] = time();
    }

    public function gantiId(): void
    {
        session_regenerate_id(true);
    }
}

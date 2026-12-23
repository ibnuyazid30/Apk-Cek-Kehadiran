<?php

declare(strict_types=1);

namespace App\Core;

final class Log
{
    public function __construct(private readonly string $folder)
    {
    }

    /** Isi permintaan (password, keterangan siswa) sengaja tidak ikut dicatat. */
    public function galat(\Throwable $e, string $konteks = ''): void
    {
        $baris = sprintf(
            "[%s] %s %s: %s di %s:%d\n%s\n",
            date('Y-m-d H:i:s'),
            $konteks,
            $e::class,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString(),
        );
        $berkas = $this->folder . '/app-' . date('Y-m-d') . '.log';
        if (@file_put_contents($berkas, $baris, FILE_APPEND | LOCK_EX) === false) {
            error_log($baris);
        }
    }
}

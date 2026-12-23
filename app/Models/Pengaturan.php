<?php

declare(strict_types=1);

namespace App\Models;

final class Pengaturan extends Model
{
    /** @var array<string, string|null>|null */
    private ?array $semua = null;

    public function ambil(string $kunci): ?string
    {
        $this->semua ??= array_column($this->db->semua('SELECT `key`, `value` FROM pengaturan'), 'value', 'key');

        return $this->semua[$kunci] ?? null;
    }

    public function simpan(string $kunci, ?string $nilai): void
    {
        $this->db->jalankan(
            'INSERT INTO pengaturan (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = ?',
            [$kunci, $nilai, $nilai],
        );
        $this->semua = null;
    }
}

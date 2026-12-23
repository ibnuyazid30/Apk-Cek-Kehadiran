<?php

declare(strict_types=1);

namespace App\Core;

/** Satu halaman dari daftar yang panjang. */
final class Halaman
{
    public const PER_HALAMAN = 25;

    /** @param list<array<string, mixed>> $data */
    private function __construct(
        public readonly array $data,
        public readonly int $total,
        public readonly int $nomor,
        public readonly int $jumlah,
        public readonly int $perHalaman,
    ) {
    }

    /** @param array<int, mixed> $param */
    public static function ambil(Database $db, string $kolom, string $dari, array $param, string $urut, int $nomor, int $per = self::PER_HALAMAN): self
    {
        $total = (int) $db->nilai("SELECT COUNT(*) FROM $dari", $param);
        $jumlah = max(1, (int) ceil($total / $per));
        $nomor = min(max(1, $nomor), $jumlah);
        $data = $db->semua("SELECT $kolom FROM $dari ORDER BY $urut LIMIT ? OFFSET ?", [...$param, $per, ($nomor - 1) * $per]);

        return new self($data, $total, $nomor, $jumlah, $per);
    }

    /** @param list<array<string, mixed>> $semua */
    public static function dariLarik(array $semua, int $nomor, int $per = self::PER_HALAMAN): self
    {
        $jumlah = max(1, (int) ceil(count($semua) / $per));
        $nomor = min(max(1, $nomor), $jumlah);

        return new self(array_slice($semua, ($nomor - 1) * $per, $per), count($semua), $nomor, $jumlah, $per);
    }

    /** Pola LIKE "mengandung", dengan karakter khusus dinetralkan. */
    public static function mengandung(string $cari): string
    {
        return '%' . addcslashes($cari, '\\%_') . '%';
    }
}

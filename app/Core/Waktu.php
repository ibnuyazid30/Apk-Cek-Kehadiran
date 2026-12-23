<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeInterface;

/** Satu-satunya sumber waktu aplikasi, supaya zona waktu seragam dan bisa dibekukan di tes. */
final class Waktu
{
    private const HARI = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

    private const BULAN = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    private static ?DateTimeImmutable $beku = null;

    public static function sekarang(): DateTimeImmutable
    {
        return self::$beku ?? new DateTimeImmutable();
    }

    public static function bekukan(?string $waktu): void
    {
        self::$beku = $waktu === null ? null : new DateTimeImmutable($waktu);
    }

    /** Format DATETIME database. */
    public static function db(?DateTimeInterface $waktu = null): string
    {
        return ($waktu ?? self::sekarang())->format('Y-m-d H:i:s');
    }

    /** Contoh: "23 Desember 2026" */
    public static function tanggal(DateTimeInterface|string $waktu): string
    {
        $w = is_string($waktu) ? new DateTimeImmutable($waktu) : $waktu;

        return $w->format('j') . ' ' . self::BULAN[(int) $w->format('n')] . ' ' . $w->format('Y');
    }

    /** Contoh: "Rabu, 23 Desember 2026" */
    public static function hariTanggal(DateTimeInterface|string $waktu): string
    {
        $w = is_string($waktu) ? new DateTimeImmutable($waktu) : $waktu;

        return self::HARI[(int) $w->format('N')] . ', ' . self::tanggal($w);
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

/** Pemeriksaan isian yang dipakai berulang. Mengembalikan pesan kesalahan, atau null bila benar. */
final class Periksa
{
    public static function teks(string $nilai, string $label, int $maks, bool $wajib = true): ?string
    {
        return match (true) {
            $wajib && $nilai === '' => "$label wajib diisi.",
            mb_strlen($nilai) > $maks => "$label maksimal $maks karakter.",
            default => null,
        };
    }

    public static function nip(string $nilai): ?string
    {
        return $nilai === '' || preg_match('/^[0-9]{18}$/D', $nilai) ? null : 'NIP harus 18 digit angka, tanpa spasi.';
    }

    public static function email(string $nilai): ?string
    {
        return $nilai === '' || (mb_strlen($nilai) <= 150 && filter_var($nilai, FILTER_VALIDATE_EMAIL) !== false)
            ? null
            : 'Format email tidak benar. Contoh: nama@sekolah.sch.id.';
    }

    public static function username(string $nilai): ?string
    {
        return preg_match('/^(?=.*[a-z])[a-z0-9._]{3,50}$/D', $nilai)
            ? null
            : 'Username harus 3-50 karakter: huruf kecil, angka, titik, atau garis bawah, dengan minimal satu huruf.';
    }

    public static function angka(string $nilai, string $label, int $min, int $maks): ?string
    {
        return preg_match('/^[0-9]{1,4}$/D', $nilai) && (int) $nilai >= $min && (int) $nilai <= $maks
            ? null
            : "$label harus berupa angka $min sampai $maks.";
    }

    /** Tanggal YYYY-MM-DD yang benar-benar ada. */
    public static function tanggal(string $nilai, string $label): ?string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $nilai);

        return $d !== false && $d->format('Y-m-d') === $nilai && $nilai >= '2000-01-01' && $nilai <= '2100-12-31'
            ? null
            : "$label harus berupa tanggal yang benar.";
    }

    /** @param list<string> $pilihan */
    public static function pilihan(string $nilai, string $label, array $pilihan): ?string
    {
        return in_array($nilai, $pilihan, true) ? null : "Pilih $label dari daftar.";
    }
}

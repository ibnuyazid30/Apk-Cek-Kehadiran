<?php

declare(strict_types=1);

namespace App\Core;

use Dotenv\Dotenv;

final class Config
{
    /** @param array<string, mixed> $nilai */
    public function __construct(private readonly array $nilai)
    {
    }

    public static function muat(string $akar): self
    {
        Dotenv::createImmutable($akar)->safeLoad();

        return new self(require $akar . '/config/app.php');
    }

    /** Variabel lingkungan proses menang atas isi .env. */
    public static function env(string $kunci, string $bawaan = ''): string
    {
        $nilai = getenv($kunci);
        if ($nilai === false) {
            $nilai = $_ENV[$kunci] ?? $bawaan;
        }

        return (string) $nilai;
    }

    public function ambil(string $kunci): mixed
    {
        if (!array_key_exists($kunci, $this->nilai)) {
            throw new \InvalidArgumentException("Konfigurasi '$kunci' tidak dikenal.");
        }

        return $this->nilai[$kunci];
    }

    /** Salinan konfigurasi dengan satu nilai diganti. */
    public function dengan(string $kunci, mixed $nilai): self
    {
        return new self([$kunci => $nilai] + $this->nilai);
    }
}

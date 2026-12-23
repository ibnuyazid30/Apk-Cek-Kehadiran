<?php

declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    public const NAMA = '_token';

    public function __construct(private readonly Session $sesi)
    {
    }

    public function token(): string
    {
        $token = $this->sesi->ambil('csrf');
        if (!is_string($token)) {
            $token = bin2hex(random_bytes(32));
            $this->sesi->simpan('csrf', $token);
        }

        return $token;
    }

    public function cocok(string $token): bool
    {
        $asli = $this->sesi->ambil('csrf');

        return is_string($asli) && $token !== '' && hash_equals($asli, $token);
    }

    public function input(): string
    {
        return '<input type="hidden" name="' . self::NAMA . '" value="' . e($this->token()) . '">';
    }
}

<?php

declare(strict_types=1);

namespace App\Core;

/** Satu berkas unggahan yang sudah dipastikan berasal dari permintaan ini. */
final class Berkas
{
    public function __construct(
        public readonly string $path,
        public readonly string $nama,
        public readonly int $ukuran,
        public readonly int $galat = UPLOAD_ERR_OK,
    ) {
    }

    /** @param array<string, mixed> $f isi $_FILES */
    public static function dariPhp(array $f): ?self
    {
        if (!is_string($f['tmp_name'] ?? null) || !is_int($f['error'] ?? null) || $f['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($f['error'] === UPLOAD_ERR_OK && !is_uploaded_file($f['tmp_name'])) {
            return null;
        }

        return new self($f['tmp_name'], (string) $f['name'], (int) $f['size'], $f['error']);
    }

    public function terlaluBesar(int $maks): bool
    {
        return $this->ukuran > $maks || in_array($this->galat, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
    }
}

<?php

declare(strict_types=1);

namespace App\Core;

final class Pengguna
{
    public function __construct(
        public readonly int $id,
        public readonly string $username,
        public readonly string $nama,
        public readonly string $tipe,
        public readonly ?int $guruId,
        public readonly ?int $siswaId,
        public readonly bool $wajibGantiPassword,
        public readonly Peran $peran,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

/** Isian formulir tidak sah. Kunci larik adalah nama kolom formulir. */
final class ValidasiException extends \RuntimeException
{
    /** @param non-empty-array<string, string> $galat */
    public function __construct(public readonly array $galat)
    {
        parent::__construct(implode(' ', $galat));
    }

    /** @param array<string, string|null> $galat nilai null berarti kolom itu benar */
    public static function bilaAda(array $galat): void
    {
        $galat = array_filter($galat, static fn (?string $g): bool => $g !== null);
        if ($galat !== []) {
            throw new self($galat);
        }
    }
}

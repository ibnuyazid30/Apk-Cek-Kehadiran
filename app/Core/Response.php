<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    /** @param array<string, string> $header */
    public function __construct(
        public readonly string $isi = '',
        public readonly int $status = 200,
        private array $header = ['Content-Type' => 'text/html; charset=UTF-8'],
    ) {
    }

    /** Redirect 303 supaya browser selalu memakai GET setelah POST. */
    public static function alihkan(string $path): self
    {
        return new self('', 303, ['Location' => $path]);
    }

    public static function unduhCsv(string $isi, string $nama): self
    {
        return new self($isi, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $nama . '"',
        ]);
    }

    public function denganHeader(string $nama, string $nilai): self
    {
        $baru = clone $this;
        $baru->header[$nama] = $nilai;

        return $baru;
    }

    public function header(string $nama): ?string
    {
        return $this->header[$nama] ?? null;
    }

    public function kirim(): void
    {
        http_response_code($this->status);
        foreach ($this->header as $nama => $nilai) {
            header("$nama: $nilai");
        }
        echo $this->isi;
    }
}

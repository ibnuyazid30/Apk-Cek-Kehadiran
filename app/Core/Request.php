<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    /** @var array<string, string> parameter dari pola route, misalnya {kelas} */
    private array $param = [];

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     * @param array<string, mixed> $server
     */
    public function __construct(
        public readonly string $metode,
        public readonly string $path,
        private readonly array $query = [],
        private readonly array $post = [],
        private readonly array $files = [],
        private readonly array $server = [],
    ) {
    }

    public static function dariGlobal(): self
    {
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $path = is_string($path) ? '/' . trim(rawurldecode($path), '/') : '/';
        $metode = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        return new self($metode === 'HEAD' ? 'GET' : $metode, $path, $_GET, $_POST, $_FILES, $_SERVER);
    }

    /** Input teks yang sudah dirapikan. Nilai bukan teks (misalnya array) dianggap kosong. */
    public function teks(string $kunci): string
    {
        return trim($this->mentah($kunci));
    }

    /** Input teks apa adanya, untuk password. */
    public function mentah(string $kunci): string
    {
        $nilai = $this->post[$kunci] ?? $this->query[$kunci] ?? '';

        return is_string($nilai) && mb_check_encoding($nilai, 'UTF-8') ? $nilai : '';
    }

    /** @return array<mixed> */
    public function larik(string $kunci): array
    {
        $nilai = $this->post[$kunci] ?? $this->query[$kunci] ?? [];

        return is_array($nilai) ? $nilai : [];
    }

    /**
     * Seluruh isian formulir untuk ditampilkan kembali, tanpa password dan token.
     *
     * @return array<string, mixed>
     */
    public function isian(): array
    {
        return array_filter(
            $this->post,
            static fn (int|string $k): bool => $k !== Csrf::NAMA && !str_contains((string) $k, 'password'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    public function berkas(string $kunci): ?Berkas
    {
        $berkas = $this->files[$kunci] ?? null;

        return $berkas instanceof Berkas ? $berkas : (is_array($berkas) ? Berkas::dariPhp($berkas) : null);
    }

    /** PHP membuang seluruh isian bila kiriman melebihi post_max_size. */
    public function kirimanTerbuang(): bool
    {
        return $this->metode === 'POST' && $this->post === [] && $this->files === []
            && (int) ($this->server['CONTENT_LENGTH'] ?? 0) > max(1, ini_parse_quantity((string) ini_get('post_max_size')));
    }

    /** Alamat halaman ini beserta filter-nya, untuk kembali setelah sebuah aksi. */
    public function alamat(): string
    {
        return $this->path . ($this->query === [] ? '' : '?' . http_build_query($this->query));
    }

    /** @return array<string, mixed> */
    public function query(): array
    {
        return $this->query;
    }

    /** @param array<string, string> $param */
    public function pasangParam(array $param): void
    {
        $this->param = $param;
    }

    public function param(string $nama): string
    {
        return $this->param[$nama] ?? '';
    }

    /** Parameter route berupa ID. Selain angka positif dianggap halaman tidak ditemukan. */
    public function id(string $nama): int
    {
        $nilai = $this->param($nama);
        if (!preg_match('/^[1-9][0-9]{0,9}$/', $nilai)) {
            throw new HttpException(404);
        }

        return (int) $nilai;
    }

    public function punyaParam(string $nama): bool
    {
        return isset($this->param[$nama]);
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '');
    }

    public function userAgent(): string
    {
        return mb_substr(mb_scrub((string) ($this->server['HTTP_USER_AGENT'] ?? ''), 'UTF-8'), 0, 255);
    }
}

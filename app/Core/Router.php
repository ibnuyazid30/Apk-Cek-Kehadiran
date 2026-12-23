<?php

declare(strict_types=1);

namespace App\Core;

/**
 * @phpstan-type Route array{metode: string, pola: string, handler: array{class-string, string}, middleware: list<string>}
 */
final class Router
{
    /** @var list<Route> */
    private array $daftar = [];

    /**
     * @param array{class-string, string} $handler
     * @param list<string> $middleware
     */
    public function get(string $pola, array $handler, array $middleware = []): void
    {
        $this->tambah('GET', $pola, $handler, $middleware);
    }

    /**
     * @param array{class-string, string} $handler
     * @param list<string> $middleware
     */
    public function post(string $pola, array $handler, array $middleware = []): void
    {
        $this->tambah('POST', $pola, $handler, $middleware);
    }

    /**
     * @param array{class-string, string} $handler
     * @param list<string> $middleware
     */
    private function tambah(string $metode, string $pola, array $handler, array $middleware): void
    {
        $this->daftar[] = compact('metode', 'pola', 'handler', 'middleware');
    }

    /** @return array{route: Route, param: array<string, string>} */
    public function cocokkan(string $metode, string $path): array
    {
        $adaPath = false;
        foreach ($this->daftar as $route) {
            $regex = '#^' . preg_replace('/\{([a-z_]+)\}/', '(?<$1>[^/]+)', $route['pola']) . '$#D';
            if (!preg_match($regex, $path, $hasil)) {
                continue;
            }
            $adaPath = true;
            if ($route['metode'] === $metode) {
                return ['route' => $route, 'param' => array_filter($hasil, 'is_string', ARRAY_FILTER_USE_KEY)];
            }
        }

        throw new HttpException($adaPath ? 405 : 404);
    }

    /** @return list<Route> */
    public function semua(): array
    {
        return $this->daftar;
    }

    /** Dipakai menu: tautan ke halaman yang belum dibuat tidak ditampilkan. */
    public function ada(string $metode, string $path): bool
    {
        try {
            $this->cocokkan($metode, $path);

            return true;
        } catch (HttpException) {
            return false;
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Core;

final class View
{
    public function __construct(private readonly string $folder)
    {
    }

    /**
     * Render template di dalam layout. Template bisa mengisi $judul untuk layout lewat $data.
     *
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data, string $layout): string
    {
        return $this->sertakan('layouts/' . $layout, $data + ['isi' => $this->sertakan($template, $data)]);
    }

    /** @param array<string, mixed> $data */
    private function sertakan(string $__template, array $data): string
    {
        $__berkas = $this->folder . '/' . $__template . '.php';
        if (!is_file($__berkas)) {
            throw new \RuntimeException("Template '$__template' tidak ditemukan.");
        }
        extract($data, EXTR_SKIP);
        $__tingkat = ob_get_level();
        ob_start();
        try {
            require $__berkas;

            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            while (ob_get_level() > $__tingkat) {
                ob_end_clean();
            }
            throw $e;
        }
    }
}

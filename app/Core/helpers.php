<?php

declare(strict_types=1);

/** Escape teks untuk HTML. Semua keluaran di template wajib melewati fungsi ini. */
function e(string|int|float|null $teks): string
{
    return htmlspecialchars((string) $teks, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Alamat berkas statis, dengan penanda waktu ubah supaya cache browser ikut diperbarui. */
function aset(string $path): string
{
    $berkas = dirname(__DIR__, 2) . '/public/assets/' . $path;

    return '/assets/' . $path . (is_file($berkas) ? '?v=' . filemtime($berkas) : '');
}

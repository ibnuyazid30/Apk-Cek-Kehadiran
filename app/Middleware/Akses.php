<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Aplikasi;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

/** akses:wali_kelas - {kelas} pada alamat harus kelas milik pengguna di semester aktif. */
final class Akses implements Middleware
{
    public function periksa(Request $req, Aplikasi $app, string $argumen): ?Response
    {
        $peran = $app->auth->pengguna()?->peran;
        $milik = match ($argumen) {
            'wali_kelas' => $peran?->kelasWali,
            'sekretaris' => $peran?->kelasSekretaris,
            default => throw new \LogicException("Akses '$argumen' tidak dikenal."),
        };
        if ($milik === null || $milik['id'] !== $req->id('kelas')) {
            throw new HttpException(403, 'Anda hanya bisa membuka data kelas Anda sendiri. Pilih kelas Anda lewat menu.');
        }

        return null;
    }
}

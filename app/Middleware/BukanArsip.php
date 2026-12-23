<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Aplikasi;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

/** Menolak perubahan pada {kelas} atau {semester} yang sudah menjadi arsip. */
final class BukanArsip implements Middleware
{
    public function periksa(Request $req, Aplikasi $app, string $argumen): ?Response
    {
        $status = $req->punyaParam('kelas')
            ? $app->semester->statusKelas($req->id('kelas'))
            : $app->semester->status($req->id('semester'));
        if ($status === null) {
            throw new HttpException(404);
        }
        if ($status === 'arsip') {
            throw new HttpException(403, 'Semester ini sudah menjadi arsip, sehingga datanya hanya bisa dilihat.');
        }

        return null;
    }
}

<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Aplikasi;
use App\Core\Request;
use App\Core\Response;

/** Wajib login. Pengguna dengan password default hanya boleh ke halaman ganti password. */
final class Auth implements Middleware
{
    public function periksa(Request $req, Aplikasi $app, string $argumen): ?Response
    {
        $pengguna = $app->auth->pengguna();
        if ($pengguna === null) {
            return Response::alihkan('/login');
        }
        if ($pengguna->wajibGantiPassword && !in_array($req->path, ['/ganti-password', '/logout'], true)) {
            return Response::alihkan('/ganti-password');
        }

        return null;
    }
}

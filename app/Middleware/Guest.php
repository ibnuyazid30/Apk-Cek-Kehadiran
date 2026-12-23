<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Aplikasi;
use App\Core\Request;
use App\Core\Response;

/** Hanya untuk yang belum login. */
final class Guest implements Middleware
{
    public function periksa(Request $req, Aplikasi $app, string $argumen): ?Response
    {
        return $app->auth->pengguna() === null ? null : Response::alihkan('/');
    }
}

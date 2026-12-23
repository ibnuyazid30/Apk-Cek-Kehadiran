<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Aplikasi;
use App\Core\Csrf as TokenCsrf;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

/** Setiap permintaan yang bukan GET wajib membawa token yang sah. */
final class Csrf implements Middleware
{
    public function periksa(Request $req, Aplikasi $app, string $argumen): ?Response
    {
        if ($req->kirimanTerbuang()) {
            throw new HttpException(413);
        }
        if ($req->metode !== 'GET' && !$app->csrf->cocok($req->mentah(TokenCsrf::NAMA))) {
            throw new HttpException(419);
        }

        return null;
    }
}

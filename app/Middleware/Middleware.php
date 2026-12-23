<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Aplikasi;
use App\Core\Request;
use App\Core\Response;

interface Middleware
{
    /** Kembalikan null untuk meneruskan, Response untuk mengalihkan, atau lempar HttpException untuk menolak. */
    public function periksa(Request $req, Aplikasi $app, string $argumen): ?Response;
}

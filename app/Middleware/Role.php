<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Aplikasi;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

/** Contoh: role:admin atau role:admin,wali_kelas (cukup salah satu). */
final class Role implements Middleware
{
    public function periksa(Request $req, Aplikasi $app, string $argumen): ?Response
    {
        $peran = $app->auth->pengguna()?->peran;
        foreach (explode(',', $argumen) as $nama) {
            if ($peran?->punya($nama)) {
                return null;
            }
        }

        throw new HttpException(403);
    }
}

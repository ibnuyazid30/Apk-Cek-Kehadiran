<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Aplikasi;
use App\Core\HttpException;
use App\Core\Pengguna;

abstract class Controller
{
    public function __construct(protected readonly Aplikasi $app)
    {
    }

    /** Pengguna yang sedang login. Route-nya harus memakai middleware auth. */
    protected function pengguna(): Pengguna
    {
        return $this->app->auth->pengguna() ?? throw new HttpException(403);
    }
}

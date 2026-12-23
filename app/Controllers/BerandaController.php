<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;

final class BerandaController extends Controller
{
    public function index(Request $req): Response
    {
        return $this->app->tampilkan('beranda/index', ['judul' => 'Beranda']);
    }
}

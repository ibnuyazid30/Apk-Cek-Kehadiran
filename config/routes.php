<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\BerandaController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/login', [AuthController::class, 'formLogin'], ['guest']);
    $r->post('/login', [AuthController::class, 'login'], ['guest']);
    $r->post('/logout', [AuthController::class, 'logout'], ['auth']);

    $r->get('/ganti-password', [AuthController::class, 'formGantiPassword'], ['auth']);
    $r->post('/ganti-password', [AuthController::class, 'gantiPassword'], ['auth']);

    $r->get('/', [BerandaController::class, 'index'], ['auth']);
};

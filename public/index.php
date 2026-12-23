<?php

declare(strict_types=1);

use App\Core\Aplikasi;
use App\Core\Config;
use App\Core\Database;
use App\Core\Log;
use App\Core\PhpSession;
use App\Core\Request;
use App\Core\Router;

// Server bawaan PHP (pengembangan): layani berkas statis apa adanya.
if (PHP_SAPI === 'cli-server') {
    $statis = __DIR__ . rawurldecode((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH));
    if (is_file($statis) && $statis !== __FILE__) {
        return false;
    }
}

$akar = dirname(__DIR__);
require $akar . '/vendor/autoload.php';

error_reporting(E_ALL);
ini_set('display_errors', '0');
header_remove('X-Powered-By');
date_default_timezone_set('Asia/Jakarta');
set_error_handler(static function (int $tingkat, string $pesan, string $berkas, int $baris): bool {
    if ((error_reporting() & $tingkat) === 0) {
        return false;
    }
    throw new ErrorException($pesan, 0, $tingkat, $berkas, $baris);
});

try {
    $config = Config::muat($akar);
    $db = Database::sambung($config->ambil('db'));
    $https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off';
    $sesi = new PhpSession(
        $akar . '/storage/sesi',
        $config->ambil('sesi_menit'),
        $https || str_starts_with($config->ambil('url'), 'https://'),
    );
    $router = new Router();
    (require $akar . '/config/routes.php')($router);

    $respons = (new Aplikasi($akar, $config, $db, $sesi, $router))->tangani(Request::dariGlobal());
} catch (Throwable $e) {
    // Misalnya database tidak bisa dihubungi.
    (new Log($akar . '/storage/log'))->galat($e, 'memulai aplikasi');
    $respons = Aplikasi::denganHeaderKeamanan(Aplikasi::galatDarurat());
}

$respons->kirim();

<?php

declare(strict_types=1);

// Dipakai bersama oleh semua perintah terminal.

use App\Core\Config;
use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

date_default_timezone_set('Asia/Jakarta');

function gagal(string $pesan): never
{
    fwrite(STDERR, "GAGAL: $pesan\n");
    exit(1);
}

$config = Config::muat(dirname(__DIR__));
try {
    $db = Database::sambung($config->ambil('db'));
} catch (PDOException $e) {
    gagal("Tidak bisa terhubung ke database. Periksa DB_HOST, DB_NAME, DB_USER, dan DB_PASSWORD di .env.\n" . $e->getMessage());
}

<?php

declare(strict_types=1);

use App\Core\Config;

$env = Config::env('APP_ENV', 'production');

return [
    'env' => $env,
    // Produksi tidak pernah menampilkan detail error, apa pun isi APP_DEBUG.
    'debug' => $env !== 'production' && filter_var(Config::env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOL),
    'url' => rtrim(Config::env('APP_URL', 'http://localhost:8000'), '/'),
    'db' => [
        'host' => Config::env('DB_HOST', '127.0.0.1'),
        'port' => (int) Config::env('DB_PORT', '3306'),
        'nama' => Config::env('DB_NAME', 'kehadiran'),
        'user' => Config::env('DB_USER', 'kehadiran'),
        'password' => Config::env('DB_PASSWORD'),
    ],
    'folder_upload' => Config::env('UPLOAD_DIR', dirname(__DIR__) . '/storage/upload'),
    'folder_import' => dirname(__DIR__) . '/storage/import',
    'libur_ical_url' => Config::env('LIBUR_ICAL_URL', 'https://calendar.google.com/calendar/ical/id.indonesian%23holiday%40group.v.calendar.google.com/public/basic.ics'),
    'bcrypt_cost' => max(4, (int) Config::env('BCRYPT_COST', '12')),
    'sesi_menit' => max(5, (int) Config::env('SESSION_MINUTES', '480')),
];

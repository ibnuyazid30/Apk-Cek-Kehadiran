<?php

declare(strict_types=1);

// Pemakaian: php bin/pasang-database.php
// Membuat seluruh tabel, trigger, dan pengaturan awal di database yang masih kosong.

use App\Core\SkemaDatabase;

require __DIR__ . '/_mulai.php';

/** @var App\Core\Database $db */
$skema = new SkemaDatabase($db, dirname(__DIR__) . '/database');
if (!$skema->kosong()) {
    gagal('Database sudah berisi tabel, jadi tidak ada yang diubah. Pakai database kosong untuk pemasangan baru.');
}

try {
    $skema->pasang();
} catch (PDOException $e) {
    $petunjuk = ($e->errorInfo[1] ?? 0) === 1419
        ? "\nMySQL menolak membuat trigger. Jalankan sebagai root: SET PERSIST log_bin_trust_function_creators = 1;"
        : '';
    gagal('Pemasangan terhenti di tengah jalan. Kosongkan database lalu ulangi.' . $petunjuk . "\n" . $e->getMessage());
}

echo "Database siap. Lanjutkan dengan: php bin/buat-admin.php\n";

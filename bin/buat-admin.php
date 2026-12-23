<?php

declare(strict_types=1);

// Pemakaian:
//   php bin/buat-admin.php [username]                   (password ditanyakan)
//   printf '%s' "$PW" | php bin/buat-admin.php admin --stdin   (untuk skrip)
// Bila username sudah dipakai akun admin, password-nya di-reset dan akunnya diaktifkan.

use App\Core\Aplikasi;
use App\Core\Waktu;
use App\Models\Pengaturan;
use App\Models\User;
use App\Services\AuditService;
use App\Services\PasswordService;

require __DIR__ . '/_mulai.php';

/** @var App\Core\Config $config */
/** @var App\Core\Database $db */
function tanyaRahasia(string $label): string
{
    fwrite(STDOUT, $label);
    $sembunyi = stream_isatty(STDIN);
    if ($sembunyi) {
        shell_exec('stty -echo');
    }
    $isi = fgets(STDIN);
    if ($sembunyi) {
        shell_exec('stty echo');
        fwrite(STDOUT, "\n");
    }

    return rtrim((string) $isi, "\r\n");
}

$argumen = array_values(array_diff(array_slice($argv, 1), ['--stdin']));
$dariStdin = in_array('--stdin', $argv, true);

$username = $argumen[0] ?? '';
if ($username === '') {
    if ($dariStdin) {
        gagal('Sebutkan username, misalnya: php bin/buat-admin.php admin --stdin');
    }
    fwrite(STDOUT, 'Username admin: ');
    $username = trim((string) fgets(STDIN));
}
if (!preg_match('/^(?=.*[a-z])[a-z0-9._]{3,50}$/D', $username)) {
    gagal('Username harus 3-50 karakter: huruf kecil, angka, titik, atau garis bawah, dengan minimal satu huruf.');
}

$pengaturan = new Pengaturan($db);
Aplikasi::pasangZonaWaktu($pengaturan, $db);

$ada = (new User($db))->cariUsername($username);
if ($ada !== null && $ada['tipe'] !== 'admin') {
    gagal("Username '$username' sudah dipakai akun {$ada['tipe']}. Pilih username lain.");
}

if ($dariStdin) {
    $password = rtrim((string) stream_get_contents(STDIN), "\r\n");
} else {
    $password = tanyaRahasia($ada === null ? 'Password: ' : 'Password baru: ');
    if ($password !== tanyaRahasia('Ulangi password: ')) {
        gagal('Kedua password tidak sama. Jalankan perintah ini lagi.');
    }
}

$layanan = new PasswordService($db, $pengaturan, $config->ambil('bcrypt_cost'));
$pesan = mb_check_encoding($password, 'UTF-8')
    ? $layanan->periksaBaru($password, true, $username)
    : 'Password berisi karakter yang tidak dikenal.';
if ($pesan !== null) {
    gagal($pesan);
}

$db->transaksi(function () use ($db, $ada, $username, $layanan, $password): void {
    $data = [
        'password_hash' => $layanan->hash($password),
        'wajib_ganti_password' => 0,
        'aktif' => 1,
        'password_changed_at' => Waktu::db(),
    ];
    $id = $ada['id'] ?? null;
    if ($id === null) {
        $id = $db->sisipkan('users', ['username' => $username, 'tipe' => 'admin'] + $data);
    } else {
        $db->perbarui('users', $id, $data);
    }
    (new AuditService($db, userAgent: 'terminal'))
        ->catat($ada === null ? 'buat_admin' : 'reset_admin', 'users', $id, null, ['username' => $username]);
});

echo $ada === null
    ? "Akun admin '$username' berhasil dibuat.\n"
    : "Password akun admin '$username' berhasil di-reset.\n";

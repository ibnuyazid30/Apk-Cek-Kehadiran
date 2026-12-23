<?php
/** @var array{galat: array<string, string>, lama: array<string, mixed>} $form */
/** @var App\Core\Csrf $csrf */
/** @var App\Core\Pengguna $pengguna */

use App\Services\PasswordService;

$galat = $form['galat'];
$min = $pengguna->tipe === 'admin' ? PasswordService::MIN_ADMIN : PasswordService::MIN;
$kolom = [
    'password_lama' => ['Password lama', 'current-password', ''],
    'password_baru' => ['Password baru', 'new-password', "Minimal $min karakter dan berbeda dari password default."],
    'konfirmasi' => ['Ulangi password baru', 'new-password', ''],
];
?>
<div class="halaman-sempit">
    <h1 class="h4 mb-3">Ganti Password</h1>
    <?php if ($pengguna->wajibGantiPassword): ?>
    <div class="alert alert-warning" role="alert">Anda masih memakai password default. Ganti dulu supaya bisa membuka halaman lain.</div>
    <?php endif ?>
    <form class="kartu" method="post" action="/ganti-password" novalidate>
        <?= $csrf->input() ?>
        <input type="text" name="username" value="<?= e($pengguna->username) ?>" autocomplete="username" hidden>
        <?php foreach ($kolom as $nama => [$label, $isiOtomatis, $bantuan]): ?>
        <div class="mb-3">
            <label class="form-label" for="<?= $nama ?>"><?= e($label) ?></label>
            <div class="input-group<?= isset($galat[$nama]) ? ' has-validation' : '' ?>">
                <input class="form-control<?= isset($galat[$nama]) ? ' is-invalid' : '' ?>" type="password" id="<?= $nama ?>" name="<?= $nama ?>" autocomplete="<?= $isiOtomatis ?>" required>
                <button class="btn btn-outline-secondary" type="button" data-lihat-password="<?= $nama ?>" aria-label="Tampilkan <?= e(lcfirst($label)) ?>" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
                <?php if (isset($galat[$nama])): ?><div class="invalid-feedback"><?= e($galat[$nama]) ?></div><?php endif ?>
            </div>
            <?php if ($bantuan !== ''): ?><div class="form-text"><?= e($bantuan) ?></div><?php endif ?>
        </div>
        <?php endforeach ?>
        <button class="btn btn-primary" type="submit">Simpan password baru</button>
    </form>
</div>

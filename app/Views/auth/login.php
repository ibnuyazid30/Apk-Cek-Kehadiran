<?php
/** @var array{galat: array<string, string>, lama: array<string, mixed>} $form */
/** @var App\Core\Csrf $csrf */
$galat = $form['galat'];
?>
<div class="kartu">
    <h1 class="h5 mb-3">Masuk</h1>
    <?php if (isset($galat['umum'])): ?>
    <div class="alert alert-danger" role="alert"><?= e($galat['umum']) ?></div>
    <?php endif ?>
    <form method="post" action="/login" novalidate>
        <?= $csrf->input() ?>
        <div class="mb-3">
            <label class="form-label" for="username">Username</label>
            <input class="form-control<?= isset($galat['username']) ? ' is-invalid' : '' ?>" id="username" name="username" value="<?= e((string) ($form['lama']['username'] ?? '')) ?>" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" maxlength="50" required autofocus>
            <?php if (isset($galat['username'])): ?><div class="invalid-feedback"><?= e($galat['username']) ?></div><?php endif ?>
        </div>
        <div class="mb-4">
            <label class="form-label" for="password">Password</label>
            <div class="input-group<?= isset($galat['password']) ? ' has-validation' : '' ?>">
                <input class="form-control<?= isset($galat['password']) ? ' is-invalid' : '' ?>" type="password" id="password" name="password" autocomplete="current-password" required>
                <button class="btn btn-outline-secondary" type="button" data-lihat-password="password" aria-label="Tampilkan password" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
                <?php if (isset($galat['password'])): ?><div class="invalid-feedback"><?= e($galat['password']) ?></div><?php endif ?>
            </div>
        </div>
        <button class="btn btn-primary w-100" type="submit">Masuk</button>
    </form>
</div>
<p class="text-center text-redup small mt-3 mb-0">Lupa password? Minta Admin sekolah atau Wali Kelas untuk me-reset.</p>

<?php
/**
 * @var App\Core\Pengguna $pengguna
 * @var App\Core\Csrf $csrf
 * @var array<string, mixed>|null $semesterAktif
 * @var list<array{judul: string, item: list<array{label: string, path: string, ikon: string}>}> $menu
 */

use App\Models\Semester;

?>
<!doctype html>
<html lang="id">
<head>
<?php require __DIR__ . '/_kepala.php' ?>
</head>
<body>
<a class="visually-hidden-focusable lewati" href="#konten">Lewati ke isi halaman</a>
<header class="bilah-atas">
    <?php if ($menu !== []): ?>
    <button class="btn btn-ikon d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Buka menu">
        <i class="bi bi-list" aria-hidden="true"></i>
    </button>
    <?php endif ?>
    <a class="merek" href="/">
        <span class="merek-ikon"><i class="bi bi-clipboard-check" aria-hidden="true"></i></span>
        <span class="merek-nama"><?= e($namaSekolah) ?></span>
    </a>
    <span class="lencana-semester ms-auto<?= $semesterAktif === null ? ' kosong' : '' ?>">
        <span class="visually-hidden">Semester aktif:</span>
        <?= $semesterAktif === null ? '<span class="d-none d-sm-inline">Belum ada semester aktif</span><span class="d-sm-none">Tanpa semester</span>' : e(Semester::label($semesterAktif)) ?>
    </span>
    <form method="post" action="/logout" class="m-0">
        <?= $csrf->input() ?>
        <button class="btn btn-ikon" type="submit" aria-label="Logout" title="Logout"><i class="bi bi-box-arrow-right" aria-hidden="true"></i></button>
    </form>
</header>
<div class="kerangka">
    <?php if ($menu !== []): ?>
    <aside class="sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="sidebar" aria-label="Menu utama">
        <div class="offcanvas-header d-lg-none">
            <span class="fw-semibold">Menu</span>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Tutup menu"></button>
        </div>
        <div class="sidebar-isi">
            <div class="sidebar-profil">
                <div class="fw-semibold text-truncate"><?= e($pengguna->nama) ?></div>
                <div class="small text-redup"><?= e(implode(' · ', $pengguna->peran->label()) ?: 'Belum ada peran') ?></div>
            </div>
            <nav>
                <?php foreach ($menu as $kelompok): ?>
                <?php if ($kelompok['judul'] !== ''): ?><div class="sidebar-judul"><?= e($kelompok['judul']) ?></div><?php endif ?>
                <?php foreach ($kelompok['item'] as $item): ?>
                <a class="sidebar-tautan" href="<?= e($item['path']) ?>" data-menu>
                    <i class="bi bi-<?= e($item['ikon']) ?>" aria-hidden="true"></i><?= e($item['label']) ?>
                </a>
                <?php endforeach ?>
                <?php endforeach ?>
            </nav>
        </div>
    </aside>
    <?php endif ?>
    <main class="konten" id="konten">
        <?php require __DIR__ . '/_flash.php' ?>
        <?= $isi ?>
    </main>
</div>
</body>
</html>

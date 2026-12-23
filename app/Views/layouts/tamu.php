<!doctype html>
<html lang="id">
<head>
<?php require __DIR__ . '/_kepala.php' ?>
</head>
<body class="tamu">
<main class="tamu-kotak">
    <div class="text-center mb-4">
        <span class="merek-ikon merek-besar"><i class="bi bi-clipboard-check" aria-hidden="true"></i></span>
        <div class="fw-semibold fs-5 mt-3"><?= e($namaSekolah) ?></div>
        <div class="text-redup small">Sistem Kehadiran Siswa</div>
    </div>
    <?php require __DIR__ . '/_flash.php' ?>
    <?= $isi ?>
</main>
</body>
</html>

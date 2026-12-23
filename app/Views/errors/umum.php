<?php /** @var int $status */ /** @var string $judul */ /** @var string $pesan */ ?>
<div class="halaman-sempit kartu text-center">
    <div class="text-redup small mb-1">Kode <?= $status ?></div>
    <h1 class="h4"><?= e($judul) ?></h1>
    <p><?= e($pesan) ?></p>
    <a class="btn btn-primary" href="/">Ke Beranda</a>
</div>

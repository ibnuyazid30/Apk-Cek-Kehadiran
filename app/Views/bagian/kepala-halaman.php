<?php /** @var string $judul */ /** @var array{0: string, 1: string}|null $tombol */ /** @var string|null $kembali */ ?>
<div class="kepala-halaman">
    <div>
        <?php if (isset($kembali)): ?><a class="tautan-kembali" href="<?= e($kembali) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Kembali</a><?php endif ?>
        <h1 class="h4 mb-0"><?= e($judul) ?></h1>
    </div>
    <?php if (isset($tombol)): ?><a class="btn btn-primary" href="<?= e($tombol[1]) ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i> <?= e($tombol[0]) ?></a><?php endif ?>
</div>

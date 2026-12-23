<?php
/** @var App\Core\Halaman $halaman */
/** @var App\Core\Request $req */
$alamat = static fn (int $n): string => $req->path . '?' . http_build_query(['hal' => $n] + $req->query());
$awal = ($halaman->nomor - 1) * $halaman->perHalaman + 1;
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
    <div class="small text-redup"><?= $halaman->total === 0 ? '0 data' : e($awal . '–' . ($awal + count($halaman->data) - 1) . ' dari ' . number_format($halaman->total, 0, ',', '.') . ' data') ?></div>
    <?php if ($halaman->jumlah > 1): ?>
    <nav class="d-flex align-items-center gap-2" aria-label="Pindah halaman">
        <a class="btn btn-outline-secondary<?= $halaman->nomor === 1 ? ' disabled' : '' ?>"<?= $halaman->nomor === 1 ? ' aria-disabled="true" tabindex="-1"' : '' ?> href="<?= e($alamat($halaman->nomor - 1)) ?>">Sebelumnya</a>
        <span class="small">Hal. <?= $halaman->nomor ?> dari <?= $halaman->jumlah ?></span>
        <a class="btn btn-outline-secondary<?= $halaman->nomor === $halaman->jumlah ? ' disabled' : '' ?>"<?= $halaman->nomor === $halaman->jumlah ? ' aria-disabled="true" tabindex="-1"' : '' ?> href="<?= e($alamat($halaman->nomor + 1)) ?>">Berikutnya</a>
    </nav>
    <?php endif ?>
</div>

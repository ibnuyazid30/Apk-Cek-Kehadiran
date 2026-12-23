<?php
/** @var list<array{tipe: string, pesan: string}> $flash */
$gaya = ['sukses' => ['success', 'check-circle'], 'peringatan' => ['warning', 'exclamation-triangle'], 'galat' => ['danger', 'x-circle']];
foreach ($flash as $f):
    [$warna, $ikon] = $gaya[$f['tipe']] ?? ['info', 'info-circle'];
?>
<div class="alert alert-<?= $warna ?> d-flex gap-2" role="<?= $f['tipe'] === 'sukses' ? 'status' : 'alert' ?>">
    <i class="bi bi-<?= $ikon ?>" aria-hidden="true"></i>
    <div><?= e($f['pesan']) ?></div>
</div>
<?php endforeach ?>

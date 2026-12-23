<?php /** @var string $aksi */ /** @var string $konfirmasi */ /** @var App\Core\Csrf $csrf */ ?>
<form class="mt-4" method="post" action="<?= e($aksi) ?>" data-konfirmasi="<?= e($konfirmasi) ?>" data-tombol="Hapus" data-bahaya>
    <?= $csrf->input() ?>
    <button class="btn btn-outline-danger" type="submit"><i class="bi bi-trash" aria-hidden="true"></i> Hapus</button>
</form>

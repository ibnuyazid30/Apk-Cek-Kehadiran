<?php
/** @var array<string, mixed>|null $mapel */
/** @var App\Core\Formulir $form */
/** @var App\Core\Csrf $csrf */
$kembali = '/admin/mapel';
require __DIR__ . '/../../bagian/kepala-halaman.php';
?>
<div class="halaman-form">
    <form class="kartu" method="post" action="/admin/mapel/<?= $mapel === null ? 'tambah' : $mapel['id'] ?>" novalidate>
        <?= $csrf->input() ?>
        <?= $form->teks('kode', 'Kode', 'Huruf besar, angka, titik, garis bawah, atau tanda hubung. Misalnya MTK atau B.IND.', ['maxlength' => 20, 'required' => true, 'autocapitalize' => 'characters', 'autocomplete' => 'off']) ?>
        <?= $form->teks('nama', 'Nama', '', ['maxlength' => 100, 'required' => true, 'autocomplete' => 'off']) ?>
        <button class="btn btn-primary" type="submit">Simpan</button>
    </form>
    <?php if ($mapel !== null) {
        $aksi = "/admin/mapel/{$mapel['id']}/hapus";
        $konfirmasi = "Hapus mata pelajaran {$mapel['nama']}?";
        require __DIR__ . '/../../bagian/hapus.php';
    } ?>
</div>

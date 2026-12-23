<?php
/** @var array<string, mixed>|null $guru */
/** @var App\Core\Formulir $form */
/** @var App\Core\Csrf $csrf */
/** @var array<int, string> $mapel */
/** @var bool $sandiDefaultTerisi */
$kembali = '/admin/guru';
require __DIR__ . '/../../bagian/kepala-halaman.php';
?>
<div class="halaman-form">
    <?php if ($guru === null && !$sandiDefaultTerisi): ?>
    <div class="alert alert-warning">Password Default Guru belum diatur, sehingga akun guru belum bisa dibuat. <a href="/admin/pengaturan">Isi di Pengaturan Sekolah</a>.</div>
    <?php endif ?>
    <?php if ($mapel === []): ?>
    <div class="alert alert-warning">Belum ada mata pelajaran. <a href="/admin/mapel/tambah">Tambahkan dulu</a>, karena setiap guru harus mengampu minimal satu.</div>
    <?php endif ?>
    <form class="kartu" method="post" action="/admin/guru/<?= $guru === null ? 'tambah' : $guru['id'] ?>" novalidate>
        <?= $csrf->input() ?>
        <?= $form->teks('nama', 'Nama', '', ['maxlength' => 100, 'required' => true, 'autocomplete' => 'off']) ?>
        <div class="row">
            <div class="col-md-6"><?= $form->teks('nip', 'NIP', '18 digit, boleh dikosongkan.', ['maxlength' => 18, 'inputmode' => 'numeric', 'autocomplete' => 'off']) ?></div>
            <div class="col-md-6"><?= $form->teks('email', 'Email', 'Boleh dikosongkan.', ['type' => 'email', 'maxlength' => 150, 'autocomplete' => 'off']) ?></div>
            <div class="col-md-6"><?= $form->pilih('mapel_1', 'Mata pelajaran 1', ['' => '– Pilih –'] + $mapel) ?></div>
            <div class="col-md-6"><?= $form->pilih('mapel_2', 'Mata pelajaran 2', ['' => '– Tidak ada –'] + $mapel) ?></div>
            <div class="col-md-6"><?= $form->teks('username', 'Username', $guru === null ? 'Kosongkan untuk dibuat otomatis dari nama.' : 'Dipakai guru untuk masuk.', ['maxlength' => 50, 'autocapitalize' => 'none', 'autocomplete' => 'off']) ?></div>
            <div class="col-md-6"><?= $form->pilih('status', 'Status', ['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif (tidak bisa masuk)']) ?></div>
        </div>
        <button class="btn btn-primary" type="submit">Simpan</button>
    </form>
    <?php if ($guru !== null) {
        $aksi = "/admin/guru/{$guru['id']}/hapus";
        $konfirmasi = "Hapus {$guru['nama']} beserta akunnya? Tindakan ini tidak bisa dibatalkan.";
        require __DIR__ . '/../../bagian/hapus.php';
    } ?>
</div>

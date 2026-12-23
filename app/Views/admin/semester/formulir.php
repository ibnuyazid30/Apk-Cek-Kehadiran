<?php
/** @var array<string, mixed>|null $semester */
/** @var App\Core\Formulir $form */
/** @var App\Core\Csrf $csrf */

use App\Models\Semester;

$kembali = '/admin/semester';
require __DIR__ . '/../../bagian/kepala-halaman.php';
$terkunci = ($semester['status'] ?? '') === 'aktif' ? ['disabled' => true] : [];
?>
<div class="halaman-form">
    <form class="kartu" method="post" action="/admin/semester/<?= $semester === null ? 'tambah' : $semester['id'] ?>" novalidate>
        <?= $csrf->input() ?>
        <?php if ($terkunci !== []): ?><p class="text-redup">Semester ini sedang aktif, jadi hanya tanggalnya yang bisa diubah.</p><?php endif ?>
        <div class="row">
            <div class="col-md-6"><?= $form->teks('tahun_ajaran', 'Tahun ajaran', 'Contoh: 2026/2027', ['maxlength' => 9, 'required' => true, 'autocomplete' => 'off'] + $terkunci) ?></div>
            <div class="col-md-6"><?= $form->pilih('semester', 'Semester', ['ganjil' => 'Ganjil', 'genap' => 'Genap'], '', $terkunci) ?></div>
            <div class="col-md-6"><?= $form->teks('tgl_mulai', 'Tanggal mulai', '', ['type' => 'date', 'required' => true]) ?></div>
            <div class="col-md-6"><?= $form->teks('tgl_selesai', 'Tanggal selesai', '', ['type' => 'date', 'required' => true]) ?></div>
        </div>
        <button class="btn btn-primary" type="submit">Simpan</button>
    </form>
    <?php if (($semester['status'] ?? '') === 'draft') {
        $aksi = "/admin/semester/{$semester['id']}/hapus";
        $konfirmasi = 'Hapus semester draft ' . Semester::label($semester) . ' beserta semua kelas, anggota kelas, dan jadwalnya? Data siswa dan guru tidak ikut terhapus.';
        require __DIR__ . '/../../bagian/hapus.php';
    } ?>
</div>

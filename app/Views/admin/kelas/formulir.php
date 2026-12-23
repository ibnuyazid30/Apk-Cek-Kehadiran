<?php
/** @var array<string, mixed>|null $kelas */
/** @var array<string, mixed> $semester */
/** @var App\Core\Formulir $form */
/** @var App\Core\Csrf $csrf */
/** @var array<int, string> $guru */

use App\Models\Semester;
use App\Services\KelasService;

$kembali = '/admin/kelas?semester=' . $semester['id'];
require __DIR__ . '/../../bagian/kepala-halaman.php';
?>
<div class="halaman-form">
    <p class="text-redup">Semester <?= e(Semester::label($semester)) ?> (<?= e(ucfirst($semester['status'])) ?>)</p>
    <form class="kartu" method="post" action="/admin/kelas/<?= $kelas === null ? 'tambah' : $kelas['id'] ?>" novalidate>
        <?= $csrf->input() ?>
        <input type="hidden" name="semester" value="<?= $semester['id'] ?>">
        <?= $form->teks('nama', 'Nama kelas', 'Maksimal 30 karakter, misalnya X-1 atau VII A.', ['maxlength' => 30, 'required' => true, 'autocomplete' => 'off']) ?>
        <?= $form->pilih('tingkat', 'Tingkat', ['' => '– Pilih –'] + array_combine(KelasService::TINGKAT, KelasService::TINGKAT)) ?>
        <?= $form->pilih('wali_kelas_id', 'Wali kelas', ['' => '– Belum ada –'] + $guru, 'Satu guru hanya bisa menjadi wali satu kelas dalam satu semester.') ?>
        <button class="btn btn-primary" type="submit">Simpan</button>
    </form>
    <?php if ($kelas !== null) {
        $aksi = "/admin/kelas/{$kelas['id']}/hapus";
        $konfirmasi = "Hapus kelas {$kelas['nama']} beserta jadwal pelajarannya?";
        require __DIR__ . '/../../bagian/hapus.php';
    } ?>
</div>

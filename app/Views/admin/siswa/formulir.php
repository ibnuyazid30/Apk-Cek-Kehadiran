<?php
/** @var array<string, mixed>|null $siswa */
/** @var array<string, mixed>|null $semester */
/** @var App\Core\Formulir $form */
/** @var App\Core\Csrf $csrf */
/** @var array<int, string> $kelas */

use App\Core\Waktu;
use App\Models\Semester;
use App\Services\SiswaService;

$kembali = '/admin/siswa?semester=' . ($semester['id'] ?? '');
require __DIR__ . '/../../bagian/kepala-halaman.php';
$rentang = $semester === null ? [] : ['type' => 'date', 'min' => $semester['tgl_mulai'], 'max' => $semester['tgl_selesai']];
?>
<div class="halaman-form">
    <form class="kartu" method="post" action="/admin/siswa/<?= $siswa === null ? 'tambah' : $siswa['id'] ?>" novalidate>
        <?= $csrf->input() ?>
        <input type="hidden" name="semester" value="<?= $semester['id'] ?? '' ?>">
        <?= $form->teks('nama', 'Nama', '', ['maxlength' => 100, 'required' => true, 'autocomplete' => 'off']) ?>
        <div class="row">
            <div class="col-md-6"><?= $form->pilih('jenis_kelamin', 'Jenis kelamin', ['' => '– Pilih –', 'L' => 'Laki-laki', 'P' => 'Perempuan']) ?></div>
            <div class="col-md-6"><?= $form->pilih('status', 'Status', SiswaService::STATUS, '', ['data-status-siswa' => true]) ?></div>
            <div class="col-md-6"><?= $form->teks('nisn', 'NISN', '10 digit.', ['maxlength' => 10, 'inputmode' => 'numeric', 'required' => true, 'autocomplete' => 'off']) ?></div>
            <div class="col-md-6"><?= $form->teks('nis', 'NIS', 'Boleh dikosongkan.', ['maxlength' => 20, 'inputmode' => 'numeric', 'autocomplete' => 'off']) ?></div>
        </div>
        <?php if ($semester === null): ?>
        <p class="text-redup">Kelas bisa dipilih setelah ada semester aktif atau draft.</p>
        <?php else: ?>
        <hr>
        <p class="text-redup">Semester <?= e(Semester::label($semester)) ?> (<?= e(ucfirst($semester['status'])) ?>)</p>
        <?= $form->pilih('kelas_id', 'Kelas', ['' => '– Tanpa kelas –'] + $kelas) ?>
        <?php if ($semester['status'] === 'aktif'): ?>
        <?= $form->teks('tgl_masuk', 'Masuk kelas sejak', 'Isi bila siswa datang di tengah semester; hari sebelumnya tidak dihitung hadir. Bila kosong: sejak awal semester ('
            . Waktu::tanggal($semester['tgl_mulai']) . '), atau hari ini bila kelasnya sudah punya data kehadiran.', $rentang) ?>
        <div data-hanya-nonaktif><?= $form->teks('tgl_keluar', 'Hari terakhir di kelas', 'Untuk siswa Pindah, Lulus, atau Keluar. Bila kosong: hari ini.', $rentang) ?></div>
        <?php endif ?>
        <?php endif ?>
        <button class="btn btn-primary" type="submit">Simpan</button>
    </form>
    <?php if ($siswa !== null) {
        $aksi = "/admin/siswa/{$siswa['id']}/hapus";
        $konfirmasi = "Hapus {$siswa['nama']}? Bila ia pernah ada di semester arsip, data kehadiran lamanya tetap tersimpan di arsip.";
        require __DIR__ . '/../../bagian/hapus.php';
    } ?>
</div>

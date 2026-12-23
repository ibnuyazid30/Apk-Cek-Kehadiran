<?php
/** @var App\Core\Formulir $form */
/** @var App\Core\Halaman $halaman */
/** @var App\Core\Csrf $csrf */
/** @var array<int, string> $pilihanSemester */

use App\Core\Waktu;
use App\Services\ImportService;

require __DIR__ . '/../../bagian/kepala-halaman.php';
$galatBerkas = $form->semuaGalat()['berkas'] ?? null;
?>
<div class="halaman-form">
    <form class="kartu" method="post" action="/admin/import" enctype="multipart/form-data" novalidate>
        <?= $csrf->input() ?>
        <?= $form->pilih('jenis', 'Jenis data', ['' => '– Pilih –'] + array_map(static fn (array $j): string => $j['label'], ImportService::JENIS), '', ['data-jenis-import' => true]) ?>
        <div data-per-semester="<?= e(implode(' ', ImportService::PER_SEMESTER)) ?>">
            <?= $form->pilih('semester', 'Semester tujuan', $pilihanSemester === [] ? ['' => 'Belum ada semester'] : $pilihanSemester, 'Hanya dipakai untuk siswa dan kelas.') ?>
        </div>
        <div class="mb-3">
            <label class="form-label" for="berkas">Berkas CSV</label>
            <input class="form-control<?= $galatBerkas === null ? '' : ' is-invalid' ?>" type="file" id="berkas" name="berkas" accept=".csv,text/csv" aria-describedby="berkas-bantuan">
            <?php if ($galatBerkas !== null): ?><div class="invalid-feedback"><?= e($galatBerkas) ?></div><?php endif ?>
            <div class="form-text" id="berkas-bantuan">CSV UTF-8, maksimal 2 MB dan 2.000 baris. Pemisah koma atau titik koma.</div>
        </div>
        <button class="btn btn-primary" type="submit">Unggah dan lihat pratinjau</button>
    </form>
    <div class="kartu">
        <h2 class="kartu-subjudul">Template</h2>
        <p class="text-redup">Isi salah satu template ini, lalu hapus baris contohnya. Urutan yang disarankan: mata pelajaran, guru, kelas, siswa.</p>
        <div class="d-flex flex-wrap gap-2">
            <?php foreach (['mapel', 'guru', 'kelas', 'siswa'] as $j): ?>
            <a class="btn btn-outline-secondary" href="/admin/import/template/<?= $j ?>" download><i class="bi bi-download" aria-hidden="true"></i> <?= e(ImportService::JENIS[$j]['label']) ?></a>
            <?php endforeach ?>
        </div>
    </div>
</div>
<h2 class="h6 mt-4 mb-2">Riwayat import</h2>
<div class="kartu kartu-tabel">
    <table class="table tabel-tumpuk">
        <thead><tr><th>Berkas</th><th>Waktu</th><th>Jenis</th><th>Baru</th><th>Diperbarui</th><th>Gagal</th><th>Oleh</th></tr></thead>
        <tbody>
        <?php foreach ($halaman->data as $i): ?>
        <tr>
            <td class="utama text-break"><?= e($i['nama_file']) ?></td>
            <td data-label="Waktu"><?= e(Waktu::tanggal($i['created_at'])) ?>, <?= e(substr($i['created_at'], 11, 5)) ?></td>
            <td data-label="Jenis"><?= e(ImportService::JENIS[$i['jenis']]['label']) ?></td>
            <td data-label="Baru"><?= $i['berhasil'] ?></td>
            <td data-label="Diperbarui"><?= $i['diperbarui'] ?></td>
            <td data-label="Gagal"><?= $i['gagal'] ?></td>
            <td data-label="Oleh"><?= e($i['username'] ?? '–') ?></td>
        </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php if ($halaman->data === []): ?><p class="kosong-daftar">Belum pernah ada import.</p><?php endif ?>
</div>
<?php require __DIR__ . '/../../bagian/halaman.php' ?>

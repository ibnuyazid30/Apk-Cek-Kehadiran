<?php
/** @var App\Core\Formulir $form */
/** @var App\Core\Csrf $csrf */
/** @var list<int> $pilihanTahun */
/** @var int $tahun */
/** @var list<array<string, mixed>> $libur */

use App\Core\Waktu;

require __DIR__ . '/../../bagian/kepala-halaman.php';
$galat = $form->semuaGalat();
?>
<div class="dua-kolom">
    <form class="kartu" method="post" action="/admin/hari-libur" novalidate>
        <?= $csrf->input() ?>
        <h2 class="kartu-subjudul">Tambah hari libur</h2>
        <?= $form->teks('tanggal', 'Tanggal', '', ['type' => 'date', 'required' => true]) ?>
        <?= $form->teks('keterangan', 'Keterangan', '', ['maxlength' => 255, 'required' => true, 'autocomplete' => 'off']) ?>
        <?php if (isset($galat['yakin'])): ?>
        <div class="alert alert-warning">
            <p><?= e($galat['yakin']) ?></p>
            <div class="form-check mb-0"><input class="form-check-input" type="checkbox" id="yakin" name="yakin" value="1"><label class="form-check-label" for="yakin">Tetap jadikan hari libur</label></div>
        </div>
        <?php endif ?>
        <button class="btn btn-primary" type="submit">Tambah</button>
    </form>
    <div class="kartu">
        <h2 class="kartu-subjudul">Ambil banyak sekaligus</h2>
        <form class="mb-4" method="post" action="/admin/hari-libur/nasional">
            <?= $csrf->input() ?>
            <p class="text-redup">Dari kalender Google “Hari libur di Indonesia”. Anda memilih tanggalnya sebelum disimpan.</p>
            <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-cloud-download" aria-hidden="true"></i> Ambil libur nasional</button>
        </form>
        <form method="post" action="/admin/hari-libur/csv" enctype="multipart/form-data" novalidate>
            <?= $csrf->input() ?>
            <label class="form-label" for="berkas">Dari berkas CSV</label>
            <input class="form-control<?= isset($galat['berkas']) ? ' is-invalid' : '' ?>" type="file" id="berkas" name="berkas" accept=".csv,text/csv" aria-describedby="berkas-bantuan">
            <?php if (isset($galat['berkas'])): ?><div class="invalid-feedback"><?= e($galat['berkas']) ?></div><?php endif ?>
            <div class="form-text mb-3" id="berkas-bantuan">Kolom <code>tanggal;keterangan</code>. <a href="/admin/hari-libur/template" download>Unduh template</a></div>
            <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-upload" aria-hidden="true"></i> Unggah CSV</button>
        </form>
    </div>
</div>
<form class="saring mt-4" method="get" action="/admin/hari-libur">
    <select class="form-select" name="tahun" aria-label="Tahun" data-kirim-otomatis>
        <?php foreach ($pilihanTahun as $t): ?><option<?= $t === $tahun ? ' selected' : '' ?>><?= $t ?></option><?php endforeach ?>
    </select>
    <noscript><button class="btn btn-outline-secondary" type="submit">Tampilkan</button></noscript>
</form>
<div class="kartu kartu-tabel">
    <table class="table tabel-tumpuk">
        <thead><tr><th>Tanggal</th><th>Keterangan</th><th><span class="visually-hidden">Aksi</span></th></tr></thead>
        <tbody>
        <?php foreach ($libur as $l): ?>
        <tr>
            <td class="utama"><?= e(Waktu::hariTanggal($l['tanggal'])) ?></td>
            <td data-label="Keterangan"><?= e($l['keterangan']) ?>
                <?php if ($l['kehadiran'] > 0): ?><span class="lencana kuning">Ada kehadiran di <?= $l['kehadiran'] ?> kelas</span><?php endif ?></td>
            <td class="aksi"><?php if (!$l['arsip']): ?><form method="post" action="/admin/hari-libur/<?= $l['id'] ?>/hapus" data-konfirmasi="Hapus <?= e(Waktu::tanggal($l['tanggal'])) ?> (<?= e($l['keterangan']) ?>) dari hari libur? Tanggal ini akan dihitung lagi sebagai hari sekolah." data-tombol="Hapus" data-bahaya>
                <?= $csrf->input() ?>
                <input type="hidden" name="kembali" value="/admin/hari-libur?tahun=<?= $tahun ?>">
                <button class="btn btn-outline-secondary btn-sm" type="submit">Hapus<span class="visually-hidden"> <?= e(Waktu::tanggal($l['tanggal'])) ?></span></button>
            </form><?php endif ?></td>
        </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php if ($libur === []): ?><p class="kosong-daftar">Belum ada hari libur di tahun <?= $tahun ?>.</p><?php endif ?>
</div>

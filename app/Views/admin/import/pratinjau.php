<?php
/** @var array<string, mixed> $import */
/** @var array{baru: int, update: int, error: int} $hitung */
/** @var array<string, mixed>|null $semester */
/** @var App\Core\Halaman $halaman */
/** @var App\Core\Request $req */
/** @var App\Core\Csrf $csrf */
/** @var string $token */

use App\Models\Semester;
use App\Services\ImportService;

$kembali = '/admin/import';
require __DIR__ . '/../../bagian/kepala-halaman.php';
$kolom = ImportService::JENIS[$import['jenis']]['kolom'];
$gaya = ['baru' => ['Baru', 'hijau'], 'update' => ['Update', ''], 'error' => ['Error', 'merah']];
$sah = $hitung['baru'] + $hitung['update'];
$saring = $req->teks('status');
?>
<p class="text-redup text-break"><?= e($import['nama_file']) ?><?= $semester === null ? '' : ' · Semester ' . e(Semester::label($semester)) ?></p>
<div class="kartu mb-3">
    <p class="mb-3">
        <?php if ($import['selesai']): ?>
        <strong><?= $hitung['baru'] ?></strong> baris ditambahkan, <strong><?= $hitung['update'] ?></strong> diperbarui, <strong><?= $hitung['error'] ?></strong> gagal.
        <?php else: ?>
        <strong><?= $hitung['baru'] ?></strong> baris baru, <strong><?= $hitung['update'] ?></strong> memperbarui data lama, <strong><?= $hitung['error'] ?></strong> error.
        <?php if ($sah > 0 && $hitung['error'] > 0): ?>Baris yang error akan dilewati.<?php endif ?>
        <?php if ($sah === 0): ?>Tidak ada baris yang bisa disimpan. Perbaiki berkasnya, lalu unggah lagi.<?php endif ?>
        <?php endif ?>
    </p>
    <div class="d-flex flex-wrap gap-2">
        <?php if (!$import['selesai'] && $sah > 0): ?>
        <form method="post" action="/admin/import/<?= e($token) ?>/proses" data-konfirmasi="Simpan <?= $sah ?> baris ke database?" data-tombol="Proses">
            <?= $csrf->input() ?>
            <button class="btn btn-primary" type="submit">Proses <?= $sah ?> baris</button>
        </form>
        <?php endif ?>
        <?php if ($hitung['error'] > 0): ?><a class="btn btn-outline-secondary" href="/admin/import/<?= e($token) ?>/gagal" download><i class="bi bi-download" aria-hidden="true"></i> Unduh baris gagal</a><?php endif ?>
        <?php if ($import['selesai'] || $sah === 0): ?><a class="btn btn-outline-secondary" href="/admin/import">Import berkas lain</a><?php endif ?>
    </div>
</div>
<nav class="tab-pil" aria-label="Saring baris">
    <?php foreach (['' => ['Semua', count($import['hasil'])], 'baru' => ['Baru', $hitung['baru']], 'update' => ['Update', $hitung['update']], 'error' => ['Error', $hitung['error']]] as $s => [$label, $n]): ?>
    <a href="?status=<?= $s ?>"<?= $saring === $s ? ' aria-current="true"' : '' ?>><?= $label ?> (<?= $n ?>)</a>
    <?php endforeach ?>
</nav>
<div class="kartu kartu-tabel">
    <table class="table tabel-tumpuk">
        <thead><tr><th>Baris</th><th>Status</th><?php foreach ($kolom as $k): ?><th><?= e($k) ?></th><?php endforeach ?></tr></thead>
        <tbody>
        <?php foreach ($halaman->data as $h): ?>
        <tr>
            <td class="utama"><span class="d-md-none">Baris </span><?= $h['no'] ?></td>
            <td data-label="Status"><span class="lencana <?= $gaya[$h['status']][1] ?>"><?= $gaya[$h['status']][0] ?></span>
                <?php if ($h['alasan'] !== ''): ?><div class="alasan"><?= e($h['alasan']) ?></div><?php endif ?></td>
            <?php foreach ($kolom as $k): ?><td data-label="<?= e($k) ?>" class="text-break"><?= $h['data'][$k] === '' ? '<span class="text-redup">–</span>' : e($h['data'][$k]) ?></td><?php endforeach ?>
        </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php if ($halaman->data === []): ?><p class="kosong-daftar">Tidak ada baris dengan status ini.</p><?php endif ?>
</div>
<?php require __DIR__ . '/../../bagian/halaman.php' ?>

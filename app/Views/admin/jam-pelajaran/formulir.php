<?php
/** @var array<string, mixed>|null $semester */
/** @var array<int, string> $pilihanSemester */
/** @var int $hariSekolah */
/** @var array<int, list<array{mulai: string, selesai: string}>> $jam */
/** @var array<string, string> $galat */
/** @var App\Core\Csrf $csrf */

use App\Core\Waktu;
use App\Services\JamPelajaranService;

require __DIR__ . '/../../bagian/kepala-halaman.php';
$bisaUbah = $semester !== null && $semester['status'] !== 'arsip';
$baris = static function (int $hari, int|string $i, array $j, bool $salah) use ($bisaUbah): string {
    $input = static fn (string $k, string $label): string => '<input class="form-control' . ($salah ? ' is-invalid' : '') . '" type="time" name="jam[' . $hari . '][' . $i . '][' . $k . ']" value="' . e($j[$k])
        . '" aria-label="' . $label . '" data-' . $k . ($bisaUbah ? '' : ' disabled') . '>';

    return '<li class="jam-baris"><span class="jam-ke">' . (is_int($i) ? $i + 1 : '') . '</span>' . $input('mulai', 'Jam mulai') . '<span aria-hidden="true">–</span>' . $input('selesai', 'Jam selesai') . '</li>';
};
?>
<?php if ($semester === null): ?>
<div class="kartu"><p class="mb-3">Jam pelajaran dibuat per semester, dan saat ini belum ada semester.</p><a class="btn btn-primary" href="/admin/semester/tambah">Tambah semester</a></div>
<?php else: ?>
<form class="saring" method="get" action="/admin/jam-pelajaran">
    <select class="form-select" name="semester" aria-label="Semester" data-kirim-otomatis>
        <?php foreach ($pilihanSemester as $id => $label): ?><option value="<?= $id ?>"<?= $id === $semester['id'] ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?>
    </select>
    <noscript><button class="btn btn-outline-secondary" type="submit">Tampilkan</button></noscript>
</form>
<?php if (!$bisaUbah): ?><div class="alert alert-secondary">Hanya baca: semester ini sudah menjadi arsip.</div><?php endif ?>
<?php if ($galat !== []): ?><ul class="alert alert-danger daftar-galat"><?php foreach ($galat as $g): ?><li><?= e($g) ?></li><?php endforeach ?></ul><?php endif ?>
<form method="post" action="/admin/jam-pelajaran/<?= $semester['id'] ?>" novalidate data-jam-pelajaran data-maks="<?= JamPelajaranService::MAKS_JAM ?>" data-jaga-perubahan>
    <?= $csrf->input() ?>
    <div class="saring">
        <label class="form-label mb-0" for="hari_sekolah">Hari sekolah</label>
        <select class="form-select" id="hari_sekolah" name="hari_sekolah"<?= $bisaUbah ? '' : ' disabled' ?>>
            <option value="5"<?= $hariSekolah === 5 ? ' selected' : '' ?>>5 hari (Senin–Jumat)</option>
            <option value="6"<?= $hariSekolah === 6 ? ' selected' : '' ?>>6 hari (Senin–Sabtu)</option>
        </select>
    </div>
    <div class="jam-grid">
        <?php foreach ($jam as $hari => $daftar): ?>
        <section class="kartu" data-hari="<?= $hari ?>"<?= $hari > $hariSekolah ? ' hidden' : '' ?>>
            <h2 class="kartu-subjudul"><?= Waktu::HARI[$hari] ?></h2>
            <ol class="jam-daftar"><?php foreach ($daftar as $i => $j) { echo $baris($hari, $i, $j, isset($galat["jam_{$hari}_$i"])); } ?></ol>
            <p class="text-redup small" data-kosong<?= $daftar === [] ? '' : ' hidden' ?>>Belum ada jam pelajaran.</p>
            <?php if ($bisaUbah): ?>
            <div class="d-flex flex-wrap gap-2">
                <button class="btn btn-outline-secondary btn-sm" type="button" data-tambah-jam>Tambah jam</button>
                <button class="btn btn-outline-secondary btn-sm" type="button" data-hapus-jam>Hapus jam terakhir</button>
                <select class="form-select form-select-sm salin" aria-label="Salin jam <?= Waktu::HARI[$hari] ?> ke hari lain" data-salin>
                    <option value="">Salin ke…</option>
                    <option value="semua">Semua hari lain</option>
                    <?php foreach ($jam as $h => $_): if ($h !== $hari): ?><option value="<?= $h ?>"<?= $h === 6 && $hariSekolah === 5 ? ' hidden' : '' ?>><?= Waktu::HARI[$h] ?></option><?php endif; endforeach ?>
                </select>
            </div>
            <template><?= $baris($hari, '__', ['mulai' => '', 'selesai' => ''], false) ?></template>
            <?php endif ?>
        </section>
        <?php endforeach ?>
    </div>
    <?php if ($bisaUbah): ?>
    <div class="bilah-simpan">
        <button class="btn btn-primary" type="submit">Simpan</button>
        <span class="small text-redup" role="status" data-belum-simpan></span>
    </div>
    <?php endif ?>
</form>
<?php endif ?>

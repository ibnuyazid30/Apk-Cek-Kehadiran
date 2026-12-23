<?php
/** @var array<string, mixed> $semester */
/** @var array<string, mixed>|null $asal */
/** @var array<string, mixed>|null $aktif */
/** @var array<string, array{label: string, jumlah: int, terisi: bool, bisa: bool, centang: bool}> $salin */
/** @var array{jumlah: int, belum: int}|null $kenaikan */
/** @var array{larangan: list<string>, peringatan: list<string>} $kesiapan */
/** @var App\Core\Csrf $csrf */

use App\Core\Waktu;
use App\Models\Semester;

$kembali = '/admin/semester';
require __DIR__ . '/../../bagian/kepala-halaman.php';
$dasar = "/admin/semester/{$semester['id']}";
$gantiTahun = $asal !== null && $asal['tahun_ajaran'] !== $semester['tahun_ajaran'];
$adaPilihan = array_filter($salin, static fn (array $b): bool => $b['bisa']) !== [];
?>
<div class="halaman-form">
    <section class="kartu">
        <h2 class="kartu-subjudul">Salin data</h2>
        <?php if ($asal === null): ?>
        <p class="mb-0">Ini semester pertama, jadi belum ada yang bisa disalin. Isi lewat menu <a href="/admin/kelas?semester=<?= $semester['id'] ?>">Kelas</a>, <a href="/admin/siswa?semester=<?= $semester['id'] ?>">Siswa</a>, <a href="/admin/jam-pelajaran?semester=<?= $semester['id'] ?>">Jam Pelajaran</a>, dan Jadwal Pelajaran.</p>
        <?php else: ?>
        <form method="post" action="<?= $dasar ?>/salin">
            <?= $csrf->input() ?>
            <p>Dari <?= e(Semester::label($asal)) ?>. Hanya siswa aktif, guru aktif, dan mapel yang masih diampu gurunya yang ikut tersalin.</p>
            <?php foreach ($salin as $b => $d): ?>
            <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" name="bagian[]" value="<?= $b ?>" id="salin_<?= $b ?>"<?= $d['centang'] ? ' checked' : '' ?><?= $d['bisa'] ? '' : ' disabled' ?>>
                <label class="form-check-label" for="salin_<?= $b ?>"><?= e($d['label']) ?>
                    <span class="text-redup">– <?= match (true) {
                        $d['terisi'] => 'sudah terisi',
                        $gantiTahun && in_array($b, ['anggota', 'sekretaris'], true) => $b === 'anggota' ? 'lewat Kenaikan Kelas' : 'ditunjuk lagi oleh wali kelas baru',
                        $d['jumlah'] === 0 => 'tidak ada data',
                        default => $d['jumlah'] . ' data',
                    } ?></span></label>
            </div>
            <?php endforeach ?>
            <?php if ($adaPilihan): ?><button class="btn btn-outline-secondary mt-2" type="submit">Salin yang dicentang</button><?php endif ?>
        </form>
        <?php endif ?>
    </section>

    <?php if ($gantiTahun): ?>
    <section class="kartu">
        <h2 class="kartu-subjudul">Kenaikan kelas</h2>
        <?php if ($kenaikan === null): ?>
        <p class="mb-0">Kenaikan kelas bisa diatur setelah <?= e(Semester::label($asal)) ?> menjadi semester aktif.</p>
        <?php else: ?>
        <p><?= match (true) {
            $kenaikan['jumlah'] === 0 => 'Tidak ada siswa aktif di ' . e(Semester::label($asal)) . '.',
            $kenaikan['belum'] > 0 => "<strong>{$kenaikan['belum']}</strong> dari {$kenaikan['jumlah']} siswa belum punya tujuan.",
            $semester['kenaikan_diproses_at'] === null => "Semua {$kenaikan['jumlah']} siswa sudah punya tujuan, tetapi belum diproses.",
            default => "Sudah diproses untuk {$kenaikan['jumlah']} siswa pada " . e(Waktu::tanggal(substr($semester['kenaikan_diproses_at'], 0, 10))) . '.',
        } ?></p>
        <?php if ($kenaikan['jumlah'] > 0): ?><a class="btn btn-outline-secondary" href="<?= $dasar ?>/kenaikan">Atur kenaikan</a><?php endif ?>
        <?php endif ?>
    </section>
    <?php endif ?>

    <section class="kartu">
        <h2 class="kartu-subjudul">Aktifkan semester</h2>
        <?php if ($kesiapan['larangan'] !== []): ?>
        <p class="mb-2">Belum bisa diaktifkan:</p>
        <ul class="alert alert-danger daftar-galat"><?php foreach ($kesiapan['larangan'] as $p): ?><li><?= e($p) ?></li><?php endforeach ?></ul>
        <?php endif ?>
        <?php if ($kesiapan['peringatan'] !== []): ?>
        <p class="mb-2">Perlu diperiksa:</p>
        <ul class="alert alert-warning daftar-galat"><?php foreach ($kesiapan['peringatan'] as $p): ?><li><?= e($p) ?></li><?php endforeach ?></ul>
        <?php endif ?>
        <?php if ($kesiapan['larangan'] === []): ?>
        <?php $konfirmasi = 'Aktifkan ' . Semester::label($semester) . '? ' . ($aktif === null ? '' : Semester::label($aktif) . ' akan menjadi arsip, dan data kehadirannya tidak bisa diubah lagi. ') . 'Tindakan ini tidak bisa dibatalkan.'; ?>
        <form method="post" action="<?= $dasar ?>/aktifkan" data-konfirmasi="<?= e($konfirmasi) ?>" data-tombol="Aktifkan">
            <?= $csrf->input() ?>
            <button class="btn btn-primary" type="submit">Aktifkan semester</button>
        </form>
        <?php endif ?>
    </section>
</div>

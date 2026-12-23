<?php
/** @var array<string, mixed> $baru */
/** @var array<string, mixed> $asal */
/** @var int $jumlah */
/** @var int $belum */
/** @var array<int|string, array<string, list<string>>> $kelompok tujuan => kelas asal => nama siswa */
/** @var array<int|string, string> $label */
/** @var App\Core\Csrf $csrf */

use App\Models\Semester;

$dasar = "/admin/semester/{$baru['id']}/kenaikan";
$kembali = $dasar;
require __DIR__ . '/../../bagian/kepala-halaman.php';
?>
<p class="text-redup"><?= $jumlah ?> siswa dari <?= e(Semester::label($asal)) ?> ke <?= e(Semester::label($baru)) ?>.</p>
<div class="kartu kartu-tabel">
    <table class="table tabel-tumpuk">
        <thead><tr><th>Tujuan</th><th>Jumlah</th><th>Asal dan nama siswa</th></tr></thead>
        <tbody>
        <?php foreach ($kelompok as $tujuan => $perAsal): ?>
        <tr>
            <td class="utama"><?= $tujuan === 'belum' ? '<span class="lencana kuning">' . e($label[$tujuan]) . '</span>' : e($label[$tujuan]) ?></td>
            <td data-label="Jumlah"><?= array_sum(array_map(count(...), $perAsal)) ?> siswa</td>
            <td>
                <?php foreach ($perAsal as $kelas => $nama): ?>
                <details><summary><?= e((string) $kelas) ?> (<?= count($nama) ?>)</summary><p class="small text-redup mb-1"><?= e(implode(', ', $nama)) ?></p></details>
                <?php endforeach ?>
            </td>
        </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php if ($kelompok === []): ?><p class="kosong-daftar">Tidak ada siswa aktif yang perlu dinaikkan.</p><?php endif ?>
</div>
<?php if ($belum > 0): ?>
<div class="alert alert-warning mt-3">Masih ada <?= $belum ?> siswa yang belum punya tujuan, jadi kenaikan belum bisa diproses. <a href="<?= $dasar ?>">Lengkapi pilihannya</a>.</div>
<?php elseif ($jumlah > 0): ?>
<?php $ulang = $baru['kenaikan_diproses_at'] !== null; ?>
<form class="mt-3" method="post" action="<?= $dasar ?>/proses" data-konfirmasi="<?= $ulang ? "Proses ulang kenaikan $jumlah siswa? Perubahan kelas yang dibuat langsung di semester baru untuk siswa ini akan ditimpa." : "Proses kenaikan $jumlah siswa sesuai ringkasan ini?" ?>" data-tombol="Proses">
    <?= $csrf->input() ?>
    <p class="text-redup">Status Lulus, Pindah, dan Keluar baru berlaku saat semester diaktifkan.</p>
    <button class="btn btn-primary" type="submit"><?= $ulang ? 'Proses ulang kenaikan' : 'Proses kenaikan' ?></button>
</form>
<?php endif ?>

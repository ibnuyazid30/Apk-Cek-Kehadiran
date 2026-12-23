<?php
/** @var array<string, mixed> $baru */
/** @var array{id: int, nama: string, tingkat: string} $kelas */
/** @var list<array<string, mixed>> $siswa */
/** @var list<array<string, mixed>> $kelasBaru */
/** @var array{string|null, int|null} $ikut */
/** @var array<string, string> $galat */
/** @var App\Core\Csrf $csrf */

use App\Services\KenaikanService;

$dasar = "/admin/semester/{$baru['id']}/kenaikan";
$kembali = $dasar;
require __DIR__ . '/../../bagian/kepala-halaman.php';
$nama = array_column($kelasBaru, 'nama', 'id');
$labelIkut = 'Ikuti pilihan kelas (' . match ($ikut[0]) {
    null => 'belum dipilih',
    'kelas' => $nama[$ikut[1]],
    default => KenaikanService::STATUS[$ikut[0]],
} . ')';
$tinggal = array_column(array_filter($kelasBaru, static fn (array $k): bool => $k['tingkat'] === $kelas['tingkat']), 'nama', 'id');
$opsi = static fn (string $nilai, string $teks, string $kini): string => '<option value="' . e($nilai) . '"' . ($nilai === $kini ? ' selected' : '') . '>' . e($teks) . '</option>';
?>
<p class="text-redup">Pilihan di sini mengalahkan pilihan kelas. Siswa Tinggal Kelas harus dipilihkan kelas barunya di tingkat <?= e($kelas['tingkat']) ?>.</p>
<?php if ($galat !== []): ?><ul class="alert alert-danger daftar-galat"><?php foreach ($galat as $g): ?><li><?= e($g) ?></li><?php endforeach ?></ul><?php endif ?>
<?php if ($siswa === []): ?>
<div class="kartu"><p class="mb-0">Tidak ada siswa aktif di kelas ini.</p></div>
<?php else: ?>
<form method="post" action="<?= $dasar ?>/<?= $kelas['id'] ?>" novalidate data-jaga-perubahan>
    <?= $csrf->input() ?>
    <div class="kartu kartu-tabel">
        <table class="table tabel-tumpuk">
            <thead><tr><th>No.</th><th>Nama</th><th>Tujuan</th></tr></thead>
            <tbody>
            <?php foreach ($siswa as $s): $n = $s['nilai']; ?>
            <tr>
                <td data-label="No. absen"><?= $s['no_absen'] ?? '–' ?></td>
                <td class="utama"><?= e($s['nama']) ?></td>
                <td>
                    <select class="form-select<?= isset($galat["siswa_{$s['siswa_id']}"]) ? ' is-invalid' : '' ?>" name="siswa[<?= $s['siswa_id'] ?>]" aria-label="Tujuan <?= e($s['nama']) ?>">
                        <?= $opsi('', $labelIkut, $n) . $opsi('belum', 'Belum diputuskan', $n) ?>
                        <optgroup label="Kelas tertentu"><?php foreach ($nama as $id => $teks) { echo $opsi("kelas:$id", $teks, $n); } ?></optgroup>
                        <optgroup label="Tinggal Kelas"><?= $opsi('tinggal', 'Tinggal Kelas, kelas belum dipilih', $n) ?><?php foreach ($tinggal as $id => $teks) { echo $opsi("tinggal:$id", "Tinggal Kelas di $teks", $n); } ?></optgroup>
                        <optgroup label="Tidak lanjut"><?php foreach (KenaikanService::STATUS as $k => $teks) { echo $opsi($k, $teks, $n); } ?></optgroup>
                    </select>
                </td>
            </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
    <div class="bilah-simpan">
        <button class="btn btn-primary" type="submit">Simpan</button>
        <span class="small text-redup" role="status" data-belum-simpan></span>
    </div>
</form>
<?php endif ?>

<?php
/** @var array<string, mixed> $baru */
/** @var array<string, mixed> $asal */
/** @var list<array{id: int, nama: string, jumlah: int, belum: int, khusus: int, tujuan: string, galat: string|null}> $baris */
/** @var array<int, string> $kelasBaru */
/** @var App\Core\Formulir $form */
/** @var App\Core\Csrf $csrf */

use App\Models\Semester;
use App\Services\KelasService;

$dasar = "/admin/semester/{$baru['id']}";
$kembali = "$dasar/siapkan";
require __DIR__ . '/../../bagian/kepala-halaman.php';
$belum = array_sum(array_column($baris, 'belum'));
?>
<p class="text-redup">Dari <?= e(Semester::label($asal)) ?> ke <?= e(Semester::label($baru)) ?>.</p>
<?php if ($baris === []): ?>
<div class="kartu"><p class="mb-0">Tidak ada siswa aktif yang perlu dinaikkan.</p></div>
<?php else: ?>
<div class="alert <?= $belum > 0 ? 'alert-warning' : 'alert-success' ?>"><?= $belum > 0 ? "<strong>$belum siswa</strong> belum punya tujuan." : 'Semua siswa sudah punya tujuan. Periksa ringkasannya, lalu proses.' ?></div>
<form method="post" action="<?= $dasar ?>/kenaikan" novalidate data-jaga-perubahan>
    <?= $csrf->input() ?>
    <div class="kartu kartu-tabel">
        <table class="table tabel-tumpuk">
            <thead><tr><th>Kelas asal</th><th>Tujuan</th><th>Siswa</th><th><span class="visually-hidden">Aksi</span></th></tr></thead>
            <tbody>
            <?php foreach ($baris as $b): ?>
            <tr>
                <td class="utama"><?= e($b['nama']) ?></td>
                <td>
                    <select class="form-select<?= $b['galat'] === null ? '' : ' is-invalid' ?>" name="tujuan[<?= $b['id'] ?>]" aria-label="Tujuan kelas <?= e($b['nama']) ?>">
                        <option value="">-- Pilih Kelas Tujuan --</option>
                        <?php foreach ($kelasBaru as $id => $nama): ?><option value="<?= $id ?>"<?= $b['tujuan'] === (string) $id ? ' selected' : '' ?>><?= e($nama) ?></option><?php endforeach ?>
                        <option value="lulus"<?= $b['tujuan'] === 'lulus' ? ' selected' : '' ?>>Lulus</option>
                    </select>
                    <?php if ($b['galat'] !== null): ?><div class="invalid-feedback"><?= e($b['galat']) ?></div><?php endif ?>
                </td>
                <td data-label="Siswa"><?= $b['jumlah'] ?> siswa
                    <?php if ($b['belum'] > 0): ?><span class="lencana kuning"><?= $b['belum'] ?> belum</span><?php endif ?>
                    <?php if ($b['khusus'] > 0): ?><span class="lencana abu"><?= $b['khusus'] ?> diatur sendiri</span><?php endif ?></td>
                <td class="aksi"><a class="btn btn-outline-secondary btn-sm" href="<?= $dasar ?>/kenaikan/<?= $b['id'] ?>">Atur per siswa<span class="visually-hidden"> kelas <?= e($b['nama']) ?></span></a></td>
            </tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
    <section class="kartu mt-3">
        <h2 class="kartu-subjudul">Kelas tujuan belum ada?</h2>
        <div class="row">
            <div class="col-md-6"><?= $form->teks('nama', 'Nama kelas baru', '', ['maxlength' => 30, 'autocomplete' => 'off']) ?></div>
            <div class="col-md-6"><?= $form->pilih('tingkat', 'Tingkat', ['' => 'Pilih tingkat'] + array_combine(KelasService::TINGKAT, KelasService::TINGKAT)) ?></div>
        </div>
        <button class="btn btn-outline-secondary" type="submit">Tambah kelas dan simpan pilihan</button>
    </section>
    <div class="bilah-simpan">
        <button class="btn btn-primary" type="submit">Simpan</button>
        <a class="btn btn-outline-secondary" href="<?= $dasar ?>/kenaikan/ringkasan">Lihat ringkasan</a>
        <span class="small text-redup" role="status" data-belum-simpan></span>
    </div>
</form>
<?php endif ?>

<?php
/** @var App\Core\Formulir $form */
/** @var App\Core\Csrf $csrf */
/** @var array<string, bool> $logo */
/** @var array<string, bool> $sandiTerisi */

use App\Services\PengaturanService;

$angka = static fn (int $min, int $maks): array => ['type' => 'number', 'min' => $min, 'max' => $maks, 'inputmode' => 'numeric', 'required' => true];
$bantuanSandi = static fn (string $k): string => $sandiTerisi[$k]
    ? 'Sudah diatur. Kosongkan bila tidak ingin mengubahnya. Akun yang sudah ada tidak ikut berubah.'
    : 'Belum diatur. Wajib diisi sebelum membuat akun. Minimal 5 karakter.';
$galat = $form->semuaGalat();
?>
<h1 class="h4 mb-3">Pengaturan Sekolah</h1>
<form class="halaman-form" method="post" action="/admin/pengaturan" enctype="multipart/form-data" novalidate>
    <?= $csrf->input() ?>
    <section class="kartu">
        <h2 class="kartu-subjudul">Identitas sekolah</h2>
        <?= $form->area('kop_instansi', 'Kop instansi', 'Maksimal 3 baris, misalnya nama pemerintah daerah dan dinas pendidikan.', ['rows' => 3, 'maxlength' => 300]) ?>
        <?= $form->teks('nama_sekolah', 'Nama sekolah', '', ['maxlength' => 150, 'required' => true]) ?>
        <?= $form->area('alamat_sekolah', 'Alamat', '', ['maxlength' => 300]) ?>
        <div class="row">
            <?php foreach (PengaturanService::LOGO as $k => $label): ?>
            <div class="col-md-6 mb-3">
                <label class="form-label" for="<?= $k ?>"><?= e($label) ?></label>
                <?php if ($logo[$k]): ?>
                <div class="d-flex align-items-center gap-3 mb-2">
                    <img class="logo-pratinjau" src="/admin/pengaturan/logo/<?= $k ?>" alt="<?= e($label) ?> saat ini">
                    <div class="form-check"><input class="form-check-input" type="checkbox" value="1" id="hapus_<?= $k ?>" name="hapus_<?= $k ?>"><label class="form-check-label" for="hapus_<?= $k ?>">Hapus logo ini</label></div>
                </div>
                <?php endif ?>
                <input class="form-control<?= isset($galat[$k]) ? ' is-invalid' : '' ?>" type="file" id="<?= $k ?>" name="<?= $k ?>" accept="image/png,image/jpeg" aria-describedby="<?= $k ?>-bantuan">
                <?php if (isset($galat[$k])): ?><div class="invalid-feedback"><?= e($galat[$k]) ?></div><?php endif ?>
                <div class="form-text" id="<?= $k ?>-bantuan">PNG atau JPG, maksimal 1 MB.</div>
            </div>
            <?php endforeach ?>
        </div>
        <div class="row">
            <div class="col-md-6"><?= $form->teks('kepala_sekolah_nama', 'Nama kepala sekolah', '', ['maxlength' => 100]) ?></div>
            <div class="col-md-6"><?= $form->teks('kepala_sekolah_nip', 'NIP kepala sekolah', '18 digit, boleh dikosongkan.', ['maxlength' => 18, 'inputmode' => 'numeric']) ?></div>
        </div>
        <?= $form->pilih('zona_waktu', 'Zona waktu', PengaturanService::ZONA) ?>
    </section>
    <section class="kartu">
        <h2 class="kartu-subjudul">Password default</h2>
        <div class="row">
            <div class="col-md-6"><?= $form->teks('password_default_guru', 'Password Default Guru', $bantuanSandi('password_default_guru'), ['type' => 'password', 'autocomplete' => 'new-password']) ?></div>
            <div class="col-md-6"><?= $form->teks('password_default_sekretaris', 'Password Default Sekretaris', $bantuanSandi('password_default_sekretaris'), ['type' => 'password', 'autocomplete' => 'new-password']) ?></div>
        </div>
    </section>
    <section class="kartu">
        <h2 class="kartu-subjudul">Aturan kehadiran</h2>
        <?= $form->teks('batas_hari_edit_guru', 'Batas hari edit Guru Mapel', 'Berapa hari ke belakang guru boleh mengisi atau mengubah. 0 berarti hanya hari ini.', $angka(0, 60)) ?>
        <div class="row">
            <div class="col-md-6"><?= $form->teks('ambang_rajin', 'Ambang Rajin (%)', 'Kelas berlabel Rajin bila pengisiannya mencapai angka ini.', $angka(1, 100)) ?></div>
            <div class="col-md-6"><?= $form->teks('ambang_cukup', 'Ambang Cukup (%)', 'Harus lebih kecil dari ambang Rajin.', $angka(0, 99)) ?></div>
            <div class="col-md-6"><?= $form->teks('batas_alpa', 'Perlu perhatian: alpa (hari)', 'Dalam 30 hari terakhir. 0 mematikan.', $angka(0, 30)) ?></div>
            <div class="col-md-6"><?= $form->teks('batas_cabut', 'Perlu perhatian: cabut (jam)', 'Dalam 30 hari terakhir. 0 mematikan.', $angka(0, 100)) ?></div>
        </div>
    </section>
    <button class="btn btn-primary" type="submit">Simpan pengaturan</button>
</form>

<?php
/** @var list<array<string, mixed>> $usulan */
/** @var array<string, mixed> $lama */
/** @var array<string, string> $galat */
/** @var App\Core\Csrf $csrf */
/** @var string $token */

use App\Core\Waktu;

$kembali = '/admin/hari-libur';
require __DIR__ . '/../../bagian/kepala-halaman.php';
$ketLama = is_array($lama['ket'] ?? null) ? $lama['ket'] : [];
$pilihLama = $lama === [] ? null : (is_array($lama['pilih'] ?? null) ? $lama['pilih'] : []);
?>
<?php if ($usulan === []): ?>
<div class="kartu"><p class="mb-0">Tidak ada hari libur yang bisa ditambahkan pada rentang semester Aktif dan Draft.</p></div>
<?php else: ?>
<p class="text-redup">Centang tanggal yang akan disimpan. Keterangannya bisa diubah.</p>
<form method="post" action="/admin/hari-libur/pratinjau/<?= e($token) ?>" novalidate>
    <?= $csrf->input() ?>
    <ul class="kartu daftar-pilih">
        <?php foreach ($usulan as $i => $u): $terlarang = $u['larangan'] !== null; $ket = is_string($ketLama[$i] ?? null) ? $ketLama[$i] : $u['keterangan']; ?>
        <li>
            <input class="form-check-input" type="checkbox" id="pilih-<?= $i ?>" name="pilih[<?= $i ?>]" value="1"<?= $terlarang ? ' disabled' : (($pilihLama === null ? $u['centang'] : isset($pilihLama[$i])) ? ' checked' : '') ?>>
            <label for="pilih-<?= $i ?>"><?= e(Waktu::hariTanggal($u['tanggal'])) ?></label>
            <div>
                <input class="form-control<?= isset($galat["ket_$i"]) ? ' is-invalid' : '' ?>" name="ket[<?= $i ?>]" value="<?= e($ket) ?>" maxlength="255" aria-label="Keterangan <?= e(Waktu::tanggal($u['tanggal'])) ?>"<?= $terlarang ? ' disabled' : '' ?>>
                <?php if (isset($galat["ket_$i"])): ?><div class="invalid-feedback"><?= e($galat["ket_$i"]) ?></div><?php endif ?>
                <div class="penanda">
                    <?php if ($terlarang): ?><span class="lencana abu"><?= e(rtrim($u['larangan'], '.')) ?></span><?php endif ?>
                    <?php if ($u['kehadiran'] > 0): ?><span class="lencana kuning">Sudah ada kehadiran di <?= $u['kehadiran'] ?> kelas</span><?php endif ?>
                    <?php if ($u['belum_pasti']): ?><span class="lencana kuning">Belum pasti, periksa kalender resmi</span><?php endif ?>
                    <?php if (!$u['nasional']): ?><span class="lencana abu">Perayaan, bukan libur nasional</span><?php endif ?>
                    <?php if ($u['minggu']): ?><span class="lencana abu">Hari Minggu</span><?php endif ?>
                </div>
            </div>
        </li>
        <?php endforeach ?>
    </ul>
    <div class="bilah-simpan">
        <button class="btn btn-primary" type="submit">Simpan yang dicentang</button>
        <a class="btn btn-outline-secondary" href="/admin/hari-libur">Batal</a>
    </div>
</form>
<?php endif ?>

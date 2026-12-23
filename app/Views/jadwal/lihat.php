<?php
/**
 * @var array<string, mixed>|null $semester
 * @var array<int, string> $pilihanSemester
 * @var array<int, string> $pilihanKelas
 * @var int $kelasId
 * @var int $versi
 * @var string|null $hak
 * @var string $alasanBaca
 * @var string|null $mulai
 * @var array<int, list<array{mulai: string, selesai: string}>> $jam
 * @var array<string, array<string, mixed>> $kini
 * @var array<string, array<string, mixed>> $target
 * @var array<string, string> $pasangan
 * @var int|null $guruId
 * @var array<string, mixed> $lama
 * @var array<string, string> $galat
 * @var App\Core\Csrf $csrf
 * @var App\Core\Pengguna $pengguna
 */

use App\Core\Waktu;
use App\Services\JadwalService;

require __DIR__ . '/../bagian/kepala-halaman.php';
$isiSlot = static fn (?array $j): string => $j === null ? 'Kosong' : $j['kode'] . ' – ' . $j['guru'];
$nilaiSlot = static fn (?array $j): string => $j === null ? '' : $j['mapel_id'] . '-' . $j['guru_id'];
?>
<?php if ($semester === null): ?>
<div class="kartu"><p class="mb-0"><?= $pengguna->peran->admin ? 'Jadwal dibuat per semester, dan saat ini belum ada semester. Buat dulu lewat menu Semester & Kenaikan.' : 'Belum ada semester aktif. Hubungi Admin.' ?></p></div>
<?php return; endif ?>
<form class="saring" method="get" action="/jadwal-pelajaran">
    <?php if (count($pilihanSemester) > 1): ?>
    <select class="form-select" name="semester" aria-label="Semester" data-kirim-otomatis>
        <?php foreach ($pilihanSemester as $id => $label): ?><option value="<?= $id ?>"<?= $id === $semester['id'] ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?>
    </select>
    <?php endif ?>
    <?php if (count($pilihanKelas) > 1): ?>
    <select class="form-select" name="kelas" aria-label="Kelas" data-kirim-otomatis>
        <?php foreach ($pilihanKelas as $id => $nama): ?><option value="<?= $id ?>"<?= $id === $kelasId ? ' selected' : '' ?>>Kelas <?= e($nama) ?></option><?php endforeach ?>
    </select>
    <?php elseif ($kelasId !== 0): ?><span class="fw-semibold">Kelas <?= e($pilihanKelas[$kelasId]) ?></span><?php endif ?>
    <noscript><button class="btn btn-outline-secondary" type="submit">Tampilkan</button></noscript>
</form>
<?php
$hari = $kelasId === 0 ? [] : range(1, $semester['hari_sekolah']);
$jumlahJam = $hari === [] ? 0 : max(array_map(static fn (int $h): int => count($jam[$h]), $hari));
if ($kelasId === 0 || $jumlahJam === 0): ?>
<div class="kartu"><p class="mb-0"><?= $kelasId === 0 ? 'Belum ada kelas di semester ini.' : 'Jam pelajaran semester ini belum diatur.' . ($pengguna->peran->admin ? ' Atur dulu lewat menu Jam Pelajaran.' : ' Hubungi Admin.') ?></p></div>
<?php return; endif;
$hariIni = (int) Waktu::sekarang()->format('N');
$hariAwal = $hariIni > count($hari) ? 1 : $hariIni;
?>
<?php if ($hak === null && $alasanBaca !== ''): ?><div class="alert alert-secondary">Hanya baca: <?= e($alasanBaca) ?></div><?php endif ?>
<?php if ($hak !== null && $mulai !== null): ?>
<div class="alert alert-info">Semester sedang berjalan. Slot yang sudah punya data kehadiran berubah mulai <strong><?= e(Waktu::hariTanggal($mulai)) ?></strong>; slot lain langsung berubah.<?php if ($hak === JadwalService::HAK_SENDIRI): ?> Anda bisa mengisi slot kosong dan slot milik Anda.<?php endif ?></div>
<?php endif ?>
<?php if ($galat !== []): ?><ul class="alert alert-danger daftar-galat"><?php foreach ($galat as $g): ?><li><?= e($g) ?></li><?php endforeach ?></ul><?php endif ?>
<?php if ($hak !== null && $pasangan === []): ?><div class="alert alert-warning">Belum ada guru aktif yang mengampu mata pelajaran, jadi slot belum bisa diisi. Atur mapel yang diampu lewat menu Guru.</div><?php endif ?>
<div class="tab-hari d-md-none" role="group" aria-label="Pilih hari">
    <?php foreach ($hari as $h): ?><button type="button" data-pilih-hari="<?= $h ?>" aria-pressed="<?= $h === $hariAwal ? 'true' : 'false' ?>"><?= mb_substr(Waktu::HARI[$h], 0, 3) ?><span class="visually-hidden"> (<?= Waktu::HARI[$h] ?>)</span></button><?php endforeach ?>
</div>
<form method="post" action="/jadwal-pelajaran/<?= $kelasId ?>" data-jaga-perubahan>
    <?= $csrf->input() ?>
    <input type="hidden" name="versi" value="<?= $versi ?>">
    <div class="kartu kartu-tabel">
        <table class="table tabel-jadwal" data-hari-tampil="<?= $hariAwal ?>">
            <thead><tr><th scope="col">Jam</th><?php foreach ($hari as $h): ?><th scope="col" data-hari="<?= $h ?>"><?= Waktu::HARI[$h] ?></th><?php endforeach ?></tr></thead>
            <tbody>
            <?php for ($ke = 1; $ke <= $jumlahJam; $ke++): ?>
            <tr>
                <th scope="row"><?= $ke ?></th>
                <?php foreach ($hari as $h):
                    $waktu = $jam[$h][$ke - 1] ?? null;
                    if ($waktu === null): ?><td data-hari="<?= $h ?>" class="tanpa-jam"><span class="visually-hidden">Tidak ada jam pelajaran</span></td><?php continue; endif;
                    $k = "$h-$ke";
                    $t = $target[$k] ?? null;
                    $sekarang = $kini[$k] ?? null;
                    $bolehUbah = $hak === JadwalService::HAK_SEMUA || ($hak === JadwalService::HAK_SENDIRI && ($t === null || $t['guru_id'] === $guruId));
                    $terpilih = $bolehUbah && is_string($lama[$k] ?? null) ? $lama[$k] : $nilaiSlot($t);
                    $label = $terpilih === $nilaiSlot($t) ? $isiSlot($t) : ($pasangan[$terpilih] ?? 'Kosong');
                    $beda = $nilaiSlot($t) !== $nilaiSlot($sekarang);
                ?>
                <td data-hari="<?= $h ?>">
                    <div class="slot-waktu"><?= e($waktu['mulai']) ?>–<?= e($waktu['selesai']) ?></div>
                    <?php if ($bolehUbah): ?>
                    <select class="form-select form-select-sm<?= isset($galat["slot_$k"]) ? ' is-invalid' : '' ?>" name="slot[<?= $k ?>]" aria-label="<?= Waktu::HARI[$h] ?> jam ke-<?= $ke ?>" data-slot>
                        <option value="">Kosong</option>
                        <?php if ($terpilih !== ''): ?><option value="<?= e($terpilih) ?>" selected><?= e($label) ?></option><?php endif ?>
                    </select>
                    <?php else: ?>
                    <div class="slot-isi"><?php if ($t === null): ?><span class="text-redup">Kosong</span><?php else: ?><strong><?= e($t['mapel']) ?></strong><span><?= e($t['guru']) ?></span><?php endif ?></div>
                    <?php endif ?>
                    <?php if ($beda): ?><div class="slot-catatan">Mulai <?= e(Waktu::tanggal((string) $mulai)) ?>. Minggu ini: <?= e($isiSlot($sekarang)) ?></div><?php endif ?>
                </td>
                <?php endforeach ?>
            </tr>
            <?php endfor ?>
            </tbody>
        </table>
    </div>
    <?php if ($hak !== null): ?>
    <template id="pilihan-jadwal"><?php foreach ($pasangan as $nilai => $label): ?><option value="<?= e($nilai) ?>"><?= e($label) ?></option><?php endforeach ?></template>
    <div class="bilah-simpan">
        <button class="btn btn-primary" type="submit">Simpan</button>
        <span class="small text-redup" role="status" data-belum-simpan></span>
    </div>
    <?php endif ?>
</form>

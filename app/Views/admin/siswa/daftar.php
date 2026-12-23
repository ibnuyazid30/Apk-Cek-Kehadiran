<?php
/** @var App\Core\Halaman $halaman */
/** @var App\Core\Request $req */
/** @var App\Core\Csrf $csrf */
/** @var array<string, mixed>|null $semester */
/** @var array<int, string> $pilihanSemester */
/** @var array<int, string> $kelas */
/** @var array{cari: string, kelas: string, tanpa_nis: bool, status: string} $filter */

use App\Services\SiswaService;

$arsip = ($semester['status'] ?? '') === 'arsip';
$tombol = $arsip ? null : ['Tambah siswa', '/admin/siswa/tambah?' . http_build_query(['semester' => $semester['id'] ?? '', 'kelas' => $filter['kelas'] === 'tanpa' ? '' : $filter['kelas']])];
require __DIR__ . '/../../bagian/kepala-halaman.php';
$pilih = static function (string $nama, string $label, array $opsi, string $terpilih): void { ?>
    <select class="form-select" name="<?= $nama ?>" aria-label="<?= $label ?>">
        <?php foreach ($opsi as $k => $v): ?><option value="<?= e((string) $k) ?>"<?= (string) $k === $terpilih ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach ?>
    </select>
<?php };
$warna = ['aktif' => 'hijau', 'pindah' => 'kuning', 'lulus' => '', 'keluar' => 'abu'];
?>
<form class="saring" method="get" action="/admin/siswa">
    <?php if ($semester !== null) {
        $pilih('semester', 'Semester', $pilihanSemester, (string) $semester['id']);
    } ?>
    <input class="form-control" type="search" name="cari" value="<?= e($filter['cari']) ?>" placeholder="Cari nama, NIS, atau NISN" aria-label="Cari siswa">
    <?php $pilih('kelas', 'Kelas', ['' => 'Semua kelas', 'tanpa' => 'Tanpa kelas'] + $kelas, $filter['kelas']) ?>
    <?php $pilih('status', 'Status', ['' => 'Semua status'] + SiswaService::STATUS + ['dihapus' => 'Dihapus'], $filter['status']) ?>
    <div class="form-check"><input class="form-check-input" type="checkbox" id="tanpa_nis" name="tanpa_nis" value="1"<?= $filter['tanpa_nis'] ? ' checked' : '' ?>><label class="form-check-label" for="tanpa_nis">Tanpa NIS</label></div>
    <button class="btn btn-outline-secondary" type="submit">Terapkan</button>
</form>
<?php if ($arsip): ?><div class="alert alert-secondary">Hanya baca: semester ini sudah menjadi arsip.</div><?php endif ?>
<div class="kartu kartu-tabel">
    <table class="table tabel-tumpuk">
        <thead><tr><th>Nama</th><th>L/P</th><th>NIS</th><th>NISN</th><th>Kelas</th><th>No. absen</th><th>Status</th><th><span class="visually-hidden">Aksi</span></th></tr></thead>
        <tbody>
        <?php foreach ($halaman->data as $s): ?>
        <tr>
            <td class="utama"><?= e($s['nama']) ?></td>
            <td data-label="L/P"><?= e($s['jenis_kelamin']) ?></td>
            <td data-label="NIS"><?= e($s['nis'] ?? '–') ?></td>
            <td data-label="NISN"><?= e($s['nisn']) ?></td>
            <td data-label="Kelas"><?= e($s['kelas'] ?? '–') ?></td>
            <td data-label="No. absen"><?= e($s['no_absen'] ?? '–') ?></td>
            <td data-label="Status"><span class="lencana <?= $filter['status'] === 'dihapus' ? 'abu' : $warna[$s['status']] ?>"><?= e($filter['status'] === 'dihapus' ? 'Dihapus' : SiswaService::STATUS[$s['status']]) ?></span></td>
            <td class="aksi">
                <?php if ($filter['status'] === 'dihapus'): ?>
                <form method="post" action="/admin/siswa/<?= $s['id'] ?>/pulihkan"><?= $csrf->input() ?><button class="btn btn-outline-secondary btn-sm" type="submit">Pulihkan<span class="visually-hidden"> <?= e($s['nama']) ?></span></button></form>
                <?php elseif (!$arsip): ?>
                <a class="btn btn-outline-secondary btn-sm" href="/admin/siswa/<?= $s['id'] ?>?semester=<?= $semester['id'] ?? '' ?>">Ubah<span class="visually-hidden"> <?= e($s['nama']) ?></span></a>
                <?php endif ?>
            </td>
        </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php if ($halaman->data === []): ?><p class="kosong-daftar">Tidak ada siswa yang cocok dengan pilihan ini.</p><?php endif ?>
</div>
<?php require __DIR__ . '/../../bagian/halaman.php' ?>

<?php
/** @var App\Core\Halaman $halaman */
/** @var App\Core\Request $req */
/** @var App\Core\Csrf $csrf */
/** @var App\Core\Pengguna $pengguna */

use App\Core\Waktu;

require __DIR__ . '/../../bagian/kepala-halaman.php';
$tipe = ['admin' => 'Admin', 'guru' => 'Guru', 'siswa' => 'Sekretaris'];
$pilih = static function (string $nama, string $label, array $opsi) use ($req): void { ?>
    <select class="form-select" name="<?= $nama ?>" aria-label="<?= $label ?>">
        <?php foreach ($opsi as $k => $v): ?><option value="<?= e($k) ?>"<?= $k === $req->teks($nama) ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach ?>
    </select>
<?php };
$aksi = static function (int $id, string $jalur, string $label, string $konfirmasi) use ($csrf, $req): void { ?>
    <form method="post" action="/admin/akun/<?= $id ?>/<?= $jalur ?>" data-konfirmasi="<?= e($konfirmasi) ?>" data-tombol="<?= e($label) ?>">
        <?= $csrf->input() ?><input type="hidden" name="kembali" value="<?= e($req->alamat()) ?>">
        <button class="btn btn-outline-secondary btn-sm" type="submit"><?= e($label) ?></button>
    </form>
<?php };
?>
<form class="saring" method="get" action="/admin/akun">
    <input class="form-control" type="search" name="cari" value="<?= e($req->teks('cari')) ?>" placeholder="Cari nama atau username" aria-label="Cari akun">
    <?php $pilih('tipe', 'Tipe', ['' => 'Semua tipe'] + $tipe) ?>
    <?php $pilih('status', 'Status', ['' => 'Semua status', 'aktif' => 'Aktif', 'nonaktif' => 'Nonaktif', 'default' => 'Belum ganti password']) ?>
    <button class="btn btn-outline-secondary" type="submit">Terapkan</button>
</form>
<div class="kartu kartu-tabel">
    <table class="table tabel-tumpuk">
        <thead><tr><th>Nama</th><th>Username</th><th>Tipe</th><th>Status</th><th>Terakhir masuk</th><th><span class="visually-hidden">Aksi</span></th></tr></thead>
        <tbody>
        <?php foreach ($halaman->data as $a): ?>
        <tr>
            <td class="utama"><?= e($a['nama']) ?></td>
            <td data-label="Username"><?= e($a['username']) ?></td>
            <td data-label="Tipe"><?= e($tipe[$a['tipe']]) ?></td>
            <td data-label="Status">
                <span class="lencana <?= $a['aktif'] ? 'hijau' : 'abu' ?>"><?= $a['aktif'] ? 'Aktif' : 'Nonaktif' ?></span>
                <?php if ($a['aktif'] && $a['status_pemilik'] !== 'aktif'): ?><span class="lencana kuning"><?= e(($a['tipe'] === 'guru' ? 'Guru ' : 'Siswa ') . $a['status_pemilik']) ?></span><?php endif ?>
                <?php if ($a['wajib_ganti_password']): ?><span class="lencana kuning">Belum ganti password</span><?php endif ?>
            </td>
            <td data-label="Terakhir masuk"><?= $a['last_login_at'] === null ? 'Belum pernah' : e(Waktu::tanggal($a['last_login_at']) . ', ' . substr($a['last_login_at'], 11, 5)) ?></td>
            <td class="aksi">
                <?php if ($a['tipe'] !== 'admin') {
                    $aksi($a['id'], 'reset', 'Reset password', "Kembalikan password {$a['nama']} ke password default? Pengguna akan keluar dari semua perangkat dan wajib mengganti password.");
                }
                if ($a['id'] !== $pengguna->id) {
                    $a['aktif']
                        ? $aksi($a['id'], 'nonaktifkan', 'Nonaktifkan', "Nonaktifkan akun {$a['nama']}? Pengguna langsung dikeluarkan dan tidak bisa masuk lagi.")
                        : $aksi($a['id'], 'aktifkan', 'Aktifkan', "Aktifkan akun {$a['nama']}?");
                } ?>
            </td>
        </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php if ($halaman->data === []): ?><p class="kosong-daftar">Tidak ada akun yang cocok dengan pencarian ini.</p><?php endif ?>
</div>
<?php require __DIR__ . '/../../bagian/halaman.php' ?>

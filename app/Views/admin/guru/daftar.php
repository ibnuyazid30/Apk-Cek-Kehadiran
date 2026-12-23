<?php
/** @var App\Core\Halaman $halaman */
/** @var App\Core\Request $req */
$tombol = ['Tambah guru', '/admin/guru/tambah'];
require __DIR__ . '/../../bagian/kepala-halaman.php';
$status = $req->teks('status');
?>
<form class="saring" method="get" action="/admin/guru">
    <input class="form-control" type="search" name="cari" value="<?= e($req->teks('cari')) ?>" placeholder="Cari nama, NIP, atau username" aria-label="Cari guru">
    <select class="form-select" name="status" aria-label="Status">
        <?php foreach (['' => 'Semua status', 'aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'] as $k => $v): ?><option value="<?= $k ?>"<?= $k === $status ? ' selected' : '' ?>><?= $v ?></option><?php endforeach ?>
    </select>
    <button class="btn btn-outline-secondary" type="submit">Terapkan</button>
</form>
<div class="kartu kartu-tabel">
    <table class="table tabel-tumpuk">
        <thead><tr><th>Nama</th><th>NIP</th><th>Username</th><th>Mata pelajaran</th><th>Status</th><th><span class="visually-hidden">Aksi</span></th></tr></thead>
        <tbody>
        <?php foreach ($halaman->data as $g): ?>
        <tr>
            <td class="utama"><?= e($g['nama']) ?></td>
            <td data-label="NIP"><?= e($g['nip'] ?? '–') ?></td>
            <td data-label="Username"><?= e($g['username']) ?></td>
            <td data-label="Mata pelajaran"><?= e($g['mapel'] ?? '–') ?></td>
            <td data-label="Status"><span class="lencana<?= $g['status'] === 'aktif' ? ' hijau' : ' abu' ?>"><?= $g['status'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?></span></td>
            <td class="aksi"><a class="btn btn-outline-secondary btn-sm" href="/admin/guru/<?= $g['id'] ?>">Ubah<span class="visually-hidden"> <?= e($g['nama']) ?></span></a></td>
        </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php if ($halaman->data === []): ?><p class="kosong-daftar"><?= $req->query() === [] ? 'Belum ada guru. Tambahkan guru pertama lewat tombol di atas.' : 'Tidak ada guru yang cocok dengan pencarian ini.' ?></p><?php endif ?>
</div>
<?php require __DIR__ . '/../../bagian/halaman.php' ?>

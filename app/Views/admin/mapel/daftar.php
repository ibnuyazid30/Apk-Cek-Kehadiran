<?php
/** @var App\Core\Halaman $halaman */
/** @var App\Core\Request $req */
$tombol = ['Tambah mapel', '/admin/mapel/tambah'];
require __DIR__ . '/../../bagian/kepala-halaman.php';
?>
<form class="saring" method="get" action="/admin/mapel">
    <input class="form-control" type="search" name="cari" value="<?= e($req->teks('cari')) ?>" placeholder="Cari kode atau nama" aria-label="Cari mata pelajaran">
    <button class="btn btn-outline-secondary" type="submit">Cari</button>
</form>
<div class="kartu kartu-tabel">
    <table class="table tabel-tumpuk">
        <thead><tr><th>Nama</th><th>Kode</th><th>Guru pengampu</th><th><span class="visually-hidden">Aksi</span></th></tr></thead>
        <tbody>
        <?php foreach ($halaman->data as $m): ?>
        <tr>
            <td class="utama"><?= e($m['nama']) ?></td>
            <td data-label="Kode"><?= e($m['kode']) ?></td>
            <td data-label="Guru pengampu"><?= $m['jumlah_guru'] ?> guru</td>
            <td class="aksi"><a class="btn btn-outline-secondary btn-sm" href="/admin/mapel/<?= $m['id'] ?>">Ubah<span class="visually-hidden"> <?= e($m['nama']) ?></span></a></td>
        </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php if ($halaman->data === []): ?><p class="kosong-daftar"><?= $req->query() === [] ? 'Belum ada mata pelajaran. Tambahkan lewat tombol di atas.' : 'Tidak ada mata pelajaran yang cocok dengan pencarian ini.' ?></p><?php endif ?>
</div>
<?php require __DIR__ . '/../../bagian/halaman.php' ?>

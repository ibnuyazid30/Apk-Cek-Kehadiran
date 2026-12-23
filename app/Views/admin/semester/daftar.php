<?php
/** @var list<array<string, mixed>> $semester */
/** @var App\Core\Csrf $csrf */

use App\Core\Waktu;
use App\Models\Semester;

$tombol = ['Tambah semester', '/admin/semester/tambah'];
require __DIR__ . '/../../bagian/kepala-halaman.php';
$warna = ['aktif' => 'hijau', 'draft' => 'kuning', 'arsip' => 'abu'];
?>
<div class="kartu kartu-tabel">
    <table class="table tabel-tumpuk">
        <thead><tr><th>Semester</th><th>Tanggal</th><th>Kelas</th><th>Status</th><th><span class="visually-hidden">Aksi</span></th></tr></thead>
        <tbody>
        <?php foreach ($semester as $s): ?>
        <tr>
            <td class="utama"><?= e(Semester::label($s)) ?></td>
            <td data-label="Tanggal"><?= e(Waktu::tanggal($s['tgl_mulai'])) ?> – <?= e(Waktu::tanggal($s['tgl_selesai'])) ?></td>
            <td data-label="Kelas"><a href="/admin/kelas?semester=<?= $s['id'] ?>"><?= $s['jumlah_kelas'] ?> kelas</a></td>
            <td data-label="Status"><span class="lencana <?= $warna[$s['status']] ?>"><?= e(ucfirst($s['status'])) ?></span></td>
            <td class="aksi"><?php if ($s['status'] === 'draft'): ?><a class="btn btn-primary btn-sm" href="/admin/semester/<?= $s['id'] ?>/siapkan">Siapkan<span class="visually-hidden"> <?= e(Semester::label($s)) ?></span></a> <?php endif ?><?php if ($s['status'] !== 'arsip'): ?><a class="btn btn-outline-secondary btn-sm" href="/admin/semester/<?= $s['id'] ?>">Ubah<span class="visually-hidden"> <?= e(Semester::label($s)) ?></span></a><?php endif ?></td>
        </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php if ($semester === []): ?><p class="kosong-daftar">Belum ada semester. Tambahkan semester pertama, lalu buat kelasnya.</p><?php endif ?>
</div>

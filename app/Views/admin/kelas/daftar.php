<?php
/** @var array<string, mixed>|null $semester */
/** @var array<int, string> $pilihanSemester */
/** @var list<array<string, mixed>> $kelas */
$bisaUbah = $semester !== null && $semester['status'] !== 'arsip';
$tombol = $bisaUbah ? ['Tambah kelas', '/admin/kelas/tambah?semester=' . $semester['id']] : null;
require __DIR__ . '/../../bagian/kepala-halaman.php';
?>
<?php if ($semester === null): ?>
<div class="kartu"><p class="mb-3">Kelas dibuat per semester, dan saat ini belum ada semester.</p><a class="btn btn-primary" href="/admin/semester/tambah">Tambah semester</a></div>
<?php else: ?>
<form class="saring" method="get" action="/admin/kelas">
    <select class="form-select" name="semester" aria-label="Semester" data-kirim-otomatis>
        <?php foreach ($pilihanSemester as $id => $label): ?><option value="<?= $id ?>"<?= $id === $semester['id'] ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?>
    </select>
    <noscript><button class="btn btn-outline-secondary" type="submit">Tampilkan</button></noscript>
</form>
<?php if (!$bisaUbah): ?><div class="alert alert-secondary">Hanya baca: semester ini sudah menjadi arsip.</div><?php endif ?>
<div class="kartu kartu-tabel">
    <table class="table tabel-tumpuk">
        <thead><tr><th>Kelas</th><th>Tingkat</th><th>Wali kelas</th><th>Siswa</th><th><span class="visually-hidden">Aksi</span></th></tr></thead>
        <tbody>
        <?php foreach ($kelas as $k): ?>
        <tr>
            <td class="utama"><?= e($k['nama']) ?></td>
            <td data-label="Tingkat"><?= e($k['tingkat']) ?></td>
            <td data-label="Wali kelas"><?= $k['wali'] === null ? '<span class="text-redup">Belum ada</span>' : e($k['wali']) ?></td>
            <td data-label="Siswa"><a href="/admin/siswa?semester=<?= $semester['id'] ?>&amp;kelas=<?= $k['id'] ?>"><?= $k['jumlah_siswa'] ?> siswa</a></td>
            <td class="aksi"><?php if ($bisaUbah): ?><a class="btn btn-outline-secondary btn-sm" href="/admin/kelas/<?= $k['id'] ?>">Ubah<span class="visually-hidden"> <?= e($k['nama']) ?></span></a><?php endif ?></td>
        </tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php if ($kelas === []): ?><p class="kosong-daftar">Belum ada kelas di semester ini.</p><?php endif ?>
</div>
<?php endif ?>

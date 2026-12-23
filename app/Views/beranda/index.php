<?php
/** @var App\Core\Pengguna $pengguna */
/** @var array<string, mixed>|null $semesterAktif */

use App\Core\Waktu;
use App\Models\Semester;

$label = $pengguna->peran->label();
?>
<h1 class="h4 mb-1">Halo, <?= e($pengguna->nama) ?></h1>
<p class="text-redup mb-4"><?= e(Waktu::hariTanggal(Waktu::sekarang())) ?></p>

<div class="row g-3">
    <div class="col-md-6">
        <section class="kartu h-100">
            <h2 class="kartu-judul">Semester aktif</h2>
            <?php if ($semesterAktif !== null): ?>
            <div class="fs-5 fw-semibold"><?= e(Semester::label($semesterAktif)) ?></div>
            <div class="text-redup"><?= e(Waktu::tanggal($semesterAktif['tgl_mulai'])) ?> – <?= e(Waktu::tanggal($semesterAktif['tgl_selesai'])) ?></div>
            <?php else: ?>
            <p class="mb-0">Belum ada semester aktif. Kehadiran baru bisa diisi setelah Admin mengaktifkan semester.</p>
            <?php endif ?>
        </section>
    </div>
    <div class="col-md-6">
        <section class="kartu h-100">
            <h2 class="kartu-judul">Peran Anda</h2>
            <?php if ($label !== []): ?>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($label as $l): ?><span class="lencana"><?= e($l) ?></span><?php endforeach ?>
            </div>
            <?php else: ?>
            <p class="mb-0">Anda belum menjadi wali kelas, belum punya jadwal mengajar, dan belum ditunjuk sebagai sekretaris di semester ini. Hubungi Admin bila ini keliru.</p>
            <?php endif ?>
        </section>
    </div>
</div>

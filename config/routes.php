<?php

declare(strict_types=1);

use App\Controllers\Admin\AkunController;
use App\Controllers\Admin\GuruController;
use App\Controllers\Admin\HariLiburController;
use App\Controllers\Admin\ImportController;
use App\Controllers\Admin\JamPelajaranController;
use App\Controllers\Admin\KelasController;
use App\Controllers\Admin\MapelController;
use App\Controllers\Admin\PengaturanController;
use App\Controllers\Admin\PergantianController;
use App\Controllers\Admin\SemesterController;
use App\Controllers\Admin\SiswaController;
use App\Controllers\AuthController;
use App\Controllers\BerandaController;
use App\Controllers\JadwalController;
use App\Core\Router;

return static function (Router $r): void {
    $r->get('/login', [AuthController::class, 'formLogin'], ['guest']);
    $r->post('/login', [AuthController::class, 'login'], ['guest']);
    $r->post('/logout', [AuthController::class, 'logout'], ['auth']);

    $r->get('/ganti-password', [AuthController::class, 'formGantiPassword'], ['auth']);
    $r->post('/ganti-password', [AuthController::class, 'gantiPassword'], ['auth']);

    $r->get('/', [BerandaController::class, 'index'], ['auth']);

    $admin = ['auth', 'role:admin'];

    $r->get('/admin/pengaturan', [PengaturanController::class, 'formulir'], $admin);
    $r->post('/admin/pengaturan', [PengaturanController::class, 'simpan'], $admin);
    $r->get('/admin/pengaturan/logo/{jenis}', [PengaturanController::class, 'logo'], $admin);

    // Halaman kelola yang bentuknya sama: daftar, tambah, ubah, hapus.
    foreach ([
        'guru' => GuruController::class,
        'mapel' => MapelController::class,
        'semester' => SemesterController::class,
        'kelas' => KelasController::class,
        'siswa' => SiswaController::class,
    ] as $nama => $kelas) {
        $r->get("/admin/$nama", [$kelas, 'daftar'], $admin);
        $r->get("/admin/$nama/tambah", [$kelas, 'formTambah'], $admin);
        $r->post("/admin/$nama/tambah", [$kelas, 'tambah'], $admin);
        $r->get("/admin/$nama/{id}", [$kelas, 'formUbah'], $admin);
        $r->post("/admin/$nama/{id}", [$kelas, 'ubah'], $admin);
        $r->post("/admin/$nama/{id}/hapus", [$kelas, 'hapus'], $admin);
    }
    $r->get('/admin/semester/{id}/siapkan', [PergantianController::class, 'siapkan'], $admin);
    $r->post('/admin/semester/{id}/salin', [PergantianController::class, 'salin'], $admin);
    $r->post('/admin/semester/{id}/aktifkan', [PergantianController::class, 'aktifkan'], $admin);
    $r->get('/admin/semester/{id}/kenaikan', [PergantianController::class, 'formKenaikan'], $admin);
    $r->post('/admin/semester/{id}/kenaikan', [PergantianController::class, 'simpanKenaikan'], $admin);
    $r->get('/admin/semester/{id}/kenaikan/ringkasan', [PergantianController::class, 'ringkasan'], $admin);
    $r->post('/admin/semester/{id}/kenaikan/proses', [PergantianController::class, 'prosesKenaikan'], $admin);
    $r->get('/admin/semester/{id}/kenaikan/{kelas}', [PergantianController::class, 'formPerSiswa'], $admin);
    $r->post('/admin/semester/{id}/kenaikan/{kelas}', [PergantianController::class, 'simpanPerSiswa'], $admin);

    $r->post('/admin/siswa/{id}/pulihkan', [SiswaController::class, 'pulihkan'], $admin);

    $r->get('/admin/akun', [AkunController::class, 'daftar'], $admin);
    $r->post('/admin/akun/{id}/reset', [AkunController::class, 'reset'], $admin);
    $r->post('/admin/akun/{id}/aktifkan', [AkunController::class, 'aktifkan'], $admin);
    $r->post('/admin/akun/{id}/nonaktifkan', [AkunController::class, 'nonaktifkan'], $admin);

    $r->get('/admin/import', [ImportController::class, 'index'], $admin);
    $r->post('/admin/import', [ImportController::class, 'unggah'], $admin);
    $r->get('/admin/import/template/{jenis}', [ImportController::class, 'template'], $admin);
    $r->get('/admin/import/{token}', [ImportController::class, 'pratinjau'], $admin);
    $r->post('/admin/import/{token}/proses', [ImportController::class, 'prosesImport'], $admin);
    $r->get('/admin/import/{token}/gagal', [ImportController::class, 'gagal'], $admin);

    $r->get('/admin/jam-pelajaran', [JamPelajaranController::class, 'formulir'], $admin);
    $r->post('/admin/jam-pelajaran/{semester}', [JamPelajaranController::class, 'simpan'], [...$admin, 'bukan_arsip']);

    $r->get('/admin/hari-libur', [HariLiburController::class, 'daftar'], $admin);
    $r->post('/admin/hari-libur', [HariLiburController::class, 'tambah'], $admin);
    $r->post('/admin/hari-libur/nasional', [HariLiburController::class, 'nasional'], $admin);
    $r->post('/admin/hari-libur/csv', [HariLiburController::class, 'csv'], $admin);
    $r->get('/admin/hari-libur/template', [HariLiburController::class, 'template'], $admin);
    $r->get('/admin/hari-libur/pratinjau/{token}', [HariLiburController::class, 'pratinjau'], $admin);
    $r->post('/admin/hari-libur/pratinjau/{token}', [HariLiburController::class, 'simpanPratinjau'], $admin);
    $r->post('/admin/hari-libur/{id}/hapus', [HariLiburController::class, 'hapus'], $admin);

    $r->get('/jadwal-pelajaran', [JadwalController::class, 'lihat'], ['auth', 'role:admin,guru,sekretaris']);
    $r->post('/jadwal-pelajaran/{kelas}', [JadwalController::class, 'simpan'], ['auth', 'role:admin,guru,sekretaris', 'bukan_arsip']);
};

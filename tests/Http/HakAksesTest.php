<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Controllers\BerandaController;
use Tests\HttpTestCase;

/** Penjaga route. Halamannya sendiri dibuat di tahap berikutnya, jadi route di sini hanya contoh. */
final class HakAksesTest extends HttpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $isi = [BerandaController::class, 'index'];
        $this->router->get('/admin/contoh', $isi, ['auth', 'role:admin']);
        $this->router->get('/kelas/{kelas}/kehadiran', $isi, ['auth', 'akses:wali_kelas']);
        $this->router->post('/kelas/{kelas}/kehadiran', $isi, ['auth', 'bukan_arsip']);
        $this->router->get('/rusak', [self::class, 'tidakAda'], []);
    }

    public function testHalamanAdminHanyaUntukAdmin(): void
    {
        self::assertAlih('/login', $this->get('/admin/contoh'));
        $this->sebagai('guru_id', $this->buat->guru());
        self::assertSame(403, $this->get('/admin/contoh')->status);
        $this->sebagai('id', $this->buat->akun('admin'));
        self::assertSame(200, $this->get('/admin/contoh')->status);
    }

    public function testWaliKelasTidakBisaMembukaKelasLain(): void
    {
        $semester = $this->buat->semester();
        $guru = $this->buat->guru();
        $milik = $this->buat->kelas($semester, 'X-1', $guru);
        $lain = $this->buat->kelas($semester, 'X-2');
        $this->sebagai('guru_id', $guru);

        self::assertSame(200, $this->get("/kelas/$milik/kehadiran")->status);
        self::assertSame(403, $this->get("/kelas/$lain/kehadiran")->status);
        self::assertSame(404, $this->get('/kelas/abc/kehadiran')->status);
    }

    public function testPeranDibacaUlangSetiapPermintaan(): void
    {
        $semester = $this->buat->semester();
        $guru = $this->buat->guru();
        $kelas = $this->buat->kelas($semester, 'X-1', $guru);
        $this->sebagai('guru_id', $guru);
        self::assertSame(200, $this->get("/kelas/$kelas/kehadiran")->status);

        $this->db->perbarui('kelas', $kelas, ['wali_kelas_id' => null]);
        self::assertSame(403, $this->get("/kelas/$kelas/kehadiran")->status);
    }

    public function testMenuGuruMerangkapDigabungDanPeranTampil(): void
    {
        $semester = $this->buat->semester();
        $guru = $this->buat->guru();
        $kelas = $this->buat->kelas($semester, 'X-1', $guru);
        $this->buat->jadwal($kelas, $guru);
        foreach (['/mengajar', '/mengajar/riwayat'] as $path) {
            $this->router->get($path, [BerandaController::class, 'index'], ['auth', 'role:guru_mapel']);
        }
        $this->sebagai('guru_id', $guru);

        $isi = $this->get('/')->isi;
        self::assertStringContainsString("href=\"/kelas/$kelas/kehadiran\"", $isi);
        self::assertStringContainsString('href="/mengajar/riwayat"', $isi);
        self::assertStringContainsString('Wali Kelas X-1 · Guru Mapel', $isi);
    }

    public function testPerubahanPadaSemesterArsipDitolak(): void
    {
        $arsip = $this->buat->kelas($this->buat->semesterArsip());
        $aktif = $this->buat->kelas($this->buat->semester());
        $this->sebagai('id', $this->buat->akun('admin'));

        self::assertSame(403, $this->post("/kelas/$arsip/kehadiran")->status);
        self::assertSame(200, $this->post("/kelas/$aktif/kehadiran")->status);
        self::assertSame(404, $this->post('/kelas/999999999/kehadiran')->status);
    }

    public function testPostTanpaTokenAtauTokenSalahMenghasilkan419(): void
    {
        self::assertSame(419, $this->post('/login', ['username' => 'a', 'password' => 'b'], denganToken: false)->status);
        self::assertSame(419, $this->post('/login', ['_token' => ''], denganToken: false)->status);
        $this->aplikasi()->csrf->token();
        self::assertSame(419, $this->post('/login', ['_token' => 'salah'], denganToken: false)->status);
        self::assertSame(419, $this->post('/tidak-ada', [], denganToken: false)->status);
    }

    public function testHeaderKeamananAdaDiSemuaHalaman(): void
    {
        foreach (['/login', '/tidak-ada', '/'] as $path) {
            $res = $this->get($path);
            self::assertSame('SAMEORIGIN', $res->header('X-Frame-Options'), $path);
            self::assertSame('nosniff', $res->header('X-Content-Type-Options'), $path);
            self::assertNotNull($res->header('Referrer-Policy'), $path);
        }
    }

    public function testKesalahanTidakMembocorkanDetail(): void
    {
        $log = self::AKAR . '/storage/log/app-' . date('Y-m-d') . '.log';
        $sebelum = is_file($log) ? file_get_contents($log) : false;

        $res = $this->get('/rusak');

        self::assertSame(500, $res->status);
        self::assertStringContainsString('Terjadi kesalahan', $res->isi);
        self::assertStringNotContainsString('tidakAda', $res->isi);
        self::assertStringContainsString('GET /rusak', substr((string) file_get_contents($log), strlen((string) $sebelum)));

        $sebelum === false ? unlink($log) : file_put_contents($log, $sebelum);
    }
}

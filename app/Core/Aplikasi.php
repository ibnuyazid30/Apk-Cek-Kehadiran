<?php

declare(strict_types=1);

namespace App\Core;

use App\Middleware\Middleware;
use App\Models\Pengaturan;
use App\Models\Semester;
use App\Models\User;
use App\Services\AturanException;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\FileSementara;
use App\Services\PasswordService;
use App\Services\PengaturanService;
use App\Services\PeranService;

/** Merangkai semua bagian untuk satu permintaan. */
final class Aplikasi
{
    private const PESAN_STATUS = [
        403 => ['Akses ditolak', 'Anda tidak memiliki hak untuk membuka halaman ini. Kembali ke Beranda dan pilih menu yang tersedia.'],
        404 => ['Halaman tidak ditemukan', 'Alamat yang Anda buka tidak ada. Periksa kembali alamatnya atau kembali ke Beranda.'],
        405 => ['Permintaan tidak sesuai', 'Halaman ini tidak bisa dibuka dengan cara tersebut. Kembali ke Beranda lalu ulangi dari menu.'],
        413 => ['Berkas terlalu besar', 'Ukuran kiriman melebihi batas server. Pilih berkas yang lebih kecil, lalu coba lagi.'],
        419 => ['Halaman sudah kedaluwarsa', 'Demi keamanan, formulir ini tidak berlaku lagi. Muat ulang halaman sebelumnya, lalu kirim kembali.'],
        500 => ['Terjadi kesalahan', 'Permintaan tidak bisa diproses. Coba lagi beberapa saat. Bila berulang, hubungi Admin sekolah.'],
    ];

    public readonly Csrf $csrf;

    public readonly Auth $auth;

    public readonly Pengaturan $pengaturan;

    public readonly Semester $semester;

    private readonly View $view;

    private readonly Log $log;

    public function __construct(
        public readonly string $akar,
        public readonly Config $config,
        public readonly Database $db,
        public readonly Session $sesi,
        public readonly Router $router,
    ) {
        $this->pengaturan = new Pengaturan($db);
        self::pasangZonaWaktu($this->pengaturan, $db);
        $this->semester = new Semester($db);
        $this->csrf = new Csrf($sesi);
        $this->auth = new Auth($sesi, new User($db), new PeranService($db));
        $this->view = new View($akar . '/app/Views');
        $this->log = new Log($akar . '/storage/log');
    }

    public static function pasangZonaWaktu(Pengaturan $pengaturan, Database $db): void
    {
        $zona = $pengaturan->ambil('zona_waktu');
        date_default_timezone_set(in_array($zona, \DateTimeZone::listIdentifiers(), true) ? $zona : 'Asia/Jakarta');
        $db->pakaiZonaWaktu();
    }

    public function tangani(Request $req): Response
    {
        try {
            $res = $this->jalankan($req);
        } catch (HttpException $e) {
            $res = $this->halamanGalat($e->status, $e->getMessage());
        } catch (AturanException $e) {
            // Dari halaman lihat/ubah: datanya sudah tidak ada.
            $res = $this->halamanGalat(404, $e->getMessage());
        } catch (\Throwable $e) {
            $this->log->galat($e, $req->metode . ' ' . $req->path);
            $detail = $this->config->ambil('debug') ? $e::class . ': ' . $e->getMessage() : '';
            $res = $this->halamanGalat(500, $detail);
        }

        return self::denganHeaderKeamanan($res);
    }

    public static function denganHeaderKeamanan(Response $res): Response
    {
        return $res
            ->denganHeader('X-Frame-Options', 'SAMEORIGIN')
            ->denganHeader('X-Content-Type-Options', 'nosniff')
            ->denganHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            // Halaman berisi data siswa; jangan tersimpan di komputer bersama.
            ->denganHeader('Cache-Control', 'no-store, private');
    }

    private function jalankan(Request $req): Response
    {
        // CSRF berlaku untuk semua permintaan yang mengubah data, tanpa perlu didaftarkan per route.
        $this->middleware('csrf')->periksa($req, $this, '');

        ['route' => $route, 'param' => $param] = $this->router->cocokkan($req->metode, $req->path);
        $req->pasangParam($param);

        foreach ($route['middleware'] as $m) {
            [$nama, $argumen] = explode(':', $m, 2) + [1 => ''];
            $res = $this->middleware($nama)->periksa($req, $this, $argumen);
            if ($res !== null) {
                return $res;
            }
        }

        [$kelas, $aksi] = $route['handler'];

        return (new $kelas($this))->$aksi($req);
    }

    private function middleware(string $nama): Middleware
    {
        $kelas = 'App\\Middleware\\' . str_replace(' ', '', ucwords(str_replace('_', ' ', $nama)));
        $objek = new $kelas();
        if (!$objek instanceof Middleware) {
            throw new \LogicException("$kelas bukan middleware.");
        }

        return $objek;
    }

    /** @param array<string, mixed> $data */
    public function tampilkan(string $template, array $data = [], int $status = 200, ?string $layout = null): Response
    {
        $pengguna = $this->auth->pengguna();
        $umum = [
            'pengguna' => $pengguna,
            'namaSekolah' => $this->pengaturan->ambil('nama_sekolah') ?? '',
            'semesterAktif' => $this->semester->aktif(),
            'menu' => $pengguna === null || $pengguna->wajibGantiPassword
                ? []
                : Menu::yangTersedia(Menu::untuk($pengguna->peran), $this->router),
            'csrf' => $this->csrf,
            'flash' => $this->sesi->ambilFlash(),
        ];
        $layout ??= $pengguna === null ? 'tamu' : 'app';

        return new Response($this->view->render($template, $data + $umum, $layout), $status);
    }

    private function halamanGalat(int $status, string $pesan): Response
    {
        [$judul, $bawaan] = self::PESAN_STATUS[$status] ?? self::PESAN_STATUS[500];
        $data = ['judul' => $judul, 'status' => $status, 'pesan' => $pesan !== '' ? $pesan : $bawaan];
        try {
            return $this->tampilkan('errors/umum', $data, $status);
        } catch (\Throwable $e) {
            // Misalnya database mati: tampilkan halaman sederhana tanpa layout.
            $this->log->galat($e, 'halaman galat');

            return self::galatDarurat();
        }
    }

    public static function galatDarurat(): Response
    {
        [$judul, $pesan] = self::PESAN_STATUS[500];

        return new Response(
            '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
            . "<title>$judul</title><h1>$judul</h1><p>$pesan</p></html>",
            500,
        );
    }

    public function audit(Request $req): AuditService
    {
        return new AuditService($this->db, $this->auth->pengguna()?->id, $req->ip(), $req->userAgent());
    }

    public function pengaturanService(Request $req): PengaturanService
    {
        return new PengaturanService(
            $this->db,
            $this->pengaturan,
            $this->passwordService(),
            $this->audit($req),
            $this->config->ambil('folder_upload') . '/logo',
        );
    }

    public function fileSementara(): FileSementara
    {
        return new FileSementara($this->config->ambil('folder_import'), (int) $this->auth->pengguna()?->id);
    }

    public function authService(): AuthService
    {
        return new AuthService($this->db, new User($this->db), $this->config->ambil('bcrypt_cost'));
    }

    public function passwordService(): PasswordService
    {
        return new PasswordService($this->db, $this->pengaturan, $this->config->ambil('bcrypt_cost'));
    }
}

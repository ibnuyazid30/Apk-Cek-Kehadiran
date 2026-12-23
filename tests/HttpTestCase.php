<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Aplikasi;
use App\Core\Berkas;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;

/** Mengirim permintaan langsung ke aplikasi, tanpa server web. */
abstract class HttpTestCase extends DatabaseTestCase
{
    protected Session $sesi;

    protected Router $router;

    private string $import = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->sesi = new Session();
        $this->router = new Router();
        (require self::AKAR . '/config/routes.php')($this->router);
    }

    protected function get(string $path): Response
    {
        return $this->kirim('GET', $path);
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, Berkas> $berkas
     */
    protected function post(string $path, array $post = [], bool $denganToken = true, string $ip = '10.0.0.1', array $berkas = []): Response
    {
        if ($denganToken) {
            $post['_token'] = $this->aplikasi()->csrf->token();
        }

        return $this->kirim('POST', $path, $post, $ip, $berkas);
    }

    protected function masuk(string $username, string $password = Pabrik::PASSWORD, string $ip = '10.0.0.1'): Response
    {
        return $this->post('/login', ['username' => $username, 'password' => $password], ip: $ip);
    }

    /** Login sebagai akun milik guru, siswa, atau akun admin tertentu tanpa lewat formulir. */
    protected function sebagai(string $kolom, int $id): void
    {
        $akun = $this->db->satu("SELECT id, password_hash FROM users WHERE `$kolom` = ?", [$id]);
        self::assertNotNull($akun);
        $this->aplikasi()->auth->masuk($akun['id'], $akun['password_hash']);
    }

    /** Tes yang mengunggah berkas menggantinya dengan folder sementara. */
    protected function folderUpload(): string
    {
        return '/folder-upload-tidak-dipakai';
    }

    /** Folder sementara untuk pratinjau import, dihapus setelah tes selesai. */
    protected function folderImport(): string
    {
        if ($this->import === '') {
            $this->import = sys_get_temp_dir() . '/uji-import-' . bin2hex(random_bytes(6));
            mkdir($this->import);
        }

        return $this->import;
    }

    protected function tearDown(): void
    {
        if ($this->import !== '') {
            array_map(unlink(...), glob($this->import . '/*') ?: []);
            rmdir($this->import);
        }
        parent::tearDown();
    }

    protected function berkasCsv(string $isi, string $nama = 'data.csv'): Berkas
    {
        $path = $this->folderImport() . '/unggahan-' . bin2hex(random_bytes(4));
        file_put_contents($path, $isi);

        return new Berkas($path, $nama, strlen($isi));
    }

    protected function aplikasi(): Aplikasi
    {
        // Objek baru setiap permintaan, seperti di PHP-FPM. Hanya sesi yang terbawa.
        $konfigurasi = self::konfigurasi()
            ->dengan('folder_upload', $this->folderUpload())
            ->dengan('folder_import', $this->folderImport())
            ->dengan('libur_ical_url', 'http://127.0.0.1:9/');

        return new Aplikasi((string) realpath(self::AKAR), $konfigurasi, $this->db, $this->sesi, $this->router);
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, Berkas> $berkas
     */
    private function kirim(string $metode, string $path, array $post = [], string $ip = '10.0.0.1', array $berkas = []): Response
    {
        [$path, $kueri] = explode('?', $path, 2) + [1 => ''];
        parse_str($kueri, $query);

        return $this->aplikasi()->tangani(new Request($metode, $path, $query, $post, $berkas, ['REMOTE_ADDR' => $ip]));
    }

    /** Login sebagai admin baru. */
    protected function sebagaiAdmin(): int
    {
        $id = $this->buat->akun('admin');
        $this->sebagai('id', $id);

        return $id;
    }

    /** Ikuti redirect setelah POST dan kembalikan isi halamannya. */
    protected function isiSetelah(Response $res): string
    {
        self::assertSame(303, $res->status, strip_tags($res->isi));

        return $this->get((string) $res->header('Location'))->isi;
    }

    protected static function assertAlih(string $tujuan, Response $res): void
    {
        self::assertSame(303, $res->status, strip_tags($res->isi));
        self::assertSame($tujuan, $res->header('Location'));
    }
}

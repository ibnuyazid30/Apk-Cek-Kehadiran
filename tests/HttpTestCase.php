<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Aplikasi;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;

/** Mengirim permintaan langsung ke aplikasi, tanpa server web. */
abstract class HttpTestCase extends DatabaseTestCase
{
    protected Session $sesi;

    protected Router $router;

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

    /** @param array<string, mixed> $post */
    protected function post(string $path, array $post = [], bool $denganToken = true, string $ip = '10.0.0.1'): Response
    {
        if ($denganToken) {
            $post['_token'] = $this->aplikasi()->csrf->token();
        }

        return $this->kirim('POST', $path, $post, $ip);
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

    protected function aplikasi(): Aplikasi
    {
        // Objek baru setiap permintaan, seperti di PHP-FPM. Hanya sesi yang terbawa.
        return new Aplikasi((string) realpath(self::AKAR), self::konfigurasi(), $this->db, $this->sesi, $this->router);
    }

    /** @param array<string, mixed> $post */
    private function kirim(string $metode, string $path, array $post = [], string $ip = '10.0.0.1'): Response
    {
        return $this->aplikasi()->tangani(new Request($metode, $path, [], $post, [], ['REMOTE_ADDR' => $ip]));
    }

    protected static function assertAlih(string $tujuan, Response $res): void
    {
        self::assertSame(303, $res->status, strip_tags($res->isi));
        self::assertSame($tujuan, $res->header('Location'));
    }
}

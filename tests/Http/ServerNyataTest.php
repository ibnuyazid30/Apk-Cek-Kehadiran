<?php

declare(strict_types=1);

namespace Tests\Http;

use Tests\DatabaseTestCase;
use Tests\Pabrik;

/** Uji menyeluruh lewat public/index.php dan perintah terminal, dengan server PHP sungguhan. */
final class ServerNyataTest extends DatabaseTestCase
{
    /** @var resource|null */
    private $server = null;

    private string $alamat = '';

    private string $cookie = '';

    /** Data harus benar-benar tersimpan supaya terlihat dari proses lain, jadi tanpa transaksi. */
    protected function setUp(): void
    {
        $this->db = self::sambungan();
        $this->buat = new Pabrik($this->db);
        self::pasangUlangSkema($this->db);
    }

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        self::pasangUlangSkema($this->db);
    }

    /** @return array<string, string> */
    private static function lingkungan(): array
    {
        $db = self::konfigurasi()->ambil('db');

        return [
            'APP_ENV' => 'production', 'APP_DEBUG' => 'true', 'APP_URL' => 'https://contoh.sch.id', 'BCRYPT_COST' => '4',
            'DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'], 'DB_NAME' => $db['nama'],
            'DB_USER' => $db['user'], 'DB_PASSWORD' => $db['password'],
        ] + getenv();
    }

    private function jalankanServer(array $ubah = []): void
    {
        $soket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($soket);
        $this->alamat = (string) stream_socket_get_name($soket, false);
        fclose($soket);

        $server = proc_open(
            [PHP_BINARY, '-S', $this->alamat, '-t', 'public', 'public/index.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipa,
            self::AKAR,
            $ubah + self::lingkungan(),
        );
        self::assertIsResource($server);
        $this->server = $server;
        for ($i = 0; $i < 100; $i++) {
            if (@fsockopen('127.0.0.1', (int) explode(':', $this->alamat)[1])) {
                return;
            }
            usleep(20_000);
        }
        self::fail('Server uji tidak bisa dijalankan.');
    }

    /**
     * @param array<string, string>|null $post
     * @return array{status: int, header: string, isi: string}
     */
    private function minta(string $path, ?array $post = null): array
    {
        $ch = curl_init("http://{$this->alamat}$path");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIE => $this->cookie,
            CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 10,
        ]);
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $jawaban = (string) curl_exec($ch);
        $batas = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $header = substr($jawaban, 0, $batas);
        if (preg_match_all('/^Set-Cookie: (kehadiran_sesi=[^;]+)/mi', $header, $m)) {
            $this->cookie = end($m[1]);
        }

        return ['status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'header' => $header, 'isi' => substr($jawaban, $batas)];
    }

    private function buatAdmin(string $password, string $username = 'admin'): array
    {
        $proses = proc_open(
            [PHP_BINARY, 'bin/buat-admin.php', $username, '--stdin'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipa,
            self::AKAR,
            self::lingkungan(),
        );
        self::assertIsResource($proses);
        fwrite($pipa[0], $password);
        fclose($pipa[0]);
        $keluaran = stream_get_contents($pipa[1]) . stream_get_contents($pipa[2]);

        return [proc_close($proses), $keluaran];
    }

    public function testAdminDibuatLewatTerminalLaluLoginLewatBrowser(): void
    {
        self::assertSame(1, $this->buatAdmin('pendek7')[0]);
        self::assertSame(1, $this->buatAdmin('admin1234')[0]);
        self::assertSame(1, $this->buatAdmin('kopi-hangat-7', '12345')[0]);
        [$kode, $keluaran] = $this->buatAdmin('kopi-hangat-7');
        self::assertSame(0, $kode, $keluaran);
        self::assertStringContainsString('berhasil dibuat', $keluaran);

        $this->jalankanServer();
        $form = $this->minta('/login');
        self::assertSame(200, $form['status']);
        self::assertMatchesRegularExpression('/^Set-Cookie: kehadiran_sesi=.*secure.*HttpOnly.*SameSite=Lax/mi', $form['header']);
        self::assertStringNotContainsStringIgnoringCase('X-Powered-By', $form['header']);
        self::assertSame(1, preg_match('/name="_token" value="([0-9a-f]{64})"/', $form['isi'], $m));

        $idLama = $this->cookie;
        $masuk = $this->minta('/login', ['_token' => $m[1], 'username' => 'admin', 'password' => 'kopi-hangat-7']);
        self::assertSame(303, $masuk['status']);
        self::assertNotSame($idLama, $this->cookie, 'ID sesi harus diganti saat login.');
        self::assertStringContainsString('Halo, Administrator', $this->minta('/')['isi']);

        self::assertSame(419, $this->minta('/logout', [])['status']);
        self::assertSame(200, $this->minta('/assets/css/app.css')['status']);
        self::assertSame(404, $this->minta('/../.env')['status']);
        self::assertSame(404, $this->minta('/composer.json')['status']);

        // Reset lewat terminal mengeluarkan sesi lama.
        [$kode, $keluaran] = $this->buatAdmin('teh-manis-99');
        self::assertSame(0, $kode, $keluaran);
        self::assertStringContainsString('berhasil di-reset', $keluaran);
        self::assertSame(303, $this->minta('/')['status']);
    }

    public function testDatabaseMatiMenampilkanHalamanAman(): void
    {
        $this->jalankanServer(['DB_PASSWORD' => 'salah-sekali']);
        $res = $this->minta('/login');
        self::assertSame(500, $res['status']);
        self::assertStringContainsString('Terjadi kesalahan', $res['isi']);
        self::assertStringNotContainsString('SQLSTATE', $res['isi']);
        self::assertStringContainsString('X-Frame-Options', $res['header']);
    }
}

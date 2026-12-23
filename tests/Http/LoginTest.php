<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Core\Waktu;
use Tests\HttpTestCase;
use Tests\Pabrik;

final class LoginTest extends HttpTestCase
{
    public function testLoginBerhasilDanSesiHanyaMenyimpanIdentitas(): void
    {
        $id = $this->buat->akun('admin', ['username' => 'kepala.tu']);
        self::assertAlih('/', $this->masuk(' Kepala.TU '));
        self::assertStringContainsString('Administrator', $this->get('/')->isi);

        self::assertSame($id, $this->sesi->ambil('user_id'));
        self::assertNull($this->sesi->ambil('peran'));
        self::assertSame(self::SEKARANG, $this->db->nilai('SELECT last_login_at FROM users WHERE id = ?', [$id]));
    }

    public function testBelumLoginDiarahkanKeLogin(): void
    {
        self::assertAlih('/login', $this->get('/'));
        self::assertSame(200, $this->get('/login')->status);
    }

    public function testYangSudahLoginTidakMelihatFormLogin(): void
    {
        $this->sebagai('id', $this->buat->akun('admin'));
        self::assertAlih('/', $this->get('/login'));
    }

    public function testPesanSamaUntukUsernameDanPasswordSalah(): void
    {
        $this->buat->akun('admin', ['username' => 'admin']);

        $this->masuk('admin', 'salah');
        $passwordSalah = $this->get('/login')->isi;
        $this->masuk('takada', 'salah');
        $usernameSalah = $this->get('/login')->isi;

        $pesan = 'Username atau password salah. Sisa percobaan: 4.';
        self::assertStringContainsString($pesan, $passwordSalah);
        self::assertStringContainsString($pesan, $usernameSalah);
    }

    public function testLimaKaliSalahTerkunciLimaMenit(): void
    {
        $this->buat->akun('admin', ['username' => 'admin']);
        for ($sisa = 4; $sisa >= 1; $sisa--) {
            $this->masuk('admin', 'salah');
            self::assertStringContainsString("Sisa percobaan: $sisa.", $this->get('/login')->isi);
        }
        $this->masuk('admin', 'salah');
        self::assertStringContainsString('dikunci selama 5 menit', $this->get('/login')->isi);

        // Password benar pun ditolak selama terkunci.
        Waktu::bekukan('2026-09-16 08:04:59');
        self::assertAlih('/login', $this->masuk('admin'));
        self::assertNull($this->sesi->ambil('user_id'));

        // Alamat IP lain dan username lain tidak ikut terkunci.
        $this->masuk('admin', 'salah', '10.0.0.2');
        self::assertStringContainsString('Sisa percobaan: 4.', $this->get('/login')->isi);

        Waktu::bekukan('2026-09-16 08:05:01');
        self::assertAlih('/', $this->masuk('admin'));
    }

    public function testUsernameYangTidakAdaJugaTerkunci(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->masuk('takada', 'salah');
        }
        self::assertStringContainsString('dikunci selama 5 menit', $this->get('/login')->isi);
    }

    public function testBerhasilMasukMengulangHitungan(): void
    {
        $this->buat->akun('admin', ['username' => 'admin']);
        for ($i = 0; $i < 4; $i++) {
            $this->masuk('admin', 'salah');
        }
        $this->masuk('admin');
        $this->post('/logout');
        $this->masuk('admin', 'salah');
        self::assertStringContainsString('Sisa percobaan: 4.', $this->get('/login')->isi);
    }

    public function testAkunAtauPemilikNonaktifTidakBisaMasuk(): void
    {
        $this->buat->akun('admin', ['username' => 'admin', 'aktif' => 0]);
        $guru = $this->buat->guru('Budi', ['username' => 'budi']);
        $this->db->perbarui('guru', $guru, ['status' => 'nonaktif']);

        foreach (['admin', 'budi'] as $username) {
            self::assertAlih('/login', $this->masuk($username));
            self::assertStringContainsString('Akun Anda tidak aktif', $this->get('/login')->isi);
        }
    }

    public function testDinonaktifkanSaatLoginLangsungKeluar(): void
    {
        $id = $this->buat->akun('admin');
        $this->sebagai('id', $id);
        self::assertSame(200, $this->get('/')->status);

        $this->db->perbarui('users', $id, ['aktif' => 0]);

        self::assertAlih('/login', $this->get('/'));
        self::assertNull($this->sesi->ambil('user_id'));
        self::assertStringContainsString('sudah tidak aktif', $this->get('/login')->isi);
    }

    public function testIsianKosongTidakMengurangiPercobaan(): void
    {
        $this->masuk('', '');
        $isi = $this->get('/login')->isi;
        self::assertStringContainsString('Username wajib diisi.', $isi);
        self::assertStringContainsString('Password wajib diisi.', $isi);
        self::assertSame(0, $this->db->nilai('SELECT COUNT(*) FROM login_gagal'));
    }

    public function testInputBukanTeksTidakMerusakHalaman(): void
    {
        self::assertAlih('/login', $this->post('/login', ['username' => ['a'], 'password' => ['b']]));
    }

    public function testKeluarHarusLewatPost(): void
    {
        $this->sebagai('id', $this->buat->akun('admin'));
        self::assertSame(405, $this->get('/logout')->status);
        self::assertAlih('/login', $this->post('/logout'));
        self::assertAlih('/login', $this->get('/'));
    }

    public function testUsernameDiEscape(): void
    {
        $this->masuk('"><script>x</script>', Pabrik::PASSWORD);
        self::assertStringNotContainsString('<script>x', $this->get('/login')->isi);
    }
}

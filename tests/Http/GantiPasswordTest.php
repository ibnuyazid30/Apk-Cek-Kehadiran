<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Core\Response;
use App\Core\Session;
use App\Models\Pengaturan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\HttpTestCase;
use Tests\Pabrik;

final class GantiPasswordTest extends HttpTestCase
{
    private const DEFAULT = 'guru-default';

    protected function setUp(): void
    {
        parent::setUp();
        (new Pengaturan($this->db))->simpan('password_default_guru', password_hash(self::DEFAULT, PASSWORD_BCRYPT, ['cost' => 4]));
    }

    private function ganti(string $lama, string $baru, ?string $konfirmasi = null): Response
    {
        return $this->post('/ganti-password', [
            'password_lama' => $lama, 'password_baru' => $baru, 'konfirmasi' => $konfirmasi ?? $baru,
        ]);
    }

    public function testPasswordDefaultWajibDigantiSebelumMembukaHalamanLain(): void
    {
        $this->buat->guru('Budi', [
            'username' => 'budi',
            'password_hash' => password_hash(self::DEFAULT, PASSWORD_BCRYPT, ['cost' => 4]),
            'wajib_ganti_password' => 1,
        ]);
        $this->masuk('budi', self::DEFAULT);

        self::assertAlih('/ganti-password', $this->get('/'));
        $halaman = $this->get('/ganti-password');
        self::assertSame(200, $halaman->status);
        self::assertStringContainsString('masih memakai password default', $halaman->isi);

        self::assertAlih('/', $this->ganti(self::DEFAULT, 'baru1'));
        $beranda = $this->get('/');
        self::assertSame(200, $beranda->status);
        self::assertStringContainsString('Password berhasil diganti.', $beranda->isi);
        self::assertSame(1, $this->db->nilai("SELECT COUNT(*) FROM audit_log WHERE aksi = 'ganti_password'"));

        $this->post('/logout');
        self::assertAlih('/', $this->masuk('budi', 'baru1'));
    }

    #[DataProvider('yangDitolak')]
    public function testMenolakIsianYangSalah(string $lama, string $baru, string $konfirmasi, string $pesan): void
    {
        $guru = $this->buat->guru();
        $this->sebagai('guru_id', $guru);
        $hash = $this->db->nilai('SELECT password_hash FROM users WHERE guru_id = ?', [$guru]);

        self::assertAlih('/ganti-password', $this->ganti($lama, $baru, $konfirmasi));
        self::assertStringContainsString($pesan, $this->get('/ganti-password')->isi);
        self::assertSame($hash, $this->db->nilai('SELECT password_hash FROM users WHERE guru_id = ?', [$guru]));
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function yangDitolak(): iterable
    {
        yield 'password lama salah' => ['bukan', 'baru1', 'baru1', 'Password lama salah.'];
        yield 'terlalu pendek' => [Pabrik::PASSWORD, 'abcd', 'abcd', 'minimal 5 karakter'];
        yield 'lebih dari 72 byte' => [Pabrik::PASSWORD, str_repeat('é', 37), str_repeat('é', 37), 'Maksimal 72 byte'];
        yield 'konfirmasi berbeda' => [Pabrik::PASSWORD, 'baru1', 'baru2', 'Konfirmasi tidak sama'];
        yield 'sama dengan default' => [Pabrik::PASSWORD, self::DEFAULT, self::DEFAULT, 'tidak boleh sama dengan password default'];
    }

    public function testTepat72ByteDiterima(): void
    {
        $this->sebagai('guru_id', $this->buat->guru());
        self::assertAlih('/', $this->ganti(Pabrik::PASSWORD, str_repeat('é', 36)));
    }

    public function testAdminMinimalDelapanKarakterDanTidakMudahDitebak(): void
    {
        $this->sebagai('id', $this->buat->akun('admin'));
        $this->ganti(Pabrik::PASSWORD, 'baru123');
        self::assertStringContainsString('minimal 8 karakter', $this->get('/ganti-password')->isi);
        $this->ganti(Pabrik::PASSWORD, 'admin12345');
        self::assertStringContainsString('mudah ditebak', $this->get('/ganti-password')->isi);
        self::assertAlih('/', $this->ganti(Pabrik::PASSWORD, 'kopi-hangat-7'));
    }

    public function testSesiDiPerangkatLainBerakhir(): void
    {
        $guru = $this->buat->guru();
        $this->sebagai('guru_id', $guru);
        $perangkatLain = $this->sesi;

        $this->sesi = new Session();
        $this->sebagai('guru_id', $guru);
        $this->ganti(Pabrik::PASSWORD, 'baru1');
        self::assertSame(200, $this->get('/')->status);

        $this->sesi = $perangkatLain;
        self::assertAlih('/login', $this->get('/'));
    }
}

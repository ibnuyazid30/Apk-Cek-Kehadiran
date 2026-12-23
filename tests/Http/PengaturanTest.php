<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Core\Berkas;
use App\Core\Response;
use App\Models\Pengaturan;
use Tests\HttpTestCase;

final class PengaturanTest extends HttpTestCase
{
    private string $folder = '';

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/uji-kehadiran-' . bin2hex(random_bytes(6));
        mkdir($this->folder);
        parent::setUp();
        $this->sebagaiAdmin();
    }

    protected function tearDown(): void
    {
        foreach ([...(glob($this->folder . '/logo/*') ?: []), ...(glob($this->folder . '/*.*') ?: [])] as $f) {
            unlink($f);
        }
        @rmdir($this->folder . '/logo');
        rmdir($this->folder);
        parent::tearDown();
    }

    protected function folderUpload(): string
    {
        return $this->folder;
    }

    /** @param array<string, string> $ubah @param array<string, Berkas> $berkas */
    private function simpan(array $ubah = [], array $berkas = []): Response
    {
        return $this->post('/admin/pengaturan', $ubah + [
            'kop_instansi' => "PEMERINTAH PROVINSI\r\nDINAS PENDIDIKAN", 'nama_sekolah' => 'SMA Uji', 'alamat_sekolah' => 'Jl. Contoh 1',
            'kepala_sekolah_nama' => 'Dra. Rina', 'kepala_sekolah_nip' => '', 'zona_waktu' => 'Asia/Makassar',
            'batas_hari_edit_guru' => '3', 'ambang_rajin' => '90', 'ambang_cukup' => '70', 'batas_alpa' => '3', 'batas_cabut' => '4',
        ], berkas: $berkas);
    }

    private function nilai(string $kunci): ?string
    {
        return (new Pengaturan($this->db))->ambil($kunci);
    }

    private function gambar(string $nama, string $isi): Berkas
    {
        file_put_contents("{$this->folder}/$nama", $isi);

        return new Berkas("{$this->folder}/$nama", $nama, strlen($isi));
    }

    private static function png(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(20, 20));

        return (string) ob_get_clean();
    }

    public function testMenyimpanDanLangsungBerlaku(): void
    {
        self::assertAlih('/admin/pengaturan', $this->simpan(['password_default_guru' => 'guru-baru']));
        self::assertSame("PEMERINTAH PROVINSI\nDINAS PENDIDIKAN", $this->nilai('kop_instansi'));
        self::assertTrue(password_verify('guru-baru', (string) $this->nilai('password_default_guru')));
        self::assertNull($this->nilai('password_default_sekretaris'));

        $isi = $this->get('/admin/pengaturan')->isi;
        self::assertStringContainsString('SMA Uji', $isi);
        self::assertSame('Asia/Makassar', date_default_timezone_get());
        self::assertSame('+08:00', $this->db->nilai('SELECT @@session.time_zone'));

        $audit = (string) $this->db->nilai("SELECT data_baru FROM audit_log WHERE tabel = 'pengaturan'");
        self::assertStringContainsString('SMA Uji', $audit);
        self::assertStringNotContainsString('guru-baru', $audit);
        self::assertStringNotContainsString('$2y$', $audit);

        // Kolom password yang dikosongkan tidak menghapus password lama.
        $this->simpan();
        self::assertTrue(password_verify('guru-baru', (string) $this->nilai('password_default_guru')));
    }

    public function testMenolakNilaiDiLuarRentang(): void
    {
        foreach ([
            'nama_sekolah' => '', 'batas_hari_edit_guru' => '61', 'ambang_cukup' => '90', 'batas_alpa' => '31', 'batas_cabut' => '101',
            'zona_waktu' => 'Europe/London', 'kepala_sekolah_nip' => '123', 'password_default_guru' => 'abcd', 'kop_instansi' => "a\nb\nc\nd",
        ] as $kolom => $salah) {
            $isi = $this->isiSetelah($this->simpan([$kolom => $salah]));
            self::assertSame(1, preg_match('/is-invalid" id="' . $kolom . '"/', $isi), "Kolom $kolom seharusnya ditandai salah.");
        }
        self::assertSame('Nama Sekolah', $this->nilai('nama_sekolah'));
    }

    public function testLogoDiperiksaDariIsinyaDanDiberiNamaAcak(): void
    {
        self::assertAlih('/admin/pengaturan', $this->simpan([], ['logo_sekolah' => $this->gambar('logo asli.png', self::png())]));
        $nama = (string) $this->nilai('logo_sekolah');
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.png$/', $nama);
        $res = $this->get('/admin/pengaturan/logo/logo_sekolah');
        self::assertSame([200, 'image/png', self::png()], [$res->status, $res->header('Content-Type'), $res->isi]);
        self::assertSame(404, $this->get('/admin/pengaturan/logo/logo_pemda')->status);
        self::assertSame(404, $this->get('/admin/pengaturan/logo/nama_sekolah')->status);

        foreach ([
            'PNG atau JPG' => $this->gambar('jahat.png', '<?php echo 1;'),
            'maksimal 1 MB' => $this->gambar('besar.png', self::png() . str_repeat('x', 1024 * 1024)),
        ] as $pesan => $berkas) {
            self::assertStringContainsString($pesan, $this->isiSetelah($this->simpan([], ['logo_sekolah' => $berkas])));
            self::assertSame($nama, $this->nilai('logo_sekolah'));
        }

        // Mengganti dan menghapus logo ikut membersihkan berkas lama.
        $this->simpan([], ['logo_sekolah' => $this->gambar('b.png', self::png())]);
        self::assertCount(1, glob($this->folder . '/logo/*') ?: []);
        $this->simpan(['hapus_logo_sekolah' => '1']);
        self::assertNull($this->nilai('logo_sekolah'));
        self::assertCount(0, glob($this->folder . '/logo/*') ?: []);
    }
}

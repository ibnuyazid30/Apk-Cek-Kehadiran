<?php

declare(strict_types=1);

namespace Tests\Http;

use Tests\HttpTestCase;

final class PergantianSemesterTest extends HttpTestCase
{
    private int $lama;

    private int $baru;

    private int $x1;

    private int $ani;

    private int $budi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lama = $this->buat->semester();
        $this->x1 = $this->buat->kelas($this->lama, '<b>X-1');
        $this->ani = $this->buat->siswa('Ani', $this->x1);
        $this->budi = $this->buat->siswa('<b>Budi', $this->x1);
        $this->baru = $this->buat->semester('draft', ['tahun_ajaran' => '2027/2028', 'tgl_mulai' => '2027-07-12', 'tgl_selesai' => '2027-12-17']);
        $this->sebagaiAdmin();
    }

    public function testAlurLewatHalaman(): void
    {
        $dasar = "/admin/semester/{$this->baru}";
        self::assertStringContainsString("$dasar/siapkan", $this->get('/admin/semester')->isi);
        $isi = $this->get("$dasar/siapkan")->isi;
        self::assertStringContainsString('<strong>2</strong> dari 2 siswa belum punya tujuan', $isi);
        self::assertStringContainsString('belum punya kelas', $isi);
        self::assertStringNotContainsString("$dasar/aktifkan", $isi);

        // Dropdown tujuan kosong; kelas baru dibuat dari halaman yang sama.
        $isi = $this->get("$dasar/kenaikan")->isi;
        self::assertStringContainsString('-- Pilih Kelas Tujuan --', $isi);
        self::assertDoesNotMatchRegularExpression('#<option value="([0-9]+|lulus)" selected>#', $isi);
        self::assertStringNotContainsString('<b>', $isi);

        $isi = $this->isiSetelah($this->post("$dasar/kenaikan", ['tujuan' => [$this->x1 => 'lulus'], 'nama' => 'XI-1', 'tingkat' => '']));
        self::assertStringContainsString('Belum tersimpan', $isi);
        self::assertStringContainsString('<option value="lulus" selected>', $isi, 'pilihan yang gagal disimpan tidak hilang');
        self::assertSame(0, $this->db->nilai('SELECT COUNT(*) FROM kenaikan_draft'));

        $this->post("$dasar/kenaikan", ['tujuan' => [$this->x1 => ''], 'nama' => 'XI-1', 'tingkat' => 'XI']);
        $xi = $this->db->nilai("SELECT id FROM kelas WHERE nama = 'XI-1'");
        self::assertAlih("$dasar/kenaikan", $this->post("$dasar/kenaikan", ['tujuan' => [$this->x1 => (string) $xi]]));

        $isi = $this->get("$dasar/kenaikan/{$this->x1}")->isi;
        self::assertStringContainsString('Ikuti pilihan kelas (XI-1)', $isi);
        self::assertStringNotContainsString('<b>', $isi);
        $this->post("$dasar/kenaikan/{$this->x1}", ['siswa' => [$this->budi => 'pindah']]);

        $isi = $this->get("$dasar/kenaikan/ringkasan")->isi;
        self::assertStringNotContainsString('<b>', $isi);
        self::assertStringContainsString('Proses kenaikan 2 siswa', $isi);
        self::assertAlih("$dasar/siapkan", $this->post("$dasar/kenaikan/proses"));

        self::assertStringContainsString("$dasar/aktifkan", $this->get("$dasar/siapkan")->isi);
        self::assertStringContainsString('Ganjil 2027/2028 sekarang menjadi semester aktif', $this->isiSetelah($this->post("$dasar/aktifkan")));
        self::assertSame('pindah', $this->db->nilai('SELECT status FROM siswa WHERE id = ?', [$this->budi]));

        // Setelah aktif, halaman persiapan tertutup.
        self::assertSame(404, $this->get("$dasar/siapkan")->status);
        self::assertSame(404, $this->get("$dasar/kenaikan")->status);
    }

    public function testAktivasiPaksaDitolak(): void
    {
        $this->buat->kelas($this->baru);
        $isi = $this->isiSetelah($this->post("/admin/semester/{$this->baru}/aktifkan"));
        self::assertStringContainsString('2 siswa belum punya tujuan', $isi);
        self::assertSame('draft', $this->db->nilai('SELECT status FROM semester WHERE id = ?', [$this->baru]));
        self::assertStringContainsString('Masih ada 2 siswa', $this->isiSetelah($this->post("/admin/semester/{$this->baru}/kenaikan/proses")));
    }

    public function testIsianAnehTidakMerusak(): void
    {
        $dasar = "/admin/semester/{$this->baru}";
        $this->post("$dasar/kenaikan", ['tujuan' => [$this->x1 => ['a'], 'x' => 'lulus', 999999 => 'lulus']]);
        $this->post("$dasar/kenaikan", ['tujuan' => 'lulus']);
        foreach (['kelas', 'kelas:0', 'lulus:1', 'hapus', "kelas:{$this->x1}"] as $n) {
            self::assertAlih("$dasar/kenaikan/{$this->x1}", $this->post("$dasar/kenaikan/{$this->x1}", ['siswa' => [$this->ani => $n]]));
        }
        $this->post("$dasar/salin", ['bagian' => [['x'], 'semua']]);
        self::assertSame(0, $this->db->nilai('SELECT COUNT(*) FROM kenaikan_draft WHERE tujuan IS NOT NULL'));
        self::assertSame(404, $this->get("$dasar/kenaikan/999999")->status);
    }

    public function testSalinLewatHalaman(): void
    {
        $genap = $this->buat->semester('draft', ['semester' => 'genap', 'tgl_mulai' => '2027-01-04', 'tgl_selesai' => '2027-06-18']);
        $isi = $this->isiSetelah($this->post("/admin/semester/$genap/salin", ['bagian' => ['kelas', 'anggota']]));
        self::assertStringContainsString('Tersalin: kelas dan wali kelas (1), anggota kelas (2).', $isi);
        self::assertStringContainsString('sudah terisi', $isi);
    }
}

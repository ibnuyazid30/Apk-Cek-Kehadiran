<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Core\Response;
use Tests\HttpTestCase;

final class ImportJadwalLiburTest extends HttpTestCase
{
    private function lokasi(Response $res): string
    {
        self::assertSame(303, $res->status, strip_tags($res->isi));

        return (string) $res->header('Location');
    }

    public function testAlurImportDanUnduhBarisGagal(): void
    {
        $admin = $this->sebagaiAdmin();
        $url = $this->lokasi($this->post('/admin/import', ['jenis' => 'mapel'], berkas: ['berkas' => $this->berkasCsv("kode;nama\nMTK;<b>Mat</b>\nA B;=HYPERLINK(1)")]));
        self::assertMatchesRegularExpression('#^/admin/import/[0-9a-f]{32}$#', $url);
        $isi = $this->get($url)->isi;
        self::assertStringContainsString('Proses 1 baris', $isi);
        self::assertStringNotContainsString('<b>Mat', $isi);
        self::assertSame(0, $this->db->nilai('SELECT COUNT(*) FROM mapel'));

        // Keadaan berubah setelah pratinjau: barisnya divalidasi ulang.
        $this->buat->mapel('MTK');
        $this->post("$url/proses");
        $this->post("$url/proses");
        self::assertSame(1, $this->db->nilai('SELECT COUNT(*) FROM import_log'));
        self::assertSame(1, $this->db->nilai('SELECT diperbarui FROM import_log'));
        self::assertStringContainsString('Hasil Import', $this->get($url)->isi);
        self::assertStringNotContainsString("$url/proses", $this->get($url)->isi);

        $gagal = $this->get("$url/gagal");
        self::assertSame('attachment; filename="import-mapel-gagal.csv"', $gagal->header('Content-Disposition'));
        self::assertStringContainsString("kode;nama;alasan\n\"A B\";'=HYPERLINK(1);", $gagal->isi);

        // Pratinjau hanya milik pengunggahnya, dan hilang setelah 24 jam.
        $this->sebagaiAdmin();
        self::assertSame(404, $this->get($url)->status);
        $this->sebagai('id', $admin);
        self::assertSame(200, $this->get($url)->status);
        self::assertSame(404, $this->get('/admin/import/' . str_repeat('0', 32))->status);
        self::assertSame(404, $this->get('/admin/import/..%2F..%2Fx')->status);
    }

    public function testFileSementaraDibersihkanSetelah24Jam(): void
    {
        $f = $this->folderImport();
        $kini = strtotime(self::SEKARANG);
        foreach (['lama' => 25, 'baru' => 23] as $nama => $jam) {
            file_put_contents("$f/$nama.json", '{}');
            touch("$f/$nama.json", $kini - $jam * 3600);
        }
        $this->sebagaiAdmin();
        $this->post('/admin/import', ['jenis' => 'mapel'], berkas: ['berkas' => $this->berkasCsv("kode;nama\nA;B")]);
        self::assertFileDoesNotExist("$f/lama.json");
        self::assertFileExists("$f/baru.json");
    }

    public function testUnggahanSalahKembaliKeFormulir(): void
    {
        $this->sebagaiAdmin();
        $isi = $this->isiSetelah($this->post('/admin/import', ['jenis' => 'guru'], berkas: ['berkas' => $this->berkasCsv('x', 'a.xlsx')]));
        self::assertStringContainsString('berakhiran .csv', $isi);
        self::assertStringContainsString('value="guru" selected', $isi);
        self::assertStringContainsString('Pilih berkas', $this->isiSetelah($this->post('/admin/import', ['jenis' => 'guru'])));
        self::assertStringContainsString('Aktif atau Draft', $this->isiSetelah($this->post('/admin/import', ['jenis' => 'kelas'], berkas: ['berkas' => $this->berkasCsv("nama;tingkat;wali_kelas\nA;X;")])));
        foreach (['guru', 'siswa', 'mapel', 'kelas'] as $j) {
            $t = $this->get("/admin/import/template/$j");
            self::assertSame(200, $t->status);
            self::assertStringStartsWith("\xEF\xBB\xBF", $t->isi);
        }
        self::assertSame(404, $this->get('/admin/import/template/rahasia')->status);
    }

    public function testTemplateBisaLangsungDiimpor(): void
    {
        $this->buat->passwordDefault();
        $semester = $this->buat->semester('draft');
        $this->sebagaiAdmin();
        foreach (['mapel' => 3, 'guru' => 2, 'kelas' => 2, 'siswa' => 2] as $j => $jumlah) {
            $url = $this->lokasi($this->post('/admin/import', ['jenis' => $j, 'semester' => (string) $semester], berkas: ['berkas' => $this->berkasCsv($this->get("/admin/import/template/$j")->isi)]));
            $this->post("$url/proses");
            self::assertSame($jumlah, $this->db->nilai('SELECT berhasil FROM import_log ORDER BY id DESC LIMIT 1'), $j);
        }
    }

    public function testJamPelajaran(): void
    {
        $s = $this->buat->semester();
        $this->sebagaiAdmin();
        $isi = $this->isiSetelah($this->post("/admin/jam-pelajaran/$s", ['hari_sekolah' => '6', 'jam' => [1 => [['mulai' => '07:00', 'selesai' => '06:00']], 'x' => 'y', 2 => 'z']]));
        self::assertStringContainsString('Senin jam ke-1: jam selesai harus setelah', $isi);
        self::assertStringContainsString('value="06:00"', $isi);
        $this->post("/admin/jam-pelajaran/$s", ['hari_sekolah' => '6', 'jam' => [1 => [['mulai' => '07:00', 'selesai' => '07:45']]]]);
        self::assertSame('07:45:00', $this->db->nilai('SELECT jam_selesai FROM jam_pelajaran'));
        self::assertSame(403, $this->post('/admin/jam-pelajaran/' . $this->buat->semesterArsip(), ['hari_sekolah' => '5'])->status);
    }

    public function testHakMengubahJadwal(): void
    {
        $s = $this->buat->semester();
        $wali = $this->buat->guru('Wali');
        $a = $this->buat->kelas($s, 'X-A', $wali);
        $b = $this->buat->kelas($s, 'X-B');
        $pengajar = $this->buat->guru('Pengajar');
        $this->buat->jadwal($b, $pengajar, 1, 1);
        $this->db->jalankan('INSERT INTO jam_pelajaran (semester_id, hari, jam_ke, jam_mulai, jam_selesai) VALUES (?, 1, 2, "09:00", "09:45")', [$s]);
        $lain = $this->buat->guru('Tanpa Jadwal');
        $sekretaris = $this->buat->sekretaris($a);
        $mapel = $this->buat->mapel('MTK');
        $this->db->sisipkan('guru_mapel', ['guru_id' => $lain, 'mapel_id' => $mapel]);
        $arsip = $this->buat->kelas($this->buat->semesterArsip(), 'Lama');
        $this->buat->jadwal($arsip, $lain);

        $simpan = function (int $kelas, string $nilai) use ($s): int {
            $versi = $this->db->nilai('SELECT jadwal_versi FROM kelas WHERE id = ?', [$kelas]);

            return $this->post("/jadwal-pelajaran/$kelas", ['versi' => (string) $versi, 'slot' => ['1-2' => $nilai]])->status;
        };
        $isi = fn (int $kelas): int => $this->db->nilai('SELECT COUNT(*) FROM jadwal WHERE kelas_id = ? AND jam_ke = 2', [$kelas]);

        foreach (['guru_id' => $wali, 'siswa_id' => $sekretaris] as $kolom => $id) {
            $this->sebagai($kolom, $id);
            self::assertSame(303, $simpan($a, "$mapel-$lain"));
            self::assertSame(1, $isi($a), $kolom);
            self::assertSame(303, $simpan($a, ''));
            self::assertSame(0, $isi($a), $kolom);
            self::assertSame(403, $simpan($b, "$mapel-$lain"), $kolom);
        }
        // Sekretaris hanya melihat kelasnya sendiri.
        self::assertStringNotContainsString('X-B', $this->get("/jadwal-pelajaran?kelas=$b")->isi);

        $this->sebagai('guru_id', $lain);
        self::assertSame(200, $this->get('/jadwal-pelajaran')->status);
        self::assertSame(403, $simpan($a, "$mapel-$lain"));

        // Guru Mapel: slot kosong boleh, tetapi hanya untuk dirinya.
        $this->sebagai('guru_id', $pengajar);
        $simpan($a, "$mapel-$lain");
        self::assertSame(0, $isi($a));
        $this->db->sisipkan('guru_mapel', ['guru_id' => $pengajar, 'mapel_id' => $mapel]);
        $simpan($a, "$mapel-$pengajar");
        self::assertSame(1, $isi($a));

        $this->sebagaiAdmin();
        self::assertSame(403, $simpan($arsip, ''));
        self::assertStringContainsString('Hanya baca', $this->get('/jadwal-pelajaran?semester=' . $this->db->nilai('SELECT semester_id FROM kelas WHERE id = ?', [$arsip]))->isi);
        self::assertSame(404, $this->post('/jadwal-pelajaran/99999999')->status);
    }

    public function testBukanSekretarisTidakBisaMembukaJadwal(): void
    {
        $siswa = $this->buat->sekretaris($this->buat->kelas($this->buat->semester()));
        $this->db->jalankan('DELETE FROM sekretaris_kelas');
        $this->sebagai('siswa_id', $siswa);
        self::assertSame(403, $this->get('/jadwal-pelajaran')->status);
    }

    public function testIsianJadwalDipulihkanSaatBentrokTetapiTidakSaatDataLama(): void
    {
        $s = $this->buat->semester();
        $guru = $this->buat->guru('Budi');
        $mapel = $this->buat->mapel('MTK');
        $this->db->sisipkan('guru_mapel', ['guru_id' => $guru, 'mapel_id' => $mapel]);
        $a = $this->buat->kelas($s, 'X-A');
        $this->buat->jadwal($this->buat->kelas($s, 'X-B'), $guru, 1, 1);
        $this->sebagaiAdmin();

        $kirim = fn (string $versi): string => $this->isiSetelah($this->post("/jadwal-pelajaran/$a", ['versi' => $versi, 'slot' => ['1-1' => "$mapel-$guru"]]));
        $isi = $kirim('1');
        self::assertStringContainsString('Senin jam ke-1: Budi sudah mengajar', $isi);
        self::assertStringContainsString("value=\"$mapel-$guru\" selected", $isi);
        $isi = $kirim('99');
        self::assertStringContainsString('diubah orang lain', $isi);
        self::assertStringNotContainsString("value=\"$mapel-$guru\" selected", $isi);
    }

    public function testAlurHariLibur(): void
    {
        $s = $this->buat->semester();
        $this->buat->sesi($this->buat->kelas($s), $this->buat->akun('admin'), tanggal: '2026-09-14');
        $this->sebagaiAdmin();

        self::assertStringContainsString('Tetap jadikan hari libur', $this->isiSetelah($this->post('/admin/hari-libur', ['tanggal' => '2026-09-14', 'keterangan' => 'Rapat'])));
        self::assertAlih('/admin/hari-libur?tahun=2026', $this->post('/admin/hari-libur', ['tanggal' => '2026-09-14', 'keterangan' => 'Rapat', 'yakin' => '1']));

        self::assertStringContainsString('tidak bisa diambil', $this->isiSetelah($this->post('/admin/hari-libur/nasional')));

        $url = $this->lokasi($this->post('/admin/hari-libur/csv', berkas: ['berkas' => $this->berkasCsv("tanggal;keterangan\n25/12/2026;Natal\n2026-11-10;Pahlawan")]));
        self::assertStringContainsString('Jumat, 25 Desember 2026', $this->get($url)->isi);
        $isi = $this->isiSetelah($this->post($url, ['pilih' => [1 => '1'], 'ket' => ['Pahlawan', '']]));
        self::assertStringContainsString('Keterangan wajib diisi', $isi);
        self::assertAlih('/admin/hari-libur', $this->post($url, ['pilih' => [1 => '1'], 'ket' => ['Pahlawan', 'Hari Natal']]));
        self::assertSame('Hari Natal', $this->db->nilai("SELECT keterangan FROM hari_libur WHERE tanggal = '2026-12-25'"));
        self::assertNull($this->db->nilai("SELECT id FROM hari_libur WHERE tanggal = '2026-11-10'"));
        self::assertAlih('/admin/hari-libur', $this->get($url));

        $id = $this->db->nilai("SELECT id FROM hari_libur WHERE tanggal = '2026-12-25'");
        $this->post("/admin/hari-libur/$id/hapus");
        self::assertSame(1, $this->db->nilai('SELECT COUNT(*) FROM hari_libur'));
    }
}

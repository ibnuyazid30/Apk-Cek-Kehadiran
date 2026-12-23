<?php

declare(strict_types=1);

namespace Tests\Http;

use Tests\HttpTestCase;

final class KelolaDataTest extends HttpTestCase
{
    public function testSemuaHalamanAdminTertutupUntukSelainAdmin(): void
    {
        $semester = $this->buat->semester();
        $guru = $this->buat->guru();
        $kelas = $this->buat->kelas($semester, 'X-1', $guru);
        $this->buat->jadwal($kelas, $guru);
        $sekretaris = $this->buat->sekretaris($kelas);

        $jumlah = 0;
        foreach (['guru_id' => $guru, 'siswa_id' => $sekretaris] as $kolom => $id) {
            $this->sebagai($kolom, $id);
            foreach ($this->router->semua() as $r) {
                if (!str_starts_with($r['pola'], '/admin')) {
                    continue;
                }
                $path = strtr($r['pola'], ['{id}' => '1', '{jenis}' => 'logo_sekolah', '{token}' => str_repeat('a', 32), '{semester}' => '1', '{kelas}' => '1']);
                $res = $r['metode'] === 'GET' ? $this->get($path) : $this->post($path);
                self::assertSame(403, $res->status, "{$r['metode']} $path");
                $jumlah++;
            }
        }
        self::assertGreaterThan(60, $jumlah);
    }

    public function testSemuaHalamanTampilDanDataDiEscape(): void
    {
        $x = '<script>alert(1)</script>';
        $this->buat->passwordDefault();
        $semester = $this->buat->semester();
        $guru = $this->buat->guru($x);
        $kelas = $this->buat->kelas($semester, '<script>alert(1)</script>', $guru);
        $siswa = $this->buat->siswa($x, $kelas);
        $mapel = $this->db->sisipkan('mapel', ['kode' => 'MTK', 'nama' => $x]);
        $this->sebagaiAdmin();

        foreach ([
            '/', '/admin/pengaturan', '/admin/guru', '/admin/guru?cari=' . urlencode($x), '/admin/guru/tambah', "/admin/guru/$guru",
            '/admin/mapel', '/admin/mapel/tambah', "/admin/mapel/$mapel", '/admin/semester', '/admin/semester/tambah', "/admin/semester/$semester",
            '/admin/kelas', '/admin/kelas/tambah', "/admin/kelas/$kelas", '/admin/siswa', '/admin/siswa?cari=' . urlencode($x), '/admin/siswa/tambah',
            "/admin/siswa/$siswa", '/admin/akun', '/admin/akun?cari=' . urlencode($x),
        ] as $path) {
            $res = $this->get($path);
            self::assertSame(200, $res->status, $path);
            self::assertStringNotContainsString('<script>alert', $res->isi, $path);
        }
        foreach (['guru', 'mapel', 'kelas', 'siswa', 'semester'] as $m) {
            self::assertSame(404, $this->get("/admin/$m/99999999")->status, $m);
        }
    }

    public function testHalamanTampilTanpaSemester(): void
    {
        $this->sebagaiAdmin();
        self::assertStringContainsString('belum ada semester', $this->get('/admin/kelas')->isi);
        self::assertAlih('/admin/semester', $this->get('/admin/kelas/tambah'));
        self::assertSame(200, $this->get('/admin/siswa')->status);
        self::assertSame(200, $this->get('/admin/siswa/tambah')->status);
        self::assertAlih('/admin/siswa?semester=', $this->post('/admin/siswa/tambah', ['nama' => 'Ani', 'jenis_kelamin' => 'P', 'nisn' => '0000000009', 'status' => 'aktif']));
        self::assertSame(1, $this->db->nilai("SELECT COUNT(*) FROM siswa WHERE nama = 'Ani'"));
    }

    public function testAlurGuruBaruSampaiMasuk(): void
    {
        $this->buat->passwordDefault();
        $mapel = $this->buat->mapel();
        $this->sebagaiAdmin();

        // Gagal: isian lama tetap ada di formulir.
        $isi = $this->isiSetelah($this->post('/admin/guru/tambah', ['nama' => 'Ibu Rina', 'nip' => '12', 'mapel_1' => (string) $mapel, 'status' => 'aktif']));
        self::assertStringContainsString('NIP harus 18 digit', $isi);
        self::assertStringContainsString('value="Ibu Rina"', $isi);
        self::assertStringContainsString("<option value=\"$mapel\" selected>", $isi);

        $res = $this->post('/admin/guru/tambah', ['nama' => 'Ibu Rina', 'mapel_1' => (string) $mapel, 'mapel_2' => '', 'status' => 'aktif']);
        self::assertAlih('/admin/guru', $res);
        self::assertStringContainsString('Username: iburina', $this->get('/admin/guru')->isi);

        $this->post('/logout');
        self::assertAlih('/', $this->masuk('iburina', 'default1'));
        self::assertAlih('/ganti-password', $this->get('/'));
    }

    public function testMenonaktifkanGuruLangsungMengeluarkannya(): void
    {
        $guru = $this->buat->guru('Budi', ['username' => 'budi']);
        $this->sebagai('guru_id', $guru);
        self::assertSame(200, $this->get('/')->status);
        $this->db->perbarui('guru', $guru, ['status' => 'nonaktif']);
        self::assertAlih('/login', $this->get('/'));
    }

    public function testFilterSiswa(): void
    {
        $semester = $this->buat->semester();
        $kelas = $this->buat->kelas($semester);
        $this->buat->siswa('Siswa Berkelas', $kelas);
        $tanpa = $this->buat->siswa('Siswa Lepas');
        $this->db->perbarui('siswa', $tanpa, ['nis' => '55']);
        $lulus = $this->buat->siswa('Siswa Lulus');
        $this->db->perbarui('siswa', $lulus, ['status' => 'lulus']);
        $arsip = $this->buat->semesterArsip();
        $kelasArsip = $this->buat->kelas($arsip);
        $this->db->sisipkan('anggota_kelas', ['semester_id' => $arsip, 'kelas_id' => $kelasArsip, 'siswa_id' => $lulus]);
        $this->sebagaiAdmin();

        $tampil = function (string $kueri): array {
            preg_match_all('/<td class="utama">([^<]*)</', $this->get('/admin/siswa' . $kueri)->isi, $m);

            return $m[1];
        };
        self::assertSame(['Siswa Berkelas', 'Siswa Lepas'], $tampil(''));
        self::assertSame(['Siswa Lulus'], $tampil('?status=lulus'));
        self::assertSame(['Siswa Lepas'], $tampil('?kelas=tanpa&status=aktif'));
        self::assertSame(['Siswa Berkelas'], $tampil("?kelas=$kelas&status="));
        self::assertSame(['Siswa Berkelas'], $tampil('?tanpa_nis=1&status=aktif'));
        self::assertSame(['Siswa Lepas'], $tampil('?cari=55'));
        self::assertSame([], $tampil('?cari=%25'));
        self::assertSame(['Siswa Lulus'], $tampil("?semester=$arsip"));

        self::assertSame(403, $this->get("/admin/siswa/$lulus?semester=$arsip")->status);
        self::assertSame(403, $this->get("/admin/kelas/$kelasArsip")->status);
        self::assertStringContainsString('Hanya baca', $this->get("/admin/siswa?semester=$arsip")->isi);
    }

    public function testManajemenAkun(): void
    {
        $this->buat->passwordDefault();
        $admin = $this->sebagaiAdmin();
        $guru = $this->buat->guru('Budi', ['username' => 'budi']);
        $akun = $this->db->nilai('SELECT id FROM users WHERE guru_id = ?', [$guru]);

        self::assertAlih('/admin/akun?tipe=guru', $this->post("/admin/akun/$akun/reset", ['kembali' => '/admin/akun?tipe=guru']));
        $b = $this->db->satu('SELECT password_hash, wajib_ganti_password FROM users WHERE id = ?', [$akun]);
        self::assertTrue(password_verify('default1', $b['password_hash']));
        self::assertSame(1, $b['wajib_ganti_password']);

        $this->post("/admin/akun/$akun/nonaktifkan");
        self::assertSame(0, $this->db->nilai('SELECT aktif FROM users WHERE id = ?', [$akun]));
        $this->post("/admin/akun/$akun/aktifkan");
        self::assertSame(1, $this->db->nilai('SELECT aktif FROM users WHERE id = ?', [$akun]));

        self::assertStringContainsString('tidak bisa di-reset', $this->isiSetelah($this->post("/admin/akun/$admin/reset")));
        self::assertStringContainsString('akun sendiri', $this->isiSetelah($this->post("/admin/akun/$admin/nonaktifkan")));
        self::assertSame(1, $this->db->nilai('SELECT aktif FROM users WHERE id = ?', [$admin]));

        // Alamat kembali dari luar aplikasi diabaikan.
        foreach (['https://jahat.example', '//jahat.example', '/admin/akunx', '/admin/akun@jahat.example'] as $jahat) {
            self::assertAlih('/admin/akun', $this->post("/admin/akun/$akun/aktifkan", ['kembali' => $jahat]));
        }
    }

    public function testDaftarAkunDuaPuluhLimaPerHalaman(): void
    {
        $this->sebagaiAdmin();
        for ($i = 0; $i < 30; $i++) {
            $this->buat->guru(sprintf('Guru %02d', $i));
        }
        $satu = $this->get('/admin/akun?tipe=guru')->isi;
        self::assertSame(25, substr_count($satu, '<td class="utama">'));
        self::assertStringContainsString('1–25 dari 30 data', $satu);
        self::assertStringContainsString('hal=2&amp;tipe=guru', $satu);
        self::assertSame(5, substr_count($this->get('/admin/akun?tipe=guru&hal=2')->isi, '<td class="utama">'));
        self::assertSame(5, substr_count($this->get('/admin/akun?tipe=guru&hal=999')->isi, '<td class="utama">'));
    }
}

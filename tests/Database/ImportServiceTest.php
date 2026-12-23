<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Models\Pengaturan;
use App\Services\AturanException;
use App\Services\AuditService;
use App\Services\Csv;
use App\Services\GuruService;
use App\Services\ImportService;
use App\Services\KelasService;
use App\Services\MapelService;
use App\Services\PasswordService;
use App\Services\SiswaService;
use Tests\DatabaseTestCase;

final class ImportServiceTest extends DatabaseTestCase
{
    private ImportService $import;

    private int $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buat->passwordDefault();
        $audit = new AuditService($this->db);
        $this->import = new ImportService(
            $this->db,
            new GuruService($this->db, new PasswordService($this->db, new Pengaturan($this->db), 4), $audit),
            new SiswaService($this->db, $audit),
            new MapelService($this->db, $audit),
            new KelasService($this->db, $audit),
            $audit,
        );
        $this->admin = $this->buat->akun('admin');
    }

    /**
     * Pratinjau harus sama persis dengan hasil prosesnya dan tidak menyimpan apa pun.
     *
     * @return list<array{string, string}> status dan alasan
     */
    private function jalankan(string $jenis, string $csv, ?int $semester = null): array
    {
        $baris = Csv::baca($csv, ImportService::JENIS[$jenis]['kolom']);
        $hitung = fn (): array => array_map(fn (string $t): int => $this->db->nilai("SELECT COUNT(*) FROM $t"), ['guru', 'users', 'mapel', 'kelas', 'siswa', 'anggota_kelas', 'audit_log']);
        $sebelum = $hitung();
        $pratinjau = $this->import->pratinjau($jenis, $semester, $baris);
        self::assertSame($sebelum, $hitung());
        $hasil = $this->import->proses($jenis, $semester, $baris, 'data.csv', $this->admin);
        self::assertSame($pratinjau, $hasil);

        return array_map(static fn (array $h): array => [$h['status'], $h['alasan']], $hasil);
    }

    private function wali(int $semester): array
    {
        return array_column($this->db->semua('SELECT k.nama, g.nama AS wali FROM kelas k LEFT JOIN guru g ON g.id = k.wali_kelas_id WHERE k.semester_id = ? ORDER BY k.nama', [$semester]), 'wali', 'nama');
    }

    public function testMapelBaruUpdateErrorDanRiwayat(): void
    {
        $this->buat->mapel('MTK');
        $hasil = $this->jalankan('mapel', "kode;nama\nmtk;Matematika\nIPA;Ilmu Alam\nA B;Salah\nipa;Ganda\nX;");
        self::assertSame(['update', 'baru', 'error', 'error', 'error'], array_column($hasil, 0));
        self::assertSame('Data yang sama sudah ada di baris 3.', $hasil[3][1]);
        self::assertSame(['IPA' => 'Ilmu Alam', 'MTK' => 'Matematika'], array_column($this->db->semua('SELECT kode, nama FROM mapel ORDER BY kode'), 'nama', 'kode'));
        $log = $this->db->satu('SELECT jenis, total_baris, berhasil, diperbarui, gagal FROM import_log');
        self::assertSame(['mapel', 5, 1, 1, 3], array_values($log ?? []));
    }

    public function testGuruDicocokkanLewatNipLaluUsername(): void
    {
        $this->buat->mapel('MTK');
        $this->buat->mapel('IPA');
        $nip = str_repeat('1', 18);
        $kepala = "nama,nip,email,username,kode_mapel_1,kode_mapel_2\n";
        self::assertSame(['baru', 'baru'], array_column($this->jalankan('guru', $kepala . "\"Budi, S.Pd.\",$nip,budi@contoh.id,,mtk,\nAni,,,ani,IPA,MTK"), 0));

        $hasil = $this->jalankan('guru', $kepala . "\"Budi, M.Pd.\",$nip,,,,\nAni Baru,,,ANI,MTK,\nAni Baru,,,,MTK,\nCici,,,,XX,\nDedi,1.98E+17,,,MTK,\nEka,,,,,");
        self::assertSame(['update', 'update', 'error', 'error', 'error', 'error'], array_column($hasil, 0));
        self::assertStringContainsString('Isi NIP atau username', $hasil[2][1]);
        self::assertStringContainsString('Kode mapel "XX" tidak ada', $hasil[3][1]);
        self::assertStringContainsString('format angka Excel', $hasil[4][1]);

        // Kolom kosong mempertahankan data lama.
        self::assertSame(
            ['Budi, M.Pd.', 'budi@contoh.id', 'budi'],
            array_values($this->db->satu('SELECT g.nama, g.email, u.username FROM guru g JOIN users u ON u.guru_id = g.id WHERE g.nip = ?', [$nip]) ?? []),
        );
        self::assertSame(1, $this->db->nilai("SELECT COUNT(*) FROM guru_mapel gm JOIN guru g ON g.id = gm.guru_id WHERE g.nama = 'Ani Baru'"));
    }

    public function testSiswaMasukKelasDanNomorAbsenDiurutkan(): void
    {
        $semester = $this->buat->semester();
        $kelas = $this->buat->kelas($semester, 'X-1');
        $kepala = "nama;jenis_kelamin;nis;nisn;kelas\n";
        $hasil = $this->jalankan('siswa', $kepala . "Zaki;L;10;0000000901;X-1\nani;perempuan;;0000000902;x-1\nBudi;L;;902;X-1\nCici;P;;0000000903;X-9\nDedi;L;10;0000000904;\nEka;;;0000000905;", $semester);
        self::assertSame(['baru', 'baru', 'error', 'error', 'error', 'error'], array_column($hasil, 0));
        self::assertStringContainsString('angka 0 di depan', $hasil[2][1]);
        self::assertStringContainsString('Kelas "X-9" tidak ada', $hasil[3][1]);
        self::assertStringContainsString('NIS sudah dipakai Zaki', $hasil[4][1]);
        $absen = fn (): array => array_column($this->db->semua('SELECT s.nama, a.no_absen FROM anggota_kelas a JOIN siswa s ON s.id = a.siswa_id WHERE a.kelas_id = ? ORDER BY a.no_absen', [$kelas]), 'no_absen', 'nama');
        self::assertSame(['ani' => 1, 'Zaki' => 2], $absen());

        // Pembaruan: kolom kosong mempertahankan NIS dan kelas, nomor absen ikut nama baru.
        self::assertSame([['update', '']], $this->jalankan('siswa', $kepala . 'Aaron;L;;0000000901;', $semester));
        self::assertSame(['Aaron' => 1, 'ani' => 2], $absen());
        self::assertSame('10', $this->db->nilai("SELECT nis FROM siswa WHERE nisn = '0000000901'"));
    }

    public function testSiswaNonaktifTidakDiaktifkanDiamDiam(): void
    {
        $semester = $this->buat->semester();
        $id = $this->buat->siswa('Lama');
        $this->db->perbarui('siswa', $id, ['status' => 'pindah']);
        $nisn = $this->db->nilai('SELECT nisn FROM siswa WHERE id = ?', [$id]);
        $hasil = $this->jalankan('siswa', "nama;jenis_kelamin;nis;nisn;kelas\nLama;P;;$nisn;", $semester);
        self::assertSame('error', $hasil[0][0]);
        self::assertStringContainsString('berstatus Pindah', $hasil[0][1]);
    }

    public function testPertukaranWaliDalamSatuBerkas(): void
    {
        $s = $this->buat->semester();
        $budi = $this->buat->guru('Budi', ['username' => 'budi']);
        $ani = $this->buat->guru('Ani', ['username' => 'ani']);
        $this->buat->guru('Cici', ['username' => 'cici']);
        $this->buat->kelas($s, 'X-1', $budi);
        $this->buat->kelas($s, 'X-2', $ani);
        $kepala = "nama;tingkat;wali_kelas\n";

        self::assertSame(['update', 'update'], array_column($this->jalankan('kelas', $kepala . "X-1;X;ani\nX-2;10;budi", $s), 0));
        self::assertSame(['X-1' => 'Ani', 'X-2' => 'Budi'], $this->wali($s));

        // Geser melingkar dengan kelas baru; kolom kosong mempertahankan wali lama.
        self::assertSame(['update', 'baru', 'update'], array_column($this->jalankan('kelas', $kepala . "X-1;X;cici\nX-3;X;ani\nX-2;XI;", $s), 0));
        self::assertSame(['X-1' => 'Cici', 'X-2' => 'Budi', 'X-3' => 'Ani'], $this->wali($s));
        self::assertSame('XI', $this->db->nilai("SELECT tingkat FROM kelas WHERE nama = 'X-2'"));
    }

    public function testBentrokWaliDitolakTanpaMerusakWaliLama(): void
    {
        $s = $this->buat->semester();
        foreach (['Budi' => 'X-1', 'Ani' => 'X-2', 'Cici' => 'X-3'] as $nama => $kelas) {
            $this->buat->kelas($s, $kelas, $this->buat->guru($nama, ['username' => strtolower($nama)]));
        }
        // X-1 meminta Ani, tetapi X-2 gagal melepasnya karena meminta Cici yang tetap di X-3.
        $hasil = $this->jalankan('kelas', "nama;tingkat;wali_kelas\nX-1;X;ani\nX-2;X;cici\nX-4;X;siapa\nX-3;SMA;budi", $s);
        self::assertSame(['error', 'error', 'error', 'error'], array_column($hasil, 0));
        self::assertStringContainsString('sudah menjadi wali kelas X-2', $hasil[0][1]);
        self::assertStringContainsString('sudah menjadi wali kelas X-3', $hasil[1][1]);
        self::assertStringContainsString('tidak ditemukan', $hasil[2][1]);
        self::assertSame(['X-1' => 'Budi', 'X-2' => 'Ani', 'X-3' => 'Cici'], $this->wali($s));
    }

    public function testSemesterTujuanHarusAktifAtauDraft(): void
    {
        foreach ([null, $this->buat->semesterArsip()] as $s) {
            try {
                $this->import->pratinjau('kelas', $s, [['no' => 2, 'data' => ['nama' => 'X-1', 'tingkat' => 'X', 'wali_kelas' => '']]]);
                self::fail('Seharusnya ditolak.');
            } catch (AturanException $e) {
                self::assertStringContainsString('Aktif atau Draft', $e->getMessage());
            }
        }
    }
}

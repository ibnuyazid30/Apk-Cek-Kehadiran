<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Services\AturanException;
use App\Services\AuditService;
use App\Services\SiswaService;
use App\Services\ValidasiException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

final class SiswaServiceTest extends DatabaseTestCase
{
    private const GENAP = ['semester' => 'genap', 'tgl_mulai' => '2027-01-04', 'tgl_selesai' => '2027-06-18'];

    private SiswaService $siswa;

    private int $semester;

    private int $kelas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siswa = new SiswaService($this->db, new AuditService($this->db));
        $this->semester = $this->buat->semester();
        $this->kelas = $this->buat->kelas($this->semester, 'X-1');
    }

    /** @param array<string, mixed> $ubah */
    private function isi(array $ubah = []): array
    {
        return $ubah + [
            'nama' => 'Dewi', 'jenis_kelamin' => 'P', 'nis' => '1001', 'nisn' => '0012345678', 'status' => 'aktif',
            'kelas_id' => $this->kelas, 'tgl_masuk' => '', 'tgl_keluar' => '',
        ];
    }

    /** Simpan ulang siswa dengan sebagian isian diubah, seperti dari formulir. */
    private function ubah(int $id, array $ubah, ?int $semester = null): void
    {
        $kini = $this->siswa->ambil($id, $semester ?? $this->semester);
        $this->siswa->simpan($id, $semester ?? $this->semester, $ubah + array_map(static fn (mixed $v): mixed => $v ?? '', array_diff_key($kini, ['kelas_id' => 0])) + ['kelas_id' => $kini['kelas_id']]);
    }

    /** @return array<string, mixed>|null */
    private function anggota(int $id, ?int $semester = null): ?array
    {
        return $this->db->satu('SELECT kelas_id, no_absen, tgl_masuk, tgl_keluar FROM anggota_kelas WHERE siswa_id = ? AND semester_id = ?', [$id, $semester ?? $this->semester]);
    }

    /** @param array<string, mixed> $ubah */
    #[DataProvider('isianSalah')]
    public function testMenolakIsianSalah(array $ubah, string $kolom): void
    {
        try {
            $this->siswa->simpan(null, $this->semester, $this->isi($ubah));
            self::fail('Seharusnya ditolak.');
        } catch (ValidasiException $e) {
            self::assertSame([$kolom], array_keys($e->galat));
        }
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function isianSalah(): iterable
    {
        yield 'nisn 9 digit' => [['nisn' => '123456789'], 'nisn'];
        yield 'nisn kosong' => [['nisn' => ''], 'nisn'];
        yield 'nis huruf' => [['nis' => '10A'], 'nis'];
        yield 'jenis kelamin' => [['jenis_kelamin' => ''], 'jenis_kelamin'];
        yield 'status' => [['status' => 'cuti'], 'status'];
        yield 'kelas semester lain' => [['kelas_id' => 999999], 'kelas_id'];
        yield 'masuk sebelum semester' => [['tgl_masuk' => '2026-07-12'], 'tgl_masuk'];
    }

    public function testNisnDanNisGandaMenyebutPemilikDanKelasnya(): void
    {
        $this->siswa->simpan(null, $this->semester, $this->isi());
        try {
            $this->siswa->simpan(null, $this->semester, $this->isi(['nama' => 'Lain']));
            self::fail('Seharusnya ditolak.');
        } catch (ValidasiException $e) {
            self::assertSame('NISN sudah dipakai Dewi (kelas X-1).', $e->galat['nisn']);
            self::assertSame('NIS sudah dipakai Dewi (kelas X-1).', $e->galat['nis']);
        }
    }

    public function testNomorAbsenMengikutiAbjadSetiapAnggotaBerubah(): void
    {
        $dewi = $this->siswa->simpan(null, $this->semester, $this->isi());
        $ani = $this->siswa->simpan(null, $this->semester, $this->isi(['nama' => 'ani', 'nis' => '', 'nisn' => '0000000001']));
        $zaki = $this->siswa->simpan(null, $this->semester, $this->isi(['nama' => 'Zaki', 'nis' => '', 'nisn' => '0000000002']));
        $nomor = fn (): array => array_map(fn (int $id): ?int => $this->anggota($id)['no_absen'], [$ani, $dewi, $zaki]);
        self::assertSame([1, 2, 3], $nomor());

        $this->ubah($ani, ['nama' => 'Yani']);
        self::assertSame([2, 1, 3], $nomor());

        $this->ubah($dewi, ['status' => 'pindah']);
        self::assertSame([1, null, 2], $nomor());
    }

    public function testTanggalMasukOtomatis(): void
    {
        $awal = $this->siswa->simpan(null, $this->semester, $this->isi());
        self::assertNull($this->anggota($awal)['tgl_masuk'], 'Kelas belum punya data: sejak awal semester.');

        $this->buat->sesi($this->kelas, $this->buat->akun('admin'), tanggal: '2026-09-14');
        $baru = $this->siswa->simpan(null, $this->semester, $this->isi(['nama' => 'Baru', 'nis' => '', 'nisn' => '0000000001']));
        self::assertSame('2026-09-16', $this->anggota($baru)['tgl_masuk'], 'Kelas sudah punya data: mulai hari ini.');

        $this->ubah($baru, ['tgl_masuk' => '2026-09-10']);
        self::assertSame('2026-09-10', $this->anggota($baru)['tgl_masuk']);
        $this->ubah($baru, ['tgl_masuk' => '2026-07-13']);
        self::assertNull($this->anggota($baru)['tgl_masuk'], 'Tanggal mulai semester sama dengan sejak awal.');
    }

    public function testPindahKelasMelepasSekretarisDanMematikanAkunnya(): void
    {
        $id = $this->buat->sekretaris($this->kelas);
        $this->buat->sesi($this->kelas, $this->buat->akun('admin'), tanggal: '2026-09-14');
        $tujuan = $this->buat->kelas($this->semester, 'X-2');

        $this->ubah($id, ['kelas_id' => $tujuan]);

        self::assertSame(['kelas_id' => $tujuan, 'no_absen' => 1, 'tgl_masuk' => '2026-09-16', 'tgl_keluar' => null], $this->anggota($id));
        self::assertSame(0, $this->db->nilai('SELECT COUNT(*) FROM sekretaris_kelas'));
        self::assertSame(0, $this->db->nilai('SELECT aktif FROM users WHERE siswa_id = ?', [$id]));
    }

    public function testMemindahkanKelasDiDraftTidakMenggangguSekretarisSemesterAktif(): void
    {
        $id = $this->buat->sekretaris($this->kelas);
        $draft = $this->buat->semester('draft', self::GENAP);
        $this->ubah($id, ['kelas_id' => $this->buat->kelas($draft, 'X-9')], $draft);

        self::assertSame($this->kelas, $this->anggota($id)['kelas_id']);
        self::assertSame(1, $this->db->nilai('SELECT aktif FROM users WHERE siswa_id = ?', [$id]));
    }

    public function testStatusKeluarMencatatHariTerakhirDanMelepasJabatan(): void
    {
        $id = $this->buat->sekretaris($this->kelas);
        $draft = $this->buat->semester('draft', self::GENAP);
        $this->ubah($id, ['kelas_id' => $this->buat->kelas($draft, 'X-9')], $draft);

        $this->ubah($id, ['status' => 'keluar']);

        self::assertSame('2026-09-16', $this->anggota($id)['tgl_keluar']);
        self::assertNull($this->anggota($id, $draft), 'Tidak ikut ke semester draft.');
        self::assertSame(0, $this->db->nilai('SELECT COUNT(*) FROM sekretaris_kelas'));
        self::assertSame(0, $this->db->nilai('SELECT aktif FROM users WHERE siswa_id = ?', [$id]));

        $this->ubah($id, ['tgl_keluar' => '2026-09-11']);
        self::assertSame('2026-09-11', $this->anggota($id)['tgl_keluar']);
        // Tanggal masuk digeser melewati tanggal keluar lama.
        $this->ubah($id, ['tgl_masuk' => '2026-09-14', 'tgl_keluar' => '2026-09-15']);
        self::assertSame('2026-09-15', $this->anggota($id)['tgl_keluar']);
        $this->ubah($id, ['status' => 'aktif']);
        self::assertNull($this->anggota($id)['tgl_keluar']);

        $this->expectException(ValidasiException::class);
        $this->ubah($id, ['status' => 'keluar', 'tgl_keluar' => '2027-01-01']);
    }

    public function testKelasTidakBisaDikosongkanBilaSudahTercatat(): void
    {
        $id = $this->siswa->simpan(null, $this->semester, $this->isi());
        $this->ubah($id, ['kelas_id' => null]);
        self::assertNull($this->anggota($id));

        $this->ubah($id, ['kelas_id' => $this->kelas]);
        $this->buat->sesi($this->kelas, $this->buat->akun('admin'));
        $this->expectExceptionMessage('sudah tercatat di kehadiran');
        $this->ubah($id, ['kelas_id' => null]);
    }

    public function testUsernameSekretarisMengikutiNisLaluNisn(): void
    {
        $id = $this->buat->sekretaris($this->kelas);
        $username = fn (): string => $this->db->nilai('SELECT username FROM users WHERE siswa_id = ?', [$id]);

        $this->ubah($id, ['nis' => '777']);
        self::assertSame('777', $username());
        $this->ubah($id, ['nis' => '', 'nisn' => '0099999999']);
        self::assertSame('0099999999', $username());

        // NIS yang kebetulan sama dengan username (NISN) sekretaris lain.
        $lain = $this->buat->sekretaris($this->kelas);
        $this->expectExceptionMessage('sudah menjadi username akun lain');
        $this->ubah($lain, ['nis' => '0099999999']);
    }

    public function testDataSemesterArsipTidakBisaDiubah(): void
    {
        $arsip = $this->buat->semesterArsip();
        $kelasArsip = $this->buat->kelas($arsip);
        $id = $this->buat->siswa(kelasId: $kelasArsip);
        $this->expectException(AturanException::class);
        $this->siswa->simpan($id, $arsip, $this->isi(['kelas_id' => null]));
    }

    public function testSiswaTanpaJejakDihapusPermanen(): void
    {
        $id = $this->siswa->simpan(null, $this->semester, $this->isi());
        self::assertSame(['nama' => 'Dewi', 'permanen' => true], $this->siswa->hapus($id));
        self::assertNull($this->db->nilai('SELECT id FROM siswa WHERE id = ?', [$id]));
    }

    public function testSiswaYangTercatatDiSemesterBerjalanTidakBisaDihapus(): void
    {
        // Hadir pun termasuk: ada sesi, tetapi tidak ada baris kehadiran.
        $id = $this->siswa->simpan(null, $this->semester, $this->isi());
        $this->buat->sesi($this->kelas, $this->buat->akun('admin'));
        $this->expectExceptionMessage('semester berjalan');
        $this->siswa->hapus($id);
    }

    public function testSiswaArsipBaruBisaDihapusSetelahPdfLengkapDanRekapnyaTetapAda(): void
    {
        $lama = $this->db->sisipkan('semester', ['tahun_ajaran' => '2025/2026', 'semester' => 'genap', 'tgl_mulai' => '2026-01-05', 'tgl_selesai' => '2026-02-27', 'status' => 'draft']);
        $kelasLama = $this->buat->kelas($lama);
        $id = $this->buat->siswa('Alumni', $kelasLama);
        $sesi = $this->buat->sesi($kelasLama, $this->buat->akun('admin'), tanggal: '2026-01-06');
        $this->db->sisipkan('kehadiran', ['sesi_id' => $sesi, 'siswa_id' => $id, 'status' => 'S']);
        $this->db->perbarui('semester', $lama, ['status' => 'arsip']);
        $this->db->sisipkan('anggota_kelas', ['semester_id' => $this->semester, 'kelas_id' => $this->kelas, 'siswa_id' => $id]);

        foreach (['', '2026-01', '2026-02'] as $bulan) {
            try {
                $this->siswa->hapus($id);
                self::fail('Seharusnya menunggu PDF lengkap.');
            } catch (AturanException $e) {
                self::assertStringContainsString('PDF rekap bulanan dan semesteran Genap 2025/2026', $e->getMessage());
            }
            $this->db->sisipkan('arsip_rekap', [
                'semester_id' => $lama, 'kelas_id' => $kelasLama, 'jenis' => $bulan === '' ? 'semesteran' : 'bulanan', 'bulan' => $bulan,
                'nama_file' => 'x.pdf', 'ukuran' => 1, 'sha256' => str_repeat('0', 64),
            ]);
        }

        self::assertSame(['nama' => 'Alumni', 'permanen' => false], $this->siswa->hapus($id));
        self::assertSame(1, $this->db->nilai('SELECT COUNT(*) FROM kehadiran WHERE siswa_id = ?', [$id]));
        self::assertNotNull($this->anggota($id, $lama));
        self::assertNull($this->anggota($id));

        try {
            $nisn = $this->db->nilai('SELECT nisn FROM siswa WHERE id = ?', [$id]);
            $this->siswa->simpan(null, $this->semester, $this->isi(['nisn' => $nisn]));
            self::fail('NISN siswa terhapus tidak boleh dipakai siswa baru.');
        } catch (ValidasiException $e) {
            self::assertStringContainsString('sudah dihapus', $e->galat['nisn']);
        }
        self::assertSame('Alumni', $this->siswa->pulihkan($id));
        self::assertSame('Alumni', $this->siswa->ambil($id, null)['nama']);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Models\Kelas;
use App\Services\AturanException;
use App\Services\AuditService;
use App\Services\KelasService;
use App\Services\SemesterService;
use App\Services\ValidasiException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

final class SemesterKelasServiceTest extends DatabaseTestCase
{
    private SemesterService $semester;

    private KelasService $kelas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semester = new SemesterService($this->db, new AuditService($this->db));
        $this->kelas = new KelasService($this->db, new AuditService($this->db));
    }

    private const GENAP = ['tahun_ajaran' => '2026/2027', 'semester' => 'genap', 'tgl_mulai' => '2027-01-04', 'tgl_selesai' => '2027-06-18'];

    /** @param array<string, string> $ubah */
    #[DataProvider('semesterSalah')]
    public function testMenolakSemesterYangSalah(array $ubah, string $kolom, string $pesan): void
    {
        $this->buat->semester(); // Ganjil 2026/2027, 13 Juli - 18 Desember 2026
        try {
            $this->semester->simpan(null, $ubah + self::GENAP);
            self::fail('Seharusnya ditolak.');
        } catch (ValidasiException $e) {
            self::assertStringContainsString($pesan, $e->galat[$kolom] ?? '(tidak ada galat untuk kolom ini)');
        }
    }

    /** @return iterable<string, array{array<string, string>, string, string}> */
    public static function semesterSalah(): iterable
    {
        yield 'tahun tidak berurutan' => [['tahun_ajaran' => '2026/2028'], 'tahun_ajaran', 'berurutan'];
        yield 'kombinasi sudah ada' => [['semester' => 'ganjil'], 'semester', 'Ganjil 2026/2027 sudah ada'];
        yield 'tumpang tindih satu hari' => [['tgl_mulai' => '2026-12-18'], 'tgl_selesai', 'tumpang tindih dengan Ganjil 2026/2027'];
        yield 'terbalik' => [['tgl_selesai' => '2027-01-03'], 'tgl_selesai', 'setelah tanggal mulai'];
        yield 'tanggal tidak ada' => [['tgl_mulai' => '2027-02-30'], 'tgl_mulai', 'tanggal yang benar'];
    }

    public function testSemesterAktifHanyaTanggalnyaDanHarusMencakupKehadiran(): void
    {
        $id = $this->buat->semester();
        $this->semester->simpan($id, ['tahun_ajaran' => '2030/2031', 'semester' => 'genap', 'tgl_mulai' => '2026-07-14', 'tgl_selesai' => '2026-12-19']);
        $s = $this->semester->ambil($id);
        self::assertSame(['2026/2027', 'ganjil', '2026-07-14'], [$s['tahun_ajaran'], $s['semester'], $s['tgl_mulai']]);

        $this->buat->sesi($this->buat->kelas($id), $this->buat->akun('admin'), tanggal: '2026-08-03');
        $this->expectExceptionMessage('Sudah ada data kehadiran dari 3 Agustus 2026');
        $this->semester->simpan($id, ['tahun_ajaran' => '', 'semester' => '', 'tgl_mulai' => '2026-08-04', 'tgl_selesai' => '2026-12-19']);
    }

    public function testSemesterArsipTidakBisaDiubahAtauDihapus(): void
    {
        $id = $this->buat->semesterArsip();
        foreach ([fn () => $this->semester->simpan($id, self::GENAP), fn () => $this->semester->hapus($id)] as $aksi) {
            try {
                $aksi();
                self::fail('Seharusnya ditolak.');
            } catch (AturanException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testMenghapusDraftIkutMenghapusKelasDanJadwalTetapiBukanSiswa(): void
    {
        $id = $this->buat->semester('draft');
        $kelas = $this->buat->kelas($id);
        $this->buat->jadwal($kelas, $this->buat->guru());
        $siswa = $this->buat->sekretaris($kelas);

        $this->semester->hapus($id);

        self::assertSame(0, $this->db->nilai('SELECT COUNT(*) FROM kelas'));
        self::assertSame(0, $this->db->nilai('SELECT COUNT(*) FROM jam_pelajaran'));
        self::assertSame($siswa, $this->db->nilai('SELECT id FROM siswa'));
    }

    public function testAturanKelas(): void
    {
        $semester = $this->buat->semester();
        $guru = $this->buat->guru('Wali');
        $id = $this->kelas->simpan(null, $semester, ['nama' => 'X-1', 'tingkat' => 'X', 'wali_kelas_id' => $guru]);
        // Menyimpan ulang kelas yang sama tidak bentrok dengan dirinya sendiri.
        $this->kelas->simpan($id, $semester, ['nama' => 'X-1', 'tingkat' => 'XI', 'wali_kelas_id' => $guru]);

        foreach ([
            'nama' => ['nama' => 'x-1', 'tingkat' => 'X', 'wali_kelas_id' => null],
            'tingkat' => ['nama' => 'X-2', 'tingkat' => 'XIII', 'wali_kelas_id' => null],
            'wali_kelas_id' => ['nama' => 'X-2', 'tingkat' => 'X', 'wali_kelas_id' => $guru],
        ] as $kolom => $isi) {
            try {
                $this->kelas->simpan(null, $semester, $isi);
                self::fail("Seharusnya ditolak: $kolom");
            } catch (ValidasiException $e) {
                self::assertSame([$kolom], array_keys($e->galat));
            }
        }

        // Nama dan wali yang sama boleh dipakai di semester lain.
        $draft = $this->buat->semester('draft', self::GENAP);
        $this->kelas->simpan(null, $draft, ['nama' => 'X-1', 'tingkat' => 'X', 'wali_kelas_id' => $guru]);

        $this->expectException(AturanException::class);
        $this->kelas->simpan(null, $this->buat->semesterArsip(), ['nama' => 'X-9', 'tingkat' => 'X', 'wali_kelas_id' => null]);
    }

    public function testKelasBerisiSiswaAtauKehadiranTidakBisaDihapus(): void
    {
        $semester = $this->buat->semester();
        $berisi = $this->buat->kelas($semester, 'X-1');
        $this->buat->siswa(kelasId: $berisi);
        $terisi = $this->buat->kelas($semester, 'X-2');
        $this->buat->sesi($terisi, $this->buat->akun('admin'));
        foreach ([$berisi => 'masih punya 1 siswa', $terisi => 'data kehadiran'] as $id => $pesan) {
            try {
                $this->kelas->hapus($id);
                self::fail('Seharusnya ditolak.');
            } catch (AturanException $e) {
                self::assertStringContainsString($pesan, $e->getMessage());
            }
        }
        $kosong = $this->buat->kelas($semester, 'X-3');
        $this->buat->jadwal($kosong, $this->buat->guru());
        self::assertSame('X-3', $this->kelas->hapus($kosong)['nama']);
    }

    public function testMenghapusKelasTujuanMembatalkanProsesKenaikan(): void
    {
        $lama = $this->buat->kelas($this->buat->semester());
        $draft = $this->buat->semester('draft', self::GENAP + ['kenaikan_diproses_at' => self::SEKARANG]);
        $tujuan = $this->buat->kelas($draft, 'XI-1');
        $this->db->sisipkan('kenaikan_draft', [
            'semester_baru_id' => $draft, 'siswa_id' => $this->buat->siswa(kelasId: $lama), 'kelas_asal_id' => $lama,
            'tujuan' => 'kelas', 'kelas_tujuan_id' => $tujuan,
        ]);

        $this->kelas->hapus($tujuan);

        self::assertNull($this->db->nilai('SELECT tujuan FROM kenaikan_draft'));
        self::assertNull($this->db->nilai('SELECT kenaikan_diproses_at FROM semester WHERE id = ?', [$draft]));
    }

    public function testKelasDiurutkanSecaraAlami(): void
    {
        $semester = $this->buat->semester();
        foreach (['X-10', 'X-2', 'X-1'] as $nama) {
            $this->buat->kelas($semester, $nama);
        }
        $this->kelas->simpan(null, $semester, ['nama' => 'A-IX', 'tingkat' => 'IX', 'wali_kelas_id' => null]);
        self::assertSame(['A-IX', 'X-1', 'X-2', 'X-10'], array_values((new Kelas($this->db))->pilihan($semester)));
    }
}

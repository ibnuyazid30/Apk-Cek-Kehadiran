<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Services\AturanException;
use App\Services\AuditService;
use App\Services\HariLiburService;
use App\Services\JamPelajaranService;
use App\Services\ValidasiException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

final class JamDanLiburTest extends DatabaseTestCase
{
    private JamPelajaranService $jam;

    private HariLiburService $libur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->jam = new JamPelajaranService($this->db, new AuditService($this->db));
        $this->libur = new HariLiburService($this->db, new AuditService($this->db));
    }

    /** @return list<array{mulai: string, selesai: string}> */
    private static function jam(string ...$rentang): array
    {
        return array_map(static fn (string $r): array => array_combine(['mulai', 'selesai'], explode('-', $r)), array_values($rentang));
    }

    public function testMenyimpanDanMengubahJam(): void
    {
        $s = $this->buat->semester();
        $this->jam->simpan($s, 6, [1 => self::jam('07:00-07:45', '07:45-08:30'), 6 => self::jam('08:00-08:30')]);
        self::assertSame(['07:45', '08:30'], array_values($this->jam->ambil($s)[1][1]));
        self::assertCount(1, $this->jam->ambil($s)[6]);

        // Kembali ke 5 hari: jam Sabtu ikut terhapus.
        $this->jam->simpan($s, 5, [1 => self::jam('07:15-08:00'), 6 => self::jam('08:00-08:30')]);
        self::assertSame([1 => self::jam('07:15-08:00')] + array_fill(1, 6, []), $this->jam->ambil($s));
        self::assertSame(5, $this->db->nilai('SELECT hari_sekolah FROM semester WHERE id = ?', [$s]));
    }

    /** @param list<array{mulai: string, selesai: string}> $senin */
    #[DataProvider('jamSalah')]
    public function testMenolakJamYangSalah(array $senin, string $kolom, string $pesan): void
    {
        $s = $this->buat->semester();
        try {
            $this->jam->simpan($s, 5, [1 => $senin]);
            self::fail('Seharusnya ditolak.');
        } catch (ValidasiException $e) {
            self::assertStringContainsString($pesan, $e->galat[$kolom] ?? '(tidak ada)');
        }
        self::assertSame([], $this->jam->ambil($s)[1]);
    }

    /** @return iterable<string, array{list<array{mulai: string, selesai: string}>, string, string}> */
    public static function jamSalah(): iterable
    {
        yield 'terbalik' => [self::jam('08:00-07:00'), 'jam_1_0', 'setelah jam mulai'];
        yield 'nol menit' => [self::jam('08:00-08:00'), 'jam_1_0', 'setelah jam mulai'];
        yield 'tumpang tindih' => [self::jam('07:00-07:45', '07:44-08:30'), 'jam_1_1', 'tumpang tindih dengan jam ke-1'];
        yield 'kosong' => [self::jam('07:00-'), 'jam_1_0', 'wajib diisi'];
        yield 'jam 24' => [self::jam('07:00-24:00'), 'jam_1_0', 'wajib diisi'];
        yield 'sebelas jam' => [array_fill(0, 11, ['mulai' => '07:00', 'selesai' => '08:00']), 'jam_1_0', 'maksimal 10'];
    }

    public function testJamYangDipakaiJadwalTidakBisaDihapusTetapiWaktunyaBisaDiubah(): void
    {
        $s = $this->buat->semester();
        $this->jam->simpan($s, 6, [6 => self::jam('07:00-07:45', '07:45-08:30')]);
        $this->buat->jadwal($this->buat->kelas($s), $this->buat->guru(), 6, 2);
        $this->jam->simpan($s, 6, [6 => self::jam('07:00-07:40', '07:40-08:20')]);
        foreach ([[6, self::jam('07:00-07:40')], [5, self::jam('07:00-07:40', '07:40-08:20')]] as [$hari, $sabtu]) {
            try {
                $this->jam->simpan($s, $hari, [6 => $sabtu]);
                self::fail('Seharusnya ditolak.');
            } catch (AturanException $e) {
                self::assertStringContainsString('Sabtu jam ke-2 tidak bisa dihapus karena dipakai di jadwal kelas X-1', $e->getMessage());
            }
        }
        self::assertCount(2, $this->jam->ambil($s)[6]);
    }

    public function testLimaHariDitolakBilaSabtuSudahAdaKehadiran(): void
    {
        $s = $this->buat->semester();
        $this->jam->simpan($s, 6, []);
        $this->buat->sesi($this->buat->kelas($s), $this->buat->akun('admin'), tanggal: '2026-09-12');
        $this->expectExceptionMessage('hari Sabtu');
        $this->jam->simpan($s, 5, []);
    }

    public function testJamArsipTidakBisaDiubah(): void
    {
        $this->expectException(AturanException::class);
        $this->jam->simpan($this->buat->semesterArsip(), 5, []);
    }

    public function testMenambahHariLibur(): void
    {
        $s = $this->buat->semester();
        $this->buat->semesterArsip();
        $this->buat->sesi($this->buat->kelas($s), $this->buat->akun('admin'), tanggal: '2026-09-14');
        $this->libur->tambah('2026-12-25', 'Natal', false);
        foreach ([
            ['2026-12-25', 'Lain', 'tanggal', 'Sudah terdaftar: Natal'],
            ['2026-03-02', 'Lama', 'tanggal', 'semester arsip'],
            ['2026-02-30', 'X', 'tanggal', 'tanggal yang benar'],
            ['2026-12-26', '', 'keterangan', 'wajib diisi'],
            ['2026-09-14', 'Mendadak', 'yakin', 'data kehadiran di 1 kelas'],
        ] as [$tgl, $ket, $kolom, $pesan]) {
            try {
                $this->libur->tambah($tgl, $ket, false);
                self::fail("Seharusnya ditolak: $tgl");
            } catch (ValidasiException $e) {
                self::assertStringContainsString($pesan, $e->galat[$kolom] ?? '(tidak ada)');
            }
        }
        $this->libur->tambah('2026-09-14', 'Mendadak', true);
        self::assertSame(2, $this->db->nilai('SELECT COUNT(*) FROM hari_libur'));
    }

    public function testHariLiburArsipTidakBisaDihapus(): void
    {
        $this->buat->semesterArsip();
        $arsip = $this->db->sisipkan('hari_libur', ['tanggal' => '2026-03-02', 'keterangan' => 'Lama']);
        $baru = $this->db->sisipkan('hari_libur', ['tanggal' => '2026-12-25', 'keterangan' => 'Natal']);
        self::assertSame('25 Desember 2026', $this->libur->hapus($baru));
        $this->expectExceptionMessage('semester arsip');
        $this->libur->hapus($arsip);
    }

    public function testCentangPratinjauDanPenyimpanannya(): void
    {
        $s = $this->buat->semester();
        $this->buat->semesterArsip();
        $this->buat->sesi($this->buat->kelas($s), $this->buat->akun('admin'), tanggal: '2026-09-14');
        $this->libur->tambah('2026-12-25', 'Natal', false);
        $u = static fn (string $t, bool $nasional = true): array => ['tanggal' => $t, 'keterangan' => 'K', 'nasional' => $nasional, 'belum_pasti' => false];
        $usulan = [$u('2026-03-02'), $u('2026-09-14'), $u('2026-10-05'), $u('2026-10-06', false), $u('2026-10-11'), $u('2026-12-25')];
        // Arsip, sudah ada kehadiran, libur nasional biasa, perayaan, Minggu, sudah terdaftar.
        self::assertSame([false, false, true, false, false, false], array_column($this->libur->pratinjau($usulan), 'centang'));

        self::assertSame(['tersimpan' => 2, 'dilewati' => 2], $this->libur->simpanPilihan($usulan, [0 => 'A', 2 => 'Diubah', 3 => 'P', 5 => 'Timpa', 99 => 'X']));
        self::assertSame(
            ['2026-10-05' => 'Diubah', '2026-10-06' => 'P', '2026-12-25' => 'Natal'],
            array_column($this->db->semua('SELECT tanggal, keterangan FROM hari_libur ORDER BY tanggal'), 'keterangan', 'tanggal'),
        );
        $this->expectExceptionMessage('Belum ada tanggal');
        $this->libur->simpanPilihan($usulan, []);
    }

    public function testCsvHariLibur(): void
    {
        $hasil = HariLiburService::dariCsv("tanggal;keterangan\n25/12/2026;Natal\n2026-08-17;Kemerdekaan\n1/6/2027;Pancasila");
        self::assertSame(['2026-08-17', '2026-12-25', '2027-06-01'], array_column($hasil, 'tanggal'));
        $this->expectExceptionMessage('Baris 2: tanggal "31/02/2026" tidak dikenali');
        HariLiburService::dariCsv("tanggal;keterangan\n31/02/2026;X");
    }
}

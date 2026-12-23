<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Core\Waktu;
use App\Models\Jadwal;
use App\Services\AturanException;
use App\Services\AuditService;
use App\Services\JadwalService;
use App\Services\ValidasiException;
use Tests\DatabaseTestCase;

/** Hari ini Rabu 16 September 2026; Senin depan 21 September. */
final class JadwalServiceTest extends DatabaseTestCase
{
    private const SENIN_DEPAN = '2026-09-21';

    private JadwalService $jadwal;

    private int $semester;

    private int $a;

    private int $b;

    private int $budi;

    private int $ani;

    private int $mtk;

    private string $mtkBudi;

    private string $mtkAni;

    protected function setUp(): void
    {
        parent::setUp();
        $this->jadwal = new JadwalService($this->db, new AuditService($this->db));
        $this->mtk = $this->buat->mapel('MTK');
        $this->budi = $this->buat->guru('Budi');
        $this->ani = $this->buat->guru('Ani');
        foreach ([$this->budi, $this->ani] as $g) {
            $this->db->sisipkan('guru_mapel', ['guru_id' => $g, 'mapel_id' => $this->mtk]);
        }
        $this->mtkBudi = "{$this->mtk}-{$this->budi}";
        $this->mtkAni = "{$this->mtk}-{$this->ani}";
        $this->pakaiSemester($this->buat->semester());
    }

    private function pakaiSemester(int $id): void
    {
        $this->semester = $id;
        foreach ([1, 2] as $jam) {
            $this->db->sisipkan('jam_pelajaran', ['semester_id' => $id, 'hari' => 1, 'jam_ke' => $jam, 'jam_mulai' => "0$jam:00", 'jam_selesai' => "0$jam:45"]);
        }
        $this->a = $this->buat->kelas($id, 'X-A');
        $this->b = $this->buat->kelas($id, 'X-B');
    }

    /** @param array<string, string> $isian */
    private function simpan(int $kelas, array $isian, ?int $guru = null): array
    {
        return $this->jadwal->simpan($kelas, $this->versi($kelas), $isian, $guru);
    }

    private function versi(int $kelas): int
    {
        return $this->db->nilai('SELECT jadwal_versi FROM kelas WHERE id = ?', [$kelas]);
    }

    /** @return list<array{int, string|null, string|null}> guru, berlaku mulai, berlaku sampai */
    private function baris(int $kelas, int $jam = 1): array
    {
        return array_map(array_values(...), $this->db->semua(
            'SELECT guru_id, berlaku_mulai, berlaku_sampai FROM jadwal WHERE kelas_id = ? AND jam_ke = ? ORDER BY berlaku_mulai',
            [$kelas, $jam],
        ));
    }

    /** Isi kehadiran per jam untuk jadwal yang berlaku pada sebuah Senin. */
    private function isiKehadiran(int $kelas, string $tanggal = '2026-09-14'): int
    {
        $id = (new Jadwal($this->db))->berlaku($kelas, $tanggal)['1-1']['id'];
        $this->buat->sesi($kelas, $this->buat->akun('admin'), $id, $tanggal);

        return $id;
    }

    /** @param array<string, string> $isian */
    private function assertDitolak(string $pesan, int $kelas, array $isian, ?int $guru = null): void
    {
        try {
            $this->simpan($kelas, $isian, $guru);
            self::fail("Seharusnya ditolak: $pesan");
        } catch (ValidasiException $e) {
            self::assertStringContainsString($pesan, $e->getMessage());
        }
    }

    public function testDraftLangsungBerlaku(): void
    {
        $this->pakaiSemester($this->buat->semester('draft', ['semester' => 'genap', 'tgl_mulai' => '2027-01-04', 'tgl_selesai' => '2027-06-18']));
        self::assertSame(['langsung' => 2, 'nanti' => 0, 'mulai' => null], $this->simpan($this->a, ['1-1' => $this->mtkBudi, '1-2' => $this->mtkBudi]));
        $this->simpan($this->a, ['1-1' => $this->mtkAni, '1-2' => '']);
        self::assertSame([[$this->ani, null, null]], $this->baris($this->a));
        self::assertSame([], $this->baris($this->a, 2));
    }

    public function testPerubahanBerlakuSeninDepanDanRekapLamaTidakBerubah(): void
    {
        $this->simpan($this->a, ['1-1' => $this->mtkBudi]);
        $lama = $this->isiKehadiran($this->a);

        self::assertSame(['langsung' => 0, 'nanti' => 1, 'mulai' => self::SENIN_DEPAN], $this->simpan($this->a, ['1-1' => $this->mtkAni]));

        self::assertSame([[$this->budi, null, '2026-09-20'], [$this->ani, self::SENIN_DEPAN, null]], $this->baris($this->a));
        $j = new Jadwal($this->db);
        self::assertSame('Budi', $j->berlaku($this->a, '2026-09-20')['1-1']['guru']);
        self::assertSame('Ani', $j->berlaku($this->a, self::SENIN_DEPAN)['1-1']['guru']);
        // Kehadiran lama tetap menunjuk jadwal guru yang lama.
        self::assertSame($this->budi, $this->db->nilai('SELECT j.guru_id FROM sesi_kehadiran s JOIN jadwal j ON j.id = s.jadwal_id WHERE j.id = ?', [$lama]));
    }

    public function testMengubahLagiDanMemilihKembaliIsiMingguIni(): void
    {
        $this->simpan($this->a, ['1-1' => $this->mtkBudi]);
        $this->isiKehadiran($this->a);
        $this->simpan($this->a, ['1-1' => $this->mtkAni]);
        $this->simpan($this->a, ['1-1' => '']);
        self::assertSame([[$this->budi, null, '2026-09-20']], $this->baris($this->a));
        $this->simpan($this->a, ['1-1' => $this->mtkAni]);
        $this->simpan($this->a, ['1-1' => $this->mtkBudi]);
        self::assertSame([[$this->budi, null, null]], $this->baris($this->a));
    }

    public function testSlotTanpaKehadiranLangsungBerubah(): void
    {
        $this->simpan($this->a, ['1-1' => $this->mtkBudi]);
        self::assertSame(1, $this->simpan($this->a, ['1-1' => $this->mtkAni])['langsung']);
        self::assertSame([[$this->ani, null, null]], $this->baris($this->a));
        $this->simpan($this->a, ['1-1' => '']);
        self::assertSame([], $this->baris($this->a));
    }

    public function testSlotBaruDiKelasYangSudahBerjalanTidakBerlakuMundur(): void
    {
        $this->simpan($this->a, ['1-1' => $this->mtkBudi]);
        $this->isiKehadiran($this->a, '2026-09-07');
        $this->simpan($this->a, ['1-2' => $this->mtkAni]);
        self::assertSame([[$this->ani, '2026-09-14', null]], $this->baris($this->a, 2));
    }

    public function testPadaHariSeninDanMingguTetapSeninBerikutnya(): void
    {
        $s = ['status' => 'aktif', 'tgl_mulai' => '2026-07-13', 'tgl_selesai' => '2026-12-18'];
        foreach (['2026-09-20 23:59' => '2026-09-21', '2026-09-21 00:00' => '2026-09-28', '2026-07-12 10:00' => null] as $kini => $harap) {
            Waktu::bekukan($kini);
            self::assertSame($harap, JadwalService::mulaiBerlaku($s), $kini);
        }
    }

    public function testTertutupBilaSeninDepanMelewatiAkhirSemester(): void
    {
        Waktu::bekukan('2026-12-14 08:00');
        $this->expectException(AturanException::class);
        $this->expectExceptionMessage('tidak bisa diubah lagi');
        $this->simpan($this->a, ['1-1' => $this->mtkBudi]);
    }

    public function testArsipTidakBisaDiubah(): void
    {
        $this->pakaiSemester($this->buat->semesterArsip());
        $this->expectExceptionMessage('arsip');
        $this->simpan($this->a, ['1-1' => $this->mtkBudi]);
    }

    public function testGuruBentrokDitolakDanTidakAdaYangTersimpan(): void
    {
        $this->simpan($this->a, ['1-1' => $this->mtkBudi]);
        $versi = $this->versi($this->b);
        $this->assertDitolak('Senin jam ke-1: Budi sudah mengajar Mapel MTK di kelas X-A', $this->b, ['1-1' => $this->mtkBudi, '1-2' => $this->mtkBudi]);
        self::assertSame([], $this->baris($this->b));
        self::assertSame([], $this->baris($this->b, 2));
        self::assertSame($versi, $this->versi($this->b));
        // Jam lain dan semester lain tidak bentrok.
        $this->simpan($this->b, ['1-2' => $this->mtkBudi]);
        $this->pakaiSemester($this->buat->semester('draft', ['semester' => 'genap', 'tgl_mulai' => '2027-01-04', 'tgl_selesai' => '2027-06-18']));
        $this->simpan($this->a, ['1-1' => $this->mtkBudi]);
        self::assertCount(1, $this->baris($this->a));
    }

    public function testBentrokMemperhatikanRentangTanggal(): void
    {
        $this->simpan($this->a, ['1-1' => $this->mtkBudi]);
        $this->isiKehadiran($this->a);
        $this->simpan($this->a, ['1-1' => $this->mtkAni]);

        // Ani baru bertugas di X-A mulai Senin depan, tetapi tetap bentrok karena jadwal X-B berlaku terus.
        $this->assertDitolak('Ani sudah mengajar', $this->b, ['1-1' => $this->mtkAni]);
        // Budi masih mengajar X-A sampai Minggu, jadi di X-B baru bisa mulai Senin depan.
        self::assertSame(1, $this->simpan($this->b, ['1-1' => $this->mtkBudi])['nanti']);
        self::assertSame([[$this->budi, self::SENIN_DEPAN, null]], $this->baris($this->b));
        // Pembatalan di X-A sekarang bentrok dengan X-B.
        $this->assertDitolak('X-B', $this->a, ['1-1' => $this->mtkBudi]);
    }

    public function testMenolakDataLamaDanPilihanYangTidakSah(): void
    {
        $versi = $this->versi($this->a);
        $this->simpan($this->a, ['1-1' => $this->mtkBudi]);
        try {
            $this->jadwal->simpan($this->a, $versi, ['1-1' => $this->mtkAni]);
            self::fail('Seharusnya ditolak.');
        } catch (AturanException $e) {
            self::assertStringContainsString('diubah orang lain', $e->getMessage());
        }

        $ipa = $this->buat->mapel('IPA');
        $this->assertDitolak('tidak lagi mengampu', $this->a, ['1-2' => "$ipa-{$this->budi}"]);
        $this->assertDitolak('Pilih dari daftar', $this->a, ['1-2' => "1' OR 1=1"]);
        $this->assertDitolak('sudah tidak ada', $this->a, ['2-1' => $this->mtkBudi]);
        $this->db->perbarui('guru', $this->ani, ['status' => 'nonaktif']);
        $this->assertDitolak('tidak aktif', $this->a, ['1-2' => $this->mtkAni]);
        // Slot yang tidak berubah tidak diperiksa ulang, dan versi hanya naik bila ada perubahan.
        $this->db->jalankan('DELETE FROM guru_mapel WHERE guru_id = ?', [$this->budi]);
        $versi = $this->versi($this->a);
        self::assertSame(0, $this->simpan($this->a, ['1-1' => $this->mtkBudi, '1-2' => ''])['langsung']);
        self::assertSame($versi, $this->versi($this->a));
    }

    public function testGuruMapelHanyaSlotKosongAtauMiliknya(): void
    {
        $this->simpan($this->a, ['1-1' => $this->mtkAni]);
        $this->assertDitolak('Guru Mapel hanya bisa', $this->a, ['1-1' => $this->mtkBudi], $this->budi);
        $this->assertDitolak('Guru Mapel hanya bisa', $this->a, ['1-1' => ''], $this->budi);
        $this->assertDitolak('Guru Mapel hanya bisa', $this->a, ['1-2' => $this->mtkAni], $this->budi);
        $this->simpan($this->a, ['1-2' => $this->mtkBudi], $this->budi);
        $this->simpan($this->a, ['1-2' => ''], $this->budi);
        self::assertSame([], $this->baris($this->a, 2));
    }

    public function testGuruMapelTidakMenggeserGuruYangMasihMengajarMingguIni(): void
    {
        // Ani mengajar sampai Minggu tanpa data kehadiran, lalu slotnya kosong.
        $this->db->sisipkan('jadwal', [
            'semester_id' => $this->semester, 'kelas_id' => $this->a, 'hari' => 1, 'jam_ke' => 1,
            'mapel_id' => $this->mtk, 'guru_id' => $this->ani, 'berlaku_sampai' => '2026-09-20',
        ]);
        $this->simpan($this->a, ['1-1' => $this->mtkBudi], $this->budi);
        self::assertSame([[$this->ani, null, '2026-09-20'], [$this->budi, self::SENIN_DEPAN, null]], $this->baris($this->a));
    }

    public function testPerubahanTercatatDiAuditLog(): void
    {
        $this->simpan($this->a, ['1-1' => $this->mtkBudi]);
        $log = $this->db->satu("SELECT record_id, data_lama, data_baru FROM audit_log WHERE aksi = 'ubah_jadwal'");
        self::assertSame($this->a, $log['record_id'] ?? null);
        self::assertSame(['1-1' => ''], json_decode($log['data_lama'], true));
        self::assertSame($this->mtkBudi, json_decode($log['data_baru'], true)['1-1']);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Services\AturanException;
use App\Services\AuditService;
use App\Services\SalinSemesterService;
use App\Services\SiswaService;
use Tests\DatabaseTestCase;

final class SalinSemesterTest extends DatabaseTestCase
{
    private const SEMUA = ['kelas', 'anggota', 'sekretaris', 'jam', 'jadwal'];

    private SalinSemesterService $salin;

    private int $asal;

    private int $genap;

    protected function setUp(): void
    {
        parent::setUp();
        $audit = new AuditService($this->db);
        $this->salin = new SalinSemesterService($this->db, new SiswaService($this->db, $audit), $audit);
        $this->asal = $this->buat->semester('aktif', ['hari_sekolah' => 6]);
        $this->genap = $this->buat->semester('draft', ['semester' => 'genap', 'tgl_mulai' => '2027-01-04', 'tgl_selesai' => '2027-06-18']);
    }

    private function tahunBaru(): int
    {
        return $this->buat->semester('draft', ['tahun_ajaran' => '2027/2028', 'tgl_mulai' => '2027-07-12', 'tgl_selesai' => '2027-12-17']);
    }

    /** Jadwal dengan guru yang benar-benar mengampu mapelnya. */
    private function jadwal(int $kelas, int $guru, int $hari = 3, int $jam = 1): int
    {
        $id = $this->buat->jadwal($kelas, $guru, $hari, $jam);
        $this->db->jalankan('INSERT INTO guru_mapel (guru_id, mapel_id) SELECT guru_id, mapel_id FROM jadwal WHERE id = ?', [$id]);

        return $id;
    }

    public function testMenyalinSemuaBagianDiTahunAjaranSama(): void
    {
        $wali = $this->buat->guru('Wali');
        $kelas = $this->buat->kelas($this->asal, 'X-1', $wali);
        $this->buat->siswa('Zaki', $kelas);
        $this->buat->siswa('Ani', $kelas);
        $this->buat->sekretaris($kelas);
        $this->jadwal($kelas, $wali);

        self::assertSame(['kelas' => 1, 'anggota' => 3, 'sekretaris' => 1, 'jam' => 1, 'jadwal' => 1], $this->salin->salin($this->genap, self::SEMUA));

        $baru = $this->db->satu('SELECT id, wali_kelas_id, jadwal_versi FROM kelas WHERE semester_id = ?', [$this->genap]);
        self::assertSame($wali, $baru['wali_kelas_id']);
        self::assertSame(2, $baru['jadwal_versi'], 'halaman jadwal yang sudah terbuka harus dimuat ulang');
        self::assertSame(['Ani', 'Sekretaris', 'Zaki'], array_column($this->db->semua(
            'SELECT s.nama FROM anggota_kelas a JOIN siswa s ON s.id = a.siswa_id WHERE a.kelas_id = ? ORDER BY a.no_absen',
            [$baru['id']],
        ), 'nama'));
        self::assertSame(6, $this->db->nilai('SELECT hari_sekolah FROM semester WHERE id = ?', [$this->genap]));
        self::assertSame(1, $this->db->nilai('SELECT COUNT(*) FROM kelas WHERE semester_id = ?', [$this->asal]), 'semester asal tidak berubah');
    }

    public function testHanyaDataAktifYangTersalin(): void
    {
        $pensiun = $this->buat->guru('Pensiun');
        $lepas = $this->buat->guru('Lepas Mapel');
        $budi = $this->buat->guru('Budi');
        $kelas = $this->buat->kelas($this->asal, 'X-1', $pensiun);
        $this->jadwal($kelas, $pensiun, 1, 1);
        $lama = $this->jadwal($kelas, $budi, 1, 2);
        $this->db->perbarui('jadwal', $lama, ['berlaku_sampai' => '2026-09-13']);
        $this->jadwal($kelas, $lepas, 1, 3);
        $this->db->jalankan('DELETE FROM guru_mapel WHERE guru_id = ?', [$lepas]);
        $benar = $this->jadwal($kelas, $budi, 1, 4);
        $this->db->perbarui('guru', $pensiun, ['status' => 'nonaktif']);

        $aktif = $this->buat->siswa('Aktif', $kelas);
        $pindah = $this->buat->siswa('Pindah', $kelas);
        $this->db->perbarui('siswa', $pindah, ['status' => 'pindah']);
        $dihapus = $this->buat->siswa('Dihapus', $kelas);
        $this->db->perbarui('siswa', $dihapus, ['dihapus_at' => '2026-09-01 00:00:00']);
        $mantan = $this->buat->sekretaris($kelas);
        $this->db->jalankan('UPDATE users SET aktif = 0 WHERE siswa_id = ?', [$mantan]);

        $hasil = $this->salin->salin($this->genap, self::SEMUA);

        self::assertSame(['kelas' => 1, 'anggota' => 2, 'sekretaris' => 0, 'jam' => 4, 'jadwal' => 1], $hasil);
        self::assertNull($this->db->nilai('SELECT wali_kelas_id FROM kelas WHERE semester_id = ?', [$this->genap]));
        self::assertEqualsCanonicalizing([$aktif, $mantan], array_column($this->db->semua('SELECT siswa_id FROM anggota_kelas WHERE semester_id = ?', [$this->genap]), 'siswa_id'));
        self::assertSame(
            $this->db->satu('SELECT mapel_id, guru_id, jam_ke FROM jadwal WHERE id = ?', [$benar]),
            $this->db->satu('SELECT mapel_id, guru_id, jam_ke FROM jadwal WHERE semester_id = ?', [$this->genap]),
        );
    }

    public function testBagianMembutuhkanBagianLain(): void
    {
        $kelas = $this->buat->kelas($this->asal);
        $this->buat->siswa('Ani', $kelas);
        foreach ([['anggota'], ['kelas', 'sekretaris'], ['kelas', 'jadwal'], ['jam', 'jadwal'], []] as $dipilih) {
            try {
                $this->salin->salin($this->genap, $dipilih);
                self::fail('Seharusnya ditolak: ' . implode(', ', $dipilih));
            } catch (AturanException) {
                self::assertSame(0, $this->db->nilai('SELECT COUNT(*) FROM kelas WHERE semester_id = ?', [$this->genap]));
            }
        }
        // Kelas yang sudah terisi memenuhi syarat anggota.
        $this->salin->salin($this->genap, ['kelas']);
        self::assertSame(['anggota' => 1], $this->salin->salin($this->genap, ['anggota']));
    }

    public function testBagianYangSudahTerisiDilewati(): void
    {
        $this->buat->kelas($this->asal, 'X-1');
        $this->buat->kelas($this->genap, 'Buatan Sendiri');
        self::assertSame([], $this->salin->salin($this->genap, ['kelas']));
        self::assertSame(['Buatan Sendiri'], array_column($this->db->semua('SELECT nama FROM kelas WHERE semester_id = ?', [$this->genap]), 'nama'));
        self::assertFalse($this->salin->pilihan($this->baris($this->asal), $this->baris($this->genap))['kelas']['bisa']);
    }

    public function testPilihanBawaanMengikutiTahunAjaran(): void
    {
        $kelas = $this->buat->kelas($this->asal);
        $this->buat->sekretaris($kelas);
        $this->jadwal($kelas, $this->buat->guru());
        $tercentang = fn (int $asal, int $tujuan): array => array_keys(array_filter(array_column($this->salin->pilihan($this->baris($asal), $this->baris($tujuan)), 'centang', 'label')));

        self::assertCount(5, $tercentang($this->asal, $this->genap));
        self::assertSame(['Jam pelajaran'], $tercentang($this->asal, $this->tahunBaru()));
    }

    public function testAnggotaTidakDisalinSaatGantiTahunAjaran(): void
    {
        $this->db->jalankan('DELETE FROM semester WHERE id = ?', [$this->genap]);
        $this->buat->siswa('Ani', $this->buat->kelas($this->asal));
        $this->expectException(AturanException::class);
        $this->expectExceptionMessage('Kenaikan Kelas');
        $this->salin->salin($this->tahunBaru(), ['kelas', 'anggota']);
    }

    public function testHanyaKeSemesterDraft(): void
    {
        $this->buat->semesterArsip();
        $this->expectException(AturanException::class);
        $this->salin->salin($this->asal, ['jam']);
    }

    /** @return array<string, mixed> */
    private function baris(int $id): array
    {
        return $this->db->satu('SELECT * FROM semester WHERE id = ?', [$id]) ?? [];
    }
}

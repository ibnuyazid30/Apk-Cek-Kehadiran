<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Services\AktivasiService;
use App\Services\AturanException;
use App\Services\AuditService;
use App\Services\KelasService;
use App\Services\KenaikanService;
use App\Services\SiswaService;
use App\Services\ValidasiException;
use Tests\DatabaseTestCase;

/** Uji wajib 11: kenaikan tidak menebak tujuan, dan aktivasi ditolak bila ada siswa tanpa tujuan. */
final class KenaikanAktivasiTest extends DatabaseTestCase
{
    private KenaikanService $kenaikan;

    private AktivasiService $aktivasi;

    private SiswaService $layananSiswa;

    private int $lama;

    private int $baru;

    private int $x1;

    private int $xi1;

    private int $xBaru;

    private int $ani;

    private int $budi;

    protected function setUp(): void
    {
        parent::setUp();
        $audit = new AuditService($this->db);
        $this->layananSiswa = new SiswaService($this->db, $audit);
        $this->kenaikan = new KenaikanService($this->db, $this->layananSiswa, $audit);
        $this->aktivasi = new AktivasiService($this->db, $this->kenaikan, $audit);
        $this->lama = $this->buat->semester();
        $this->baru = $this->buat->semester('draft', ['tahun_ajaran' => '2027/2028', 'tgl_mulai' => '2027-07-12', 'tgl_selesai' => '2027-12-17']);
        $this->x1 = $this->buat->kelas($this->lama, 'X-1');
        $this->xi1 = $this->buat->kelas($this->baru, 'XI-1');
        $this->db->perbarui('kelas', $this->xi1, ['tingkat' => 'XI']);
        $this->xBaru = $this->buat->kelas($this->baru, 'X-1');
        $this->ani = $this->buat->siswa('Ani', $this->x1);
        $this->budi = $this->buat->siswa('Budi', $this->x1);
    }

    private function belum(): int
    {
        return KenaikanService::tanpaTujuan($this->kenaikan->daftarSiswa($this->lama, $this->baru));
    }

    /** @param array<int, string> $pilihan */
    private function perSiswa(array $pilihan): void
    {
        $this->kenaikan->simpanPerSiswa($this->baru, $this->x1, $pilihan);
    }

    private function perKelas(string $tujuan): void
    {
        $this->kenaikan->simpanPerKelas($this->baru, [$this->x1 => $tujuan]);
    }

    private function kelasDi(int $semester, int $siswa): ?int
    {
        return $this->db->nilai('SELECT kelas_id FROM anggota_kelas WHERE semester_id = ? AND siswa_id = ?', [$semester, $siswa]);
    }

    private function statusSiswa(int $siswa): string
    {
        return $this->db->nilai('SELECT status FROM siswa WHERE id = ?', [$siswa]);
    }

    private function diproses(): bool
    {
        return $this->db->nilai('SELECT kenaikan_diproses_at FROM semester WHERE id = ?', [$this->baru]) !== null;
    }

    private function assertDitolak(string $pesan, callable $kerja): void
    {
        try {
            $kerja();
        } catch (AturanException $e) {
            self::assertStringContainsString($pesan, $e->getMessage());

            return;
        }
        self::fail("Seharusnya ditolak dengan pesan: $pesan");
    }

    public function testTujuanTidakPernahDitebak(): void
    {
        // Kelas tujuannya jelas ada (XI-1), tetapi tetap tidak dipilihkan.
        self::assertSame(2, $this->belum());
        self::assertSame([null, null], KenaikanService::tujuanKelas($this->kenaikan->daftarSiswa($this->lama, $this->baru)));
        $this->assertDitolak('2 siswa', fn () => $this->kenaikan->proses($this->baru));
        $this->assertDitolak('2 siswa belum punya tujuan', fn () => $this->aktivasi->aktifkan($this->baru));
        self::assertSame('aktif', $this->db->nilai('SELECT status FROM semester WHERE id = ?', [$this->lama]));
        self::assertNull($this->kelasDi($this->baru, $this->ani));
    }

    public function testAlurLengkapSampaiAktif(): void
    {
        $this->perKelas((string) $this->xi1);
        $this->perSiswa([$this->budi => 'lulus']);
        self::assertSame(0, $this->belum());
        $this->assertDitolak('belum diproses', fn () => $this->aktivasi->aktifkan($this->baru));

        self::assertSame(1, $this->kenaikan->proses($this->baru));
        self::assertSame($this->xi1, $this->kelasDi($this->baru, $this->ani));
        self::assertSame('aktif', $this->statusSiswa($this->budi), 'status baru berlaku saat aktivasi');

        self::assertSame('Ganjil 2027/2028', $this->aktivasi->aktifkan($this->baru));
        self::assertSame('lulus', $this->statusSiswa($this->budi));
        self::assertSame('aktif', $this->statusSiswa($this->ani));
        self::assertSame(['arsip', 'aktif'], array_column($this->db->semua('SELECT status FROM semester WHERE id IN (?, ?) ORDER BY id', [$this->lama, $this->baru]), 'status'));
        // Riwayat semester lama tetap utuh.
        self::assertSame($this->x1, $this->kelasDi($this->lama, $this->budi));
        self::assertNull($this->db->nilai('SELECT tgl_keluar FROM anggota_kelas WHERE semester_id = ? AND siswa_id = ?', [$this->lama, $this->budi]));
    }

    public function testPilihanSiswaMengalahkanPilihanKelas(): void
    {
        $this->perSiswa([$this->budi => "kelas:{$this->xBaru}"]);
        $this->perKelas((string) $this->xi1);
        $this->kenaikan->proses($this->baru);
        self::assertSame($this->xi1, $this->kelasDi($this->baru, $this->ani));
        self::assertSame($this->xBaru, $this->kelasDi($this->baru, $this->budi));

        $this->perSiswa([$this->budi => '']);
        $this->kenaikan->proses($this->baru);
        self::assertSame($this->xi1, $this->kelasDi($this->baru, $this->budi), 'kembali mengikuti kelas');
    }

    public function testTinggalKelasHarusDipilihkanKelasSetingkat(): void
    {
        $this->perKelas((string) $this->xi1);
        $this->perSiswa([$this->budi => 'tinggal']);
        self::assertSame(1, $this->belum());
        $this->assertDitolak('1 siswa', fn () => $this->kenaikan->proses($this->baru));

        try {
            $this->perSiswa([$this->budi => "tinggal:{$this->xi1}"]);
            self::fail('Tinggal Kelas di tingkat lain seharusnya ditolak.');
        } catch (ValidasiException $e) {
            self::assertArrayHasKey("siswa_{$this->budi}", $e->galat);
        }

        $this->perSiswa([$this->budi => "tinggal:{$this->xBaru}"]);
        $this->kenaikan->proses($this->baru);
        self::assertSame($this->xBaru, $this->kelasDi($this->baru, $this->budi));
    }

    public function testBelumDiputuskanMenahanProsesWalauKelasnyaSudahDipilih(): void
    {
        $this->perSiswa([$this->budi => 'belum']);
        $this->perKelas((string) $this->xi1);
        self::assertSame(1, $this->belum());
    }

    public function testMenghapusKelasTujuanTidakMembuatSiswaIkutPilihanKelas(): void
    {
        $this->perKelas((string) $this->xi1);
        $this->perSiswa([$this->budi => "tinggal:{$this->xBaru}"]);
        (new KelasService($this->db, new AuditService($this->db)))->hapus($this->xBaru);
        $this->perKelas((string) $this->xi1);
        self::assertSame(1, $this->belum(), 'Budi harus diputuskan lagi, bukan ikut naik ke XI-1');
    }

    public function testKelasDariSemesterLainDitolak(): void
    {
        $this->expectException(ValidasiException::class);
        $this->perKelas((string) $this->x1);
    }

    public function testPilihanBerubahHarusDiprosesUlang(): void
    {
        $this->perKelas((string) $this->xi1);
        $this->kenaikan->proses($this->baru);
        $this->perKelas((string) $this->xi1);
        self::assertTrue($this->diproses(), 'menyimpan tanpa perubahan tidak membatalkan proses');

        $this->perSiswa([$this->budi => 'keluar']);
        self::assertFalse($this->diproses());
        $this->assertDitolak('belum diproses', fn () => $this->aktivasi->aktifkan($this->baru));

        $this->kenaikan->proses($this->baru);
        self::assertNull($this->kelasDi($this->baru, $this->budi), 'hasil proses lama dibersihkan');
        $this->aktivasi->aktifkan($this->baru);
        self::assertSame('keluar', $this->statusSiswa($this->budi));
    }

    public function testSiswaBaruAtauPindahKelasSetelahProsesMenahanAktivasi(): void
    {
        $this->perKelas((string) $this->xi1);
        $this->kenaikan->proses($this->baru);
        $this->db->jalankan('UPDATE anggota_kelas SET kelas_id = ? WHERE siswa_id = ? AND semester_id = ?', [$this->buat->kelas($this->lama, 'X-2'), $this->ani, $this->lama]);
        self::assertSame(1, $this->belum());
        $this->assertDitolak('1 siswa belum punya tujuan', fn () => $this->aktivasi->aktifkan($this->baru));
    }

    public function testStatusYangSudahDiubahTidakDitimpaPilihanLama(): void
    {
        $this->perKelas('lulus');
        $this->kenaikan->proses($this->baru);
        $data = $this->layananSiswa->ambil($this->budi, $this->lama);
        $this->layananSiswa->simpan($this->budi, $this->lama, ['status' => 'pindah', 'nis' => '', 'tgl_masuk' => '', 'tgl_keluar' => ''] + $data);
        $this->aktivasi->aktifkan($this->baru);
        self::assertSame('pindah', $this->statusSiswa($this->budi));
        self::assertSame('lulus', $this->statusSiswa($this->ani));
    }

    public function testSiswaBaruDiSemesterDraftTidakTersentuhProses(): void
    {
        $murid = $this->buat->siswa('Murid Baru', $this->xBaru);
        $this->perKelas((string) $this->xi1);
        $this->kenaikan->proses($this->baru);
        $this->kenaikan->proses($this->baru);
        self::assertSame($this->xBaru, $this->kelasDi($this->baru, $murid));
        self::assertSame(3, $this->db->nilai('SELECT COUNT(*) FROM anggota_kelas WHERE semester_id = ?', [$this->baru]));
    }

    public function testAktivasiDiTahunAjaranSamaTanpaKenaikan(): void
    {
        $genap = $this->buat->semester('draft', ['semester' => 'genap', 'tgl_mulai' => '2027-01-04', 'tgl_selesai' => '2027-06-18']);
        $this->assertDitolak('belum punya kelas', fn () => $this->aktivasi->aktifkan($genap));
        // Tahun ajaran baru harus menunggu Genap.
        $this->perKelasDitolak();
        $this->assertDitolak('Genap 2026/2027 (Draft)', fn () => $this->aktivasi->aktifkan($this->baru));

        $this->buat->kelas($genap);
        $this->aktivasi->aktifkan($genap);
        self::assertSame('aktif', $this->db->nilai('SELECT status FROM semester WHERE id = ?', [$genap]));
    }

    private function perKelasDitolak(): void
    {
        $this->assertDitolak('semester aktif', fn () => $this->perKelas((string) $this->xi1));
    }

    public function testSemesterPertamaBisaLangsungAktif(): void
    {
        $this->db->jalankan('DELETE FROM anggota_kelas');
        $this->db->jalankan('DELETE FROM kelas WHERE semester_id = ?', [$this->baru]);
        $this->db->jalankan('DELETE FROM semester WHERE id = ?', [$this->baru]);
        $this->db->perbarui('semester', $this->lama, ['status' => 'draft']);
        self::assertSame('Ganjil 2026/2027', $this->aktivasi->aktifkan($this->lama));
    }

    public function testSemesterAktifTanpaSiswaTidakMembuatBuntu(): void
    {
        $this->db->jalankan('DELETE FROM anggota_kelas');
        $this->aktivasi->aktifkan($this->baru);
        self::assertSame('aktif', $this->db->nilai('SELECT status FROM semester WHERE id = ?', [$this->baru]));
    }

    public function testSekretarisLamaKehilanganAkunSaatGantiTahun(): void
    {
        $sekretaris = $this->buat->sekretaris($this->x1);
        $this->perKelas((string) $this->xi1);
        $this->kenaikan->proses($this->baru);
        self::assertSame(1, $this->db->nilai('SELECT aktif FROM users WHERE siswa_id = ?', [$sekretaris]));
        $this->aktivasi->aktifkan($this->baru);
        self::assertSame(0, $this->db->nilai('SELECT aktif FROM users WHERE siswa_id = ?', [$sekretaris]));
        self::assertSame(1, $this->db->nilai('SELECT COUNT(*) FROM sekretaris_kelas WHERE kelas_id = ?', [$this->x1]), 'riwayat jabatan tetap ada');
    }

    public function testSekretarisYangTersalinTetapAktif(): void
    {
        $genap = $this->buat->semester('draft', ['semester' => 'genap', 'tgl_mulai' => '2027-01-04', 'tgl_selesai' => '2027-06-18']);
        $kelas = $this->buat->kelas($genap);
        $sekretaris = $this->buat->sekretaris($kelas);
        $dicabut = $this->buat->sekretaris($kelas);
        $this->db->jalankan('UPDATE users SET aktif = 0 WHERE siswa_id = ?', [$dicabut]);
        $bukanAnggota = $this->buat->sekretaris($kelas);
        $this->db->jalankan('DELETE FROM anggota_kelas WHERE siswa_id = ?', [$bukanAnggota]);
        $this->aktivasi->aktifkan($genap);
        self::assertSame(0, $this->db->nilai('SELECT aktif FROM users WHERE siswa_id = ?', [$bukanAnggota]));
        self::assertSame(1, $this->db->nilai('SELECT aktif FROM users WHERE siswa_id = ?', [$sekretaris]));
        // Sekretaris yang bukan lagi anggota kelasnya ikut dilepas.
        self::assertSame([$sekretaris], array_column($this->db->semua('SELECT siswa_id FROM sekretaris_kelas WHERE kelas_id = ?', [$kelas]), 'siswa_id'));
    }

    /** Uji wajib 12: arsip tidak bisa diubah lewat layanan maupun langsung di database. */
    public function testSemesterLamaTerkunciSetelahAktivasi(): void
    {
        $sesi = $this->buat->sesi($this->x1, $this->buat->akun('admin'));
        $this->perKelas((string) $this->xi1);
        $this->kenaikan->proses($this->baru);
        $this->aktivasi->aktifkan($this->baru);

        $this->assertDitolak('arsip', fn () => $this->layananSiswa->simpan($this->ani, $this->lama, [
            'kelas_id' => $this->x1, 'nis' => '', 'tgl_masuk' => '', 'tgl_keluar' => '',
        ] + $this->layananSiswa->ambil($this->ani, $this->lama)));
        $this->assertDitolak('arsip', fn () => $this->aktivasi->aktifkan($this->lama));
        foreach ([
            ["UPDATE semester SET status = 'aktif' WHERE id = ?", $this->lama],
            ['DELETE FROM semester WHERE id = ?', $this->lama],
            ['UPDATE sesi_kehadiran SET diverifikasi_at = NOW() WHERE id = ?', $sesi],
            ['DELETE FROM sesi_kehadiran WHERE id = ?', $sesi],
            ["INSERT INTO kehadiran (sesi_id, siswa_id, status) VALUES (?, {$this->ani}, 'A')", $sesi],
        ] as [$sql, $id]) {
            try {
                $this->db->jalankan($sql, [$id]);
                self::fail("Seharusnya ditolak database: $sql");
            } catch (\PDOException $e) {
                self::assertSame('45000', $e->errorInfo[0] ?? '', $e->getMessage());
            }
        }
    }
}

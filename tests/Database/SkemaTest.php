<?php

declare(strict_types=1);

namespace Tests\Database;

use PDOException;
use Tests\DatabaseTestCase;

/** Pengaman terakhir di database: berlaku walaupun aplikasinya dilewati. */
final class SkemaTest extends DatabaseTestCase
{
    private function harusDitolak(string $potonganPesan, callable $kerja): void
    {
        try {
            $this->db->transaksi($kerja);
        } catch (PDOException $e) {
            self::assertStringContainsStringIgnoringCase($potonganPesan, $e->getMessage());

            return;
        }
        self::fail("Seharusnya ditolak dengan pesan '$potonganPesan'.");
    }

    public function testGuruMaksimalDuaMapel(): void
    {
        $guru = $this->buat->guru();
        foreach (['A', 'B'] as $kode) {
            $this->db->sisipkan('guru_mapel', ['guru_id' => $guru, 'mapel_id' => $this->buat->mapel($kode)]);
        }
        $ketiga = $this->buat->mapel('C');
        $this->harusDitolak('maksimal 2 mata pelajaran', fn () => $this->db->sisipkan('guru_mapel', ['guru_id' => $guru, 'mapel_id' => $ketiga]));
    }

    public function testHanyaSatuSemesterAktif(): void
    {
        $this->buat->semester('aktif');
        $lain = ['tahun_ajaran' => '2027/2028', 'tgl_mulai' => '2027-07-12', 'tgl_selesai' => '2027-12-17'];
        $this->harusDitolak('satu semester aktif', fn () => $this->buat->semester('aktif', $lain));

        $draft = $this->buat->semester('draft', $lain);
        $this->harusDitolak('satu semester aktif', fn () => $this->db->perbarui('semester', $draft, ['status' => 'aktif']));
    }

    public function testMaksimalTigaSekretarisPerKelas(): void
    {
        $kelas = $this->buat->kelas($this->buat->semester());
        for ($i = 0; $i < 3; $i++) {
            $this->buat->sekretaris($kelas);
        }
        $this->harusDitolak('maksimal 3 sekretaris', fn () => $this->buat->sekretaris($kelas));
    }

    public function testKehadiranSemesterArsipTerkunci(): void
    {
        $semester = $this->buat->semester();
        $kelas = $this->buat->kelas($semester);
        $siswa = $this->buat->siswa(kelasId: $kelas);
        $siswaLain = $this->buat->siswa('Lain', $kelas);
        $admin = $this->buat->akun('admin');
        $sesi = $this->buat->sesi($kelas, $admin);
        $hadir = $this->db->sisipkan('kehadiran', ['sesi_id' => $sesi, 'siswa_id' => $siswa, 'status' => 'S']);

        $this->db->perbarui('semester', $semester, ['status' => 'arsip']);

        $this->harusDitolak('arsip tidak bisa ditambah', fn () => $this->buat->sesi($kelas, $admin, tanggal: '2026-09-17'));
        $this->harusDitolak('arsip tidak bisa diubah', fn () => $this->db->perbarui('sesi_kehadiran', $sesi, ['versi' => 2]));
        $this->harusDitolak('arsip tidak bisa dihapus', fn () => $this->db->jalankan('DELETE FROM sesi_kehadiran WHERE id = ?', [$sesi]));
        $this->harusDitolak('arsip tidak bisa ditambah', fn () => $this->db->sisipkan('kehadiran', ['sesi_id' => $sesi, 'siswa_id' => $siswaLain, 'status' => 'I']));
        $this->harusDitolak('arsip tidak bisa diubah', fn () => $this->db->perbarui('kehadiran', $hadir, ['status' => 'A']));
        $this->harusDitolak('arsip tidak bisa dihapus', fn () => $this->db->jalankan('DELETE FROM kehadiran WHERE id = ?', [$hadir]));
        $this->harusDitolak('arsip tidak bisa diubah', fn () => $this->db->perbarui('semester', $semester, ['status' => 'aktif']));
        $this->harusDitolak('draft yang bisa dihapus', fn () => $this->db->jalankan('DELETE FROM semester WHERE id = ?', [$semester]));
    }

    public function testCabutHanyaUntukPerJam(): void
    {
        $kelas = $this->buat->kelas($this->buat->semester());
        $siswa = $this->buat->siswa(kelasId: $kelas);
        $admin = $this->buat->akun('admin');
        $harian = $this->buat->sesi($kelas, $admin);
        $jam = $this->buat->sesi($kelas, $admin, $this->buat->jadwal($kelas, $this->buat->guru()));

        $this->harusDitolak('Cabut hanya untuk', fn () => $this->db->sisipkan('kehadiran', ['sesi_id' => $harian, 'siswa_id' => $siswa, 'status' => 'C']));
        $sakit = $this->db->sisipkan('kehadiran', ['sesi_id' => $harian, 'siswa_id' => $siswa, 'status' => 'S']);
        $this->harusDitolak('Cabut hanya untuk', fn () => $this->db->perbarui('kehadiran', $sakit, ['status' => 'C']));

        $this->db->sisipkan('kehadiran', ['sesi_id' => $jam, 'siswa_id' => $siswa, 'status' => 'C']);
        self::assertSame(1, $this->db->nilai("SELECT COUNT(*) FROM kehadiran WHERE status = 'C'"));
    }

    public function testBatasanIsianDasar(): void
    {
        $this->harusDitolak('ck_guru_nip', fn () => $this->db->sisipkan('guru', ['nama' => 'A', 'nip' => '12345678901234567x']));
        $this->harusDitolak('ck_siswa_nisn', fn () => $this->db->sisipkan('siswa', ['nama' => 'A', 'jenis_kelamin' => 'L', 'nisn' => '12345']));
        $this->harusDitolak('ck_semester_tahun', fn () => $this->buat->semester('draft', ['tahun_ajaran' => '2026/2028']));
        $this->harusDitolak('ck_semester_tanggal', fn () => $this->buat->semester('draft', ['tgl_selesai' => '2026-07-01']));
        $this->harusDitolak('ck_users_username', fn () => $this->buat->akun('admin', ['username' => '12345']));
        $this->harusDitolak('ck_users_pemilik', fn () => $this->buat->akun('guru'));
    }

    public function testWaliHanyaSatuKelasPerSemester(): void
    {
        $semester = $this->buat->semester();
        $guru = $this->buat->guru();
        $this->buat->kelas($semester, 'X-1', $guru);
        $this->harusDitolak('uq_kelas_wali', fn () => $this->buat->kelas($semester, 'X-2', $guru));
    }

    public function testSesiTidakBisaMemakaiSemesterYangBukanMilikKelas(): void
    {
        $kelas = $this->buat->kelas($this->buat->semester());
        $lain = $this->buat->semester('draft', ['tahun_ajaran' => '2027/2028', 'tgl_mulai' => '2027-07-12', 'tgl_selesai' => '2027-12-17']);
        $admin = $this->buat->akun('admin');
        $this->harusDitolak('fk_sesi_kelas', fn () => $this->db->sisipkan('sesi_kehadiran', [
            'semester_id' => $lain, 'kelas_id' => $kelas, 'tanggal' => '2027-08-01', 'jenis' => 'harian',
            'diisi_oleh' => $admin, 'peran_pengisi' => 'admin',
        ]));
    }
}

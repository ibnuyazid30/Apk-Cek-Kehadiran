<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Services\PeranService;
use Tests\DatabaseTestCase;

final class PeranServiceTest extends DatabaseTestCase
{
    private PeranService $peran;

    protected function setUp(): void
    {
        parent::setUp();
        $this->peran = new PeranService($this->db);
    }

    public function testGuruBisaMerangkapWaliDanGuruMapel(): void
    {
        $semester = $this->buat->semester();
        $guru = $this->buat->guru();
        $kelas = $this->buat->kelas($semester, 'X-1', $guru);
        $this->buat->jadwal($this->buat->kelas($semester, 'X-2'), $guru);

        $p = $this->peran->untuk('guru', $guru, null);

        self::assertSame(['id' => $kelas, 'nama' => 'X-1'], $p->kelasWali);
        self::assertTrue($p->guruMapel);
        self::assertSame(['Wali Kelas X-1', 'Guru Mapel'], $p->label());
    }

    public function testPeranSemesterArsipHanyaMemberiAksesRekap(): void
    {
        $guru = $this->buat->guru();
        $this->buat->semester();
        $this->buat->kelas($this->buat->semesterArsip(), 'X-1', $guru);

        $p = $this->peran->untuk('guru', $guru, null);

        self::assertNull($p->kelasWali);
        self::assertFalse($p->guruMapel);
        self::assertTrue($p->punyaRiwayatMengajar);
    }

    public function testSemesterDraftBelumMemberiPeran(): void
    {
        $guru = $this->buat->guru();
        $kelas = $this->buat->kelas($this->buat->semester('draft'), 'X-1', $guru);
        $this->buat->jadwal($kelas, $guru);

        $p = $this->peran->untuk('guru', $guru, null);

        self::assertSame([], $p->label());
        self::assertFalse($p->punyaRiwayatMengajar);
    }

    public function testSekretarisHarusMasihAnggotaKelas(): void
    {
        $kelas = $this->buat->kelas($this->buat->semester());
        $siswa = $this->buat->sekretaris($kelas);
        self::assertSame($kelas, $this->peran->untuk('siswa', null, $siswa)->kelasSekretaris['id'] ?? null);

        $this->db->jalankan('UPDATE anggota_kelas SET tgl_keluar = ? WHERE siswa_id = ?', ['2026-09-15', $siswa]);
        self::assertNull($this->peran->untuk('siswa', null, $siswa)->kelasSekretaris);
    }
}

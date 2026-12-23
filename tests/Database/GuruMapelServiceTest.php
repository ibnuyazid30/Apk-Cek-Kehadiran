<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Models\Pengaturan;
use App\Services\AturanException;
use App\Services\AuditService;
use App\Services\GuruService;
use App\Services\MapelService;
use App\Services\PasswordService;
use App\Services\ValidasiException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

final class GuruMapelServiceTest extends DatabaseTestCase
{
    private GuruService $guru;

    private MapelService $mapel;

    private int $mtk;

    protected function setUp(): void
    {
        parent::setUp();
        $audit = new AuditService($this->db);
        $this->guru = new GuruService($this->db, new PasswordService($this->db, new Pengaturan($this->db), 4), $audit);
        $this->mapel = new MapelService($this->db, $audit);
        $this->mtk = $this->buat->mapel('MTK');
    }

    /** @param array<string, mixed> $ubah */
    private function isi(array $ubah = []): array
    {
        return $ubah + ['nama' => 'Budi Santoso, S.Pd.', 'nip' => '', 'email' => '', 'username' => '', 'status' => 'aktif', 'mapel' => [$this->mtk]];
    }

    public function testMenambahGuruMembuatAkunDenganPasswordDefault(): void
    {
        $this->buat->passwordDefault();
        $hasil = $this->guru->simpan(null, $this->isi());

        self::assertSame('budisantoso', $hasil['username']);
        $akun = $this->db->satu('SELECT * FROM users WHERE guru_id = ?', [$hasil['id']]);
        self::assertTrue(password_verify('default1', $akun['password_hash']));
        self::assertSame(1, $akun['wajib_ganti_password']);
        self::assertSame('budisantoso2', $this->guru->simpan(null, $this->isi())['username']);
        self::assertStringNotContainsString('password', (string) $this->db->nilai("SELECT data_baru FROM audit_log WHERE tabel = 'guru' LIMIT 1"));
    }

    public function testDitolakBilaPasswordDefaultBelumDiatur(): void
    {
        $this->expectException(AturanException::class);
        $this->expectExceptionMessage('Password Default Guru belum diatur');
        $this->guru->simpan(null, $this->isi());
    }

    #[DataProvider('namaUsername')]
    public function testUsernameDariNama(string $nama, string $username): void
    {
        self::assertSame($username, $this->guru->usernameDariNama($nama));
    }

    /** @return iterable<array{string, string}> */
    public static function namaUsername(): iterable
    {
        yield ['Siti Nur\'aini, M.Pd.', 'sitinuraini'];
        yield ['José Ñandú', 'josenandu'];
        yield ['Al', 'gurual'];
        yield ['123', 'guru123'];
        yield [str_repeat('Panjang ', 12), substr(str_repeat('panjang', 12), 0, 45)];
    }

    /** @param array<string, mixed> $ubah */
    #[DataProvider('isianSalah')]
    public function testMenolakIsianSalah(array $ubah, string $kolom): void
    {
        $this->buat->passwordDefault();
        try {
            $this->guru->simpan(null, $this->isi($ubah));
            self::fail('Seharusnya ditolak.');
        } catch (ValidasiException $e) {
            self::assertSame([$kolom], array_keys($e->galat));
        }
        self::assertSame(0, $this->db->nilai('SELECT COUNT(*) FROM guru'));
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function isianSalah(): iterable
    {
        yield 'nama kosong' => [['nama' => '', 'username' => 'abc'], 'nama'];
        yield 'nip 17 digit' => [['nip' => str_repeat('1', 17)], 'nip'];
        yield 'email' => [['email' => 'bukan email'], 'email'];
        yield 'username huruf besar' => [['username' => 'Budi'], 'username'];
        yield 'username tanpa huruf' => [['username' => '12345'], 'username'];
        yield 'tanpa mapel' => [['mapel' => []], 'mapel_1'];
        yield 'mapel tidak ada' => [['mapel' => [999999]], 'mapel_1'];
        yield 'tiga mapel' => [['mapel' => [1, 2, 3]], 'mapel_1'];
    }

    public function testNipHarusUnikDanMenyebutPemiliknya(): void
    {
        $this->buat->passwordDefault();
        $nip = str_repeat('1', 18);
        $this->guru->simpan(null, $this->isi(['nip' => $nip]));
        $this->expectExceptionMessage('NIP sudah dipakai Budi Santoso, S.Pd.');
        $this->guru->simpan(null, $this->isi(['nama' => 'Lain', 'nip' => $nip]));
    }

    public function testMelepasMapelYangDipakaiJadwalDiperbolehkanDenganPeringatan(): void
    {
        $guru = $this->buat->guru();
        $this->buat->jadwal($this->buat->kelas($this->buat->semester()), $guru);
        $dipakai = $this->db->nilai('SELECT mapel_id FROM jadwal');
        $this->db->sisipkan('guru_mapel', ['guru_id' => $guru, 'mapel_id' => $dipakai]);
        $this->db->sisipkan('guru_mapel', ['guru_id' => $guru, 'mapel_id' => $this->buat->mapel('X')]);

        $username = $this->guru->ambil($guru)['username'];
        $hasil = $this->guru->simpan($guru, $this->isi(['username' => $username]));

        self::assertSame([$this->mtk], $this->guru->ambil($guru)['mapel']);
        self::assertCount(1, $hasil['peringatan']);
        self::assertStringContainsString('Ganjil 2026/2027', $hasil['peringatan'][0]);
    }

    public function testGuruTidakBisaDihapusBilaPunyaJejak(): void
    {
        $semester = $this->buat->semester();
        $wali = $this->buat->guru('Wali');
        $kelas = $this->buat->kelas($semester, 'X-1', $wali);
        $pengajar = $this->buat->guru('Pengajar');
        $this->buat->jadwal($kelas, $pengajar);
        $pengisi = $this->buat->guru('Pengisi');
        $this->buat->sesi($kelas, $this->db->nilai('SELECT id FROM users WHERE guru_id = ?', [$pengisi]));

        foreach ([$wali => 'wali kelas', $pengajar => 'jadwal', $pengisi => 'mengisi kehadiran'] as $id => $alasan) {
            try {
                $this->guru->hapus($id);
                self::fail("Seharusnya ditolak: $alasan");
            } catch (AturanException $e) {
                self::assertStringContainsString($alasan, $e->getMessage());
                self::assertStringContainsString('Nonaktif', $e->getMessage());
            }
        }

        $bebas = $this->buat->guru('Bebas');
        self::assertSame('Bebas', $this->guru->hapus($bebas));
        self::assertNull($this->db->nilai('SELECT id FROM users WHERE guru_id = ?', [$bebas]));
    }

    public function testMapelKodeDibesarkanUnikDanTidakBisaDihapusBilaDipakai(): void
    {
        $id = $this->mapel->simpan(null, ['kode' => 'b.ind', 'nama' => 'Bahasa Indonesia']);
        self::assertSame('B.IND', $this->mapel->ambil($id)['kode']);
        foreach (['mtk', 'A B', '', str_repeat('A', 21)] as $kode) {
            try {
                $this->mapel->simpan(null, ['kode' => $kode, 'nama' => 'X']);
                self::fail("Kode '$kode' seharusnya ditolak.");
            } catch (ValidasiException $e) {
                self::assertSame(['kode'], array_keys($e->galat));
            }
        }
        self::assertSame('Bahasa Indonesia', $this->mapel->hapus($id));

        $this->db->sisipkan('guru_mapel', ['guru_id' => $this->buat->guru('Ani'), 'mapel_id' => $this->mtk]);
        $this->expectExceptionMessage('masih diampu Ani');
        $this->mapel->hapus($this->mtk);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Menu;
use App\Core\Peran;
use App\Core\Router;
use PHPUnit\Framework\TestCase;

final class MenuTest extends TestCase
{
    /** @return array<string, list<string>> */
    private static function label(Peran $peran): array
    {
        $hasil = [];
        foreach (Menu::untuk($peran) as $k) {
            $hasil[$k['judul']] = array_column($k['item'], 'label');
        }

        return $hasil;
    }

    public function testAdmin(): void
    {
        self::assertSame([
            '' => ['Beranda'],
            'Data Induk' => ['Guru', 'Mata Pelajaran', 'Siswa', 'Import CSV'],
            'Semester' => ['Semester & Kenaikan', 'Kelas', 'Jam Pelajaran', 'Jadwal Pelajaran', 'Hari Libur'],
            'Kehadiran' => ['Koreksi Kehadiran', 'Rekap Kehadiran', 'Rekap per Mapel', 'Statistik', 'Cetak PDF'],
            'Sistem' => ['Pengaturan Sekolah', 'Manajemen Akun', 'Backup'],
            'Akun' => ['Ganti Password'],
        ], self::label(new Peran(admin: true)));
    }

    public function testWaliKelasMerangkapGuruMapelMelihatKeduaMenu(): void
    {
        self::assertSame([
            '' => ['Beranda'],
            'Wali Kelas X-1' => ['Data Kehadiran', 'Siswa', 'Sekretaris Kelas'],
            'Guru Mapel' => ['Jadwal Hari Ini', 'Riwayat Input'],
            'Informasi' => ['Jadwal Pelajaran', 'Rekap'],
            'Akun' => ['Ganti Password'],
        ], self::label(new Peran(guru: true, kelasWali: ['id' => 7, 'nama' => 'X-1'], guruMapel: true, punyaRiwayatMengajar: true)));
    }

    public function testGuruTanpaRiwayatTidakMelihatRekap(): void
    {
        self::assertSame(['Jadwal Pelajaran'], self::label(new Peran(guru: true))['Informasi']);
    }

    public function testSekretaris(): void
    {
        $menu = self::label(new Peran(kelasSekretaris: ['id' => 7, 'nama' => 'X-1']));
        self::assertSame(['', 'Sekretaris X-1', 'Akun'], array_keys($menu));
        self::assertSame(['Kehadiran Hari Ini', 'Jadwal Pelajaran'], $menu['Sekretaris X-1']);
    }

    public function testTautanKeHalamanYangBelumAdaDibuang(): void
    {
        $router = new Router();
        $router->get('/', [self::class, 'x']);
        $menu = Menu::yangTersedia(Menu::untuk(new Peran(admin: true)), $router);
        self::assertSame(['Beranda'], array_merge(...array_map(static fn (array $k): array => array_column($k['item'], 'label'), $menu)));
    }
}

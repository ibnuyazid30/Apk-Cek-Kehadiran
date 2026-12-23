<?php

declare(strict_types=1);

namespace App\Core;

final class Menu
{
    /**
     * Menu lengkap untuk sebuah peran. Guru yang merangkap mendapat gabungan menunya.
     *
     * @return list<array{judul: string, item: list<array{label: string, path: string, ikon: string}>}>
     */
    public static function untuk(Peran $p): array
    {
        $menu = [self::kelompok('', [['Beranda', '/', 'house']])];

        if ($p->admin) {
            $menu[] = self::kelompok('Data Induk', [
                ['Guru', '/admin/guru', 'person-badge'],
                ['Mata Pelajaran', '/admin/mapel', 'book'],
                ['Siswa', '/admin/siswa', 'people'],
                ['Import CSV', '/admin/import', 'upload'],
            ]);
            $menu[] = self::kelompok('Semester', [
                ['Semester & Kenaikan', '/admin/semester', 'calendar-range'],
                ['Kelas', '/admin/kelas', 'door-open'],
                ['Jam Pelajaran', '/admin/jam-pelajaran', 'clock'],
                ['Jadwal Pelajaran', '/jadwal-pelajaran', 'table'],
                ['Hari Libur', '/admin/hari-libur', 'calendar-x'],
            ]);
            $menu[] = self::kelompok('Kehadiran', [
                ['Koreksi Kehadiran', '/admin/kehadiran', 'pencil-square'],
                ['Rekap Kehadiran', '/rekap', 'clipboard-data'],
                ['Rekap per Mapel', '/rekap/mapel', 'journal-text'],
                ['Statistik', '/admin/statistik', 'bar-chart'],
                ['Cetak PDF', '/admin/cetak', 'printer'],
            ]);
            $menu[] = self::kelompok('Sistem', [
                ['Pengaturan Sekolah', '/admin/pengaturan', 'gear'],
                ['Manajemen Akun', '/admin/akun', 'person-lock'],
                ['Backup', '/admin/backup', 'database-down'],
            ]);
        }

        if ($p->kelasWali !== null) {
            $dasar = '/kelas/' . $p->kelasWali['id'];
            $menu[] = self::kelompok('Wali Kelas ' . $p->kelasWali['nama'], [
                ['Data Kehadiran', $dasar . '/kehadiran', 'clipboard-check'],
                ['Siswa', $dasar . '/siswa', 'people'],
                ['Sekretaris Kelas', $dasar . '/sekretaris', 'person-check'],
            ]);
        }

        if ($p->guruMapel) {
            $menu[] = self::kelompok('Guru Mapel', [
                ['Jadwal Hari Ini', '/mengajar', 'calendar-day'],
                ['Riwayat Input', '/mengajar/riwayat', 'clock-history'],
            ]);
        }

        if ($p->guru) {
            $item = [['Jadwal Pelajaran', '/jadwal-pelajaran', 'table']];
            if ($p->punyaRiwayatMengajar) {
                $item[] = ['Rekap', '/rekap', 'clipboard-data'];
            }
            $menu[] = self::kelompok('Informasi', $item);
        }

        if ($p->kelasSekretaris !== null) {
            $menu[] = self::kelompok('Sekretaris ' . $p->kelasSekretaris['nama'], [
                ['Kehadiran Hari Ini', '/sekretaris', 'clipboard-check'],
                ['Jadwal Pelajaran', '/jadwal-pelajaran', 'table'],
            ]);
        }

        $menu[] = self::kelompok('Akun', [['Ganti Password', '/ganti-password', 'key']]);

        return $menu;
    }

    /**
     * Buang tautan ke halaman yang belum tersedia.
     *
     * @param list<array{judul: string, item: list<array{label: string, path: string, ikon: string}>}> $menu
     * @return list<array{judul: string, item: list<array{label: string, path: string, ikon: string}>}>
     */
    public static function yangTersedia(array $menu, Router $router): array
    {
        $hasil = [];
        foreach ($menu as $kelompok) {
            $kelompok['item'] = array_values(array_filter(
                $kelompok['item'],
                static fn (array $i): bool => $router->ada('GET', $i['path']),
            ));
            if ($kelompok['item'] !== []) {
                $hasil[] = $kelompok;
            }
        }

        return $hasil;
    }

    /**
     * @param list<array{string, string, string}> $item
     * @return array{judul: string, item: list<array{label: string, path: string, ikon: string}>}
     */
    private static function kelompok(string $judul, array $item): array
    {
        return [
            'judul' => $judul,
            'item' => array_map(static fn (array $i): array => ['label' => $i[0], 'path' => $i[1], 'ikon' => $i[2]], $item),
        ];
    }
}

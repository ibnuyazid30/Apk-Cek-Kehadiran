<?php

declare(strict_types=1);

namespace App\Models;

final class Jadwal extends Model
{
    /**
     * Isi jadwal satu kelas yang berlaku pada sebuah tanggal, untuk semua hari dalam minggu itu.
     *
     * @return array<string, array{id: int, mapel_id: int, guru_id: int, mapel: string, kode: string, guru: string}> kunci "hari-jam"
     */
    public function berlaku(int $kelasId, string $tanggal): array
    {
        $hasil = [];
        foreach ($this->db->semua(
            'SELECT j.id, j.hari, j.jam_ke, j.mapel_id, j.guru_id, m.nama AS mapel, m.kode, g.nama AS guru
             FROM jadwal j JOIN mapel m ON m.id = j.mapel_id JOIN guru g ON g.id = j.guru_id
             WHERE j.kelas_id = ? AND (j.berlaku_mulai IS NULL OR j.berlaku_mulai <= ?) AND (j.berlaku_sampai IS NULL OR j.berlaku_sampai >= ?)',
            [$kelasId, $tanggal, $tanggal],
        ) as $j) {
            $kunci = $j['hari'] . '-' . $j['jam_ke'];
            unset($j['hari'], $j['jam_ke']);
            $hasil[$kunci] = $j;
        }

        return $hasil;
    }

    /** @return array<string, string> pasangan "mapelId-guruId" dari guru aktif yang mengampu mapelnya */
    public function pasangan(?int $hanyaGuru = null): array
    {
        return array_column($this->db->semua(
            "SELECT CONCAT(m.id, '-', g.id) AS nilai, CONCAT(m.kode, ' – ', g.nama) AS label
             FROM guru_mapel gm JOIN mapel m ON m.id = gm.mapel_id JOIN guru g ON g.id = gm.guru_id AND g.status = 'aktif'
             WHERE ? IS NULL OR g.id = ? ORDER BY m.kode, g.nama, g.id",
            [$hanyaGuru, $hanyaGuru],
        ), 'label', 'nilai');
    }
}

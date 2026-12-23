<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Halaman;

final class Mapel extends Model
{
    public function daftar(string $cari, int $halaman): Halaman
    {
        $dari = 'mapel m';
        $param = [];
        if ($cari !== '') {
            $dari .= ' WHERE m.kode LIKE ? OR m.nama LIKE ?';
            $param = array_fill(0, 2, Halaman::mengandung($cari));
        }

        return Halaman::ambil(
            $this->db,
            'm.id, m.kode, m.nama, (SELECT COUNT(*) FROM guru_mapel gm WHERE gm.mapel_id = m.id) AS jumlah_guru',
            $dari,
            $param,
            'm.nama, m.id',
            $halaman,
        );
    }

    /** @return array<int, string> */
    public function pilihan(): array
    {
        return array_column($this->db->semua("SELECT id, CONCAT(nama, ' (', kode, ')') AS label FROM mapel ORDER BY nama, id"), 'label', 'id');
    }
}

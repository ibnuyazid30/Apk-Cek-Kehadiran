<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Halaman;

final class Guru extends Model
{
    public function daftar(string $cari, string $status, int $halaman): Halaman
    {
        $dari = 'guru g JOIN users u ON u.guru_id = g.id WHERE 1 = 1';
        $param = [];
        if ($cari !== '') {
            $dari .= ' AND (g.nama LIKE ? OR g.nip LIKE ? OR u.username LIKE ?)';
            array_push($param, ...array_fill(0, 3, Halaman::mengandung($cari)));
        }
        if (in_array($status, ['aktif', 'nonaktif'], true)) {
            $dari .= ' AND g.status = ?';
            $param[] = $status;
        }

        return Halaman::ambil(
            $this->db,
            "g.id, g.nama, g.nip, g.status, u.username, (
                SELECT GROUP_CONCAT(m.nama ORDER BY m.nama SEPARATOR ', ')
                FROM guru_mapel gm JOIN mapel m ON m.id = gm.mapel_id WHERE gm.guru_id = g.id
            ) AS mapel",
            $dari,
            $param,
            'g.nama, g.id',
            $halaman,
        );
    }

    /** @return array<int, string> guru aktif, ditambah guru tertentu walaupun nonaktif */
    public function pilihan(?int $tambahan = null): array
    {
        return array_column(
            $this->db->semua("SELECT id, nama FROM guru WHERE status = 'aktif' OR id = ? ORDER BY nama, id", [$tambahan ?? 0]),
            'nama',
            'id',
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

final class Kelas extends Model
{
    /** @return list<array<string, mixed>> urut tingkat, lalu nama secara alami (X-2 sebelum X-10) */
    public function daftar(int $semesterId): array
    {
        $kelas = $this->db->semua(
            'SELECT k.id, k.nama, k.tingkat, k.tingkat + 0 AS urutan, g.nama AS wali,
                (SELECT COUNT(*) FROM anggota_kelas a WHERE a.kelas_id = k.id AND a.tgl_keluar IS NULL) AS jumlah_siswa
             FROM kelas k LEFT JOIN guru g ON g.id = k.wali_kelas_id WHERE k.semester_id = ?',
            [$semesterId],
        );
        usort($kelas, static fn (array $a, array $b): int => $a['urutan'] <=> $b['urutan'] ?: strnatcasecmp($a['nama'], $b['nama']));

        return $kelas;
    }

    /** @return array<int, string> */
    public function pilihan(int $semesterId): array
    {
        return array_column($this->daftar($semesterId), 'nama', 'id');
    }
}

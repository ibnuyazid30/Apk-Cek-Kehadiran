<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Halaman;
use App\Services\SiswaService;

final class Siswa extends Model
{
    /**
     * @param array<string, mixed>|null $semester
     * @param array{cari: string, kelas: string, tanpa_nis: bool, status: string} $filter
     *     kelas berupa ID, "tanpa", atau kosong
     */
    public function daftar(?array $semester, array $filter, int $halaman): Halaman
    {
        $param = [$semester['id'] ?? 0];
        $dari = 'siswa s LEFT JOIN anggota_kelas a ON a.siswa_id = s.id AND a.semester_id = ? LEFT JOIN kelas k ON k.id = a.kelas_id WHERE s.dihapus_at '
            . ($filter['status'] === 'dihapus' ? 'IS NOT NULL' : 'IS NULL');
        // Semester arsip hanya memuat siswa yang waktu itu terdaftar.
        if (($semester['status'] ?? '') === 'arsip' && $filter['status'] !== 'dihapus') {
            $dari .= ' AND a.id IS NOT NULL';
        }
        if (isset(SiswaService::STATUS[$filter['status']])) {
            $dari .= ' AND s.status = ?';
            $param[] = $filter['status'];
        }
        if ($filter['kelas'] === 'tanpa') {
            $dari .= ' AND a.id IS NULL';
        } elseif ($filter['kelas'] !== '') {
            $dari .= ' AND a.kelas_id = ?';
            $param[] = (int) $filter['kelas'];
        }
        if ($filter['tanpa_nis']) {
            $dari .= ' AND s.nis IS NULL';
        }
        if ($filter['cari'] !== '') {
            $dari .= ' AND (s.nama LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ?)';
            array_push($param, ...array_fill(0, 3, Halaman::mengandung($filter['cari'])));
        }

        return Halaman::ambil(
            $this->db,
            's.id, s.nama, s.jenis_kelamin, s.nis, s.nisn, s.status, a.no_absen, k.nama AS kelas',
            $dari,
            $param,
            's.nama, s.id',
            $halaman,
        );
    }
}

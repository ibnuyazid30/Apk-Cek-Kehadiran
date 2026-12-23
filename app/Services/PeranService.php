<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Peran;

/** Peran guru dan sekretaris tidak disimpan di akun, tetapi dihitung dari data semester aktif. */
final class PeranService
{
    public function __construct(private readonly Database $db)
    {
    }

    public function untuk(string $tipe, ?int $guruId, ?int $siswaId): Peran
    {
        return match ($tipe) {
            'admin' => new Peran(admin: true),
            'guru' => $this->guru((int) $guruId),
            'siswa' => new Peran(kelasSekretaris: $this->kelasSekretaris((int) $siswaId)),
            default => throw new \LogicException("Tipe akun '$tipe' tidak dikenal."),
        };
    }

    private function guru(int $guruId): Peran
    {
        $kelasWali = $this->db->satu(
            "SELECT k.id, k.nama FROM kelas k
             JOIN semester s ON s.id = k.semester_id AND s.status = 'aktif'
             WHERE k.wali_kelas_id = ?",
            [$guruId],
        );
        $mengajar = (bool) $this->db->nilai(
            "SELECT EXISTS (
                SELECT 1 FROM jadwal j JOIN semester s ON s.id = j.semester_id AND s.status = 'aktif'
                WHERE j.guru_id = ?
            )",
            [$guruId],
        );
        $riwayat = $kelasWali !== null || $mengajar || (bool) $this->db->nilai(
            "SELECT EXISTS (
                SELECT 1 FROM kelas k JOIN semester s ON s.id = k.semester_id AND s.status = 'arsip'
                WHERE k.wali_kelas_id = ?
            ) OR EXISTS (
                SELECT 1 FROM jadwal j JOIN semester s ON s.id = j.semester_id AND s.status = 'arsip'
                WHERE j.guru_id = ?
            )",
            [$guruId, $guruId],
        );

        return new Peran(
            guru: true,
            kelasWali: $kelasWali,
            guruMapel: $mengajar,
            punyaRiwayatMengajar: $riwayat,
        );
    }

    /** @return array{id: int, nama: string}|null */
    private function kelasSekretaris(int $siswaId): ?array
    {
        return $this->db->satu(
            "SELECT k.id, k.nama FROM sekretaris_kelas sk
             JOIN kelas k ON k.id = sk.kelas_id
             JOIN semester s ON s.id = k.semester_id AND s.status = 'aktif'
             JOIN anggota_kelas a ON a.kelas_id = k.id AND a.siswa_id = sk.siswa_id AND a.tgl_keluar IS NULL
             WHERE sk.siswa_id = ?",
            [$siswaId],
        );
    }
}

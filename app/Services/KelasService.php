<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class KelasService
{
    public const TINGKAT = ['VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public function __construct(private readonly Database $db, private readonly AuditService $audit)
    {
    }

    /** @param array{nama: string, tingkat: string, wali_kelas_id: int|null} $isi */
    public function simpan(?int $id, int $semesterId, array $isi): int
    {
        return $this->db->transaksi(function () use ($id, $semesterId, $isi): int {
            $lama = $id === null ? null : $this->ambil($id);
            $semesterId = $lama['semester_id'] ?? $semesterId;
            $this->pastikanBisaDiubah($semesterId);

            ValidasiException::bilaAda([
                'nama' => Periksa::teks($isi['nama'], 'Nama kelas', 30)
                    ?? ($this->db->nilai('SELECT id FROM kelas WHERE semester_id = ? AND nama = ? AND id <> ?', [$semesterId, $isi['nama'], $id ?? 0]) !== null
                        ? "Kelas {$isi['nama']} sudah ada di semester ini." : null),
                'tingkat' => Periksa::pilihan($isi['tingkat'], 'tingkat', self::TINGKAT),
                'wali_kelas_id' => $isi['wali_kelas_id'] === null ? null
                    : $this->periksaWali($isi['wali_kelas_id'], $semesterId, $id ?? 0, $lama['wali_kelas_id'] ?? null),
            ]);

            if ($id === null) {
                $id = $this->db->sisipkan('kelas', ['semester_id' => $semesterId] + $isi);
            } else {
                $this->db->perbarui('kelas', $id, $isi);
            }
            $baru = $this->ambil($id);
            if ($lama !== $baru) {
                $this->audit->catat($lama === null ? 'tambah' : 'ubah', 'kelas', $id, $lama, $baru);
            }

            return $id;
        });
    }

    /** @return array{nama: string, semester_id: int} */
    public function hapus(int $id): array
    {
        return $this->db->transaksi(function () use ($id): array {
            $kelas = $this->ambil($id);
            $this->pastikanBisaDiubah($kelas['semester_id']);
            $anggota = (int) $this->db->nilai('SELECT COUNT(*) FROM anggota_kelas WHERE kelas_id = ?', [$id]);
            if ($anggota > 0) {
                throw new AturanException("Kelas {$kelas['nama']} tidak bisa dihapus karena masih punya $anggota siswa. Pindahkan dulu siswanya.");
            }
            if ($this->db->nilai('SELECT 1 FROM sesi_kehadiran WHERE kelas_id = ? LIMIT 1', [$id]) !== null) {
                throw new AturanException("Kelas {$kelas['nama']} tidak bisa dihapus karena sudah punya data kehadiran.");
            }
            // Pilihan kenaikan ke kelas ini kembali menjadi "belum dipilih", dan kenaikannya harus diproses ulang.
            if ($this->db->jalankan('UPDATE kenaikan_draft SET tujuan = NULL, kelas_tujuan_id = NULL WHERE kelas_tujuan_id = ?', [$id])->rowCount() > 0) {
                $this->db->perbarui('semester', $kelas['semester_id'], ['kenaikan_diproses_at' => null]);
            }
            $this->db->jalankan('DELETE FROM jadwal WHERE kelas_id = ?', [$id]);
            $this->db->jalankan('DELETE FROM kelas WHERE id = ?', [$id]);
            $this->audit->catat('hapus', 'kelas', $id, $kelas);

            return $kelas;
        });
    }

    /** @return array{id: int, semester_id: int, nama: string, tingkat: string, wali_kelas_id: int|null} */
    public function ambil(int $id): array
    {
        return $this->db->satu('SELECT id, semester_id, nama, tingkat, wali_kelas_id FROM kelas WHERE id = ?', [$id])
            ?? throw new AturanException('Kelas tidak ditemukan. Mungkin sudah dihapus.');
    }

    private function pastikanBisaDiubah(int $semesterId): void
    {
        $status = $this->db->nilai('SELECT status FROM semester WHERE id = ? FOR UPDATE', [$semesterId]);
        if ($status === null) {
            throw new AturanException('Semester tidak ditemukan. Buat atau pilih semester lebih dulu.');
        }
        if ($status === 'arsip') {
            throw new AturanException('Kelas di semester arsip tidak bisa diubah.');
        }
    }

    private function periksaWali(int $guruId, int $semesterId, int $kelasId, ?int $waliLama): ?string
    {
        $guru = $this->db->satu('SELECT nama, status FROM guru WHERE id = ?', [$guruId]);
        if ($guru === null || ($guru['status'] !== 'aktif' && $guruId !== $waliLama)) {
            return 'Pilih wali kelas dari daftar guru aktif.';
        }
        $lain = $this->db->nilai('SELECT nama FROM kelas WHERE semester_id = ? AND wali_kelas_id = ? AND id <> ?', [$semesterId, $guruId, $kelasId]);

        return $lain === null ? null : "{$guru['nama']} sudah menjadi wali kelas $lain di semester ini. Satu guru hanya boleh menjadi wali satu kelas.";
    }
}

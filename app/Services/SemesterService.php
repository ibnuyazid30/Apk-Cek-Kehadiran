<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Waktu;
use App\Models\Semester;

final class SemesterService
{
    public function __construct(private readonly Database $db, private readonly AuditService $audit)
    {
    }

    /** @param array{tahun_ajaran: string, semester: string, tgl_mulai: string, tgl_selesai: string} $isi */
    public function simpan(?int $id, array $isi): int
    {
        return $this->db->transaksi(function () use ($id, $isi): int {
            $lama = $id === null ? null : $this->ambil($id, kunci: true);
            if ($lama !== null && $lama['status'] === 'arsip') {
                throw new AturanException('Semester arsip tidak bisa diubah.');
            }
            // Semester aktif hanya boleh diubah tanggalnya.
            if ($lama !== null && $lama['status'] === 'aktif') {
                $isi['tahun_ajaran'] = $lama['tahun_ajaran'];
                $isi['semester'] = $lama['semester'];
            }

            $galat = [
                'tahun_ajaran' => preg_match('#^([0-9]{4})/([0-9]{4})$#D', $isi['tahun_ajaran'], $m) && (int) $m[2] === (int) $m[1] + 1
                    ? null
                    : 'Tahun ajaran harus dua tahun berurutan, misalnya 2026/2027.',
                'semester' => Periksa::pilihan($isi['semester'], 'semester', ['ganjil', 'genap']),
                'tgl_mulai' => Periksa::tanggal($isi['tgl_mulai'], 'Tanggal mulai'),
                'tgl_selesai' => Periksa::tanggal($isi['tgl_selesai'], 'Tanggal selesai'),
            ];
            if ($galat['tahun_ajaran'] === null && $galat['semester'] === null && $this->db->nilai(
                'SELECT id FROM semester WHERE tahun_ajaran = ? AND semester = ? AND id <> ?',
                [$isi['tahun_ajaran'], $isi['semester'], $id ?? 0],
            ) !== null) {
                $galat['semester'] = Semester::label($isi) . ' sudah ada.';
            }
            if ($galat['tgl_mulai'] === null && $galat['tgl_selesai'] === null) {
                $galat['tgl_selesai'] = $this->periksaRentang($id, $isi['tgl_mulai'], $isi['tgl_selesai']);
            }
            ValidasiException::bilaAda($galat);

            if ($id === null) {
                $id = $this->db->sisipkan('semester', $isi);
            } else {
                $this->db->perbarui('semester', $id, $isi);
            }
            $baru = $this->ambil($id);
            if ($lama !== $baru) {
                $this->audit->catat($lama === null ? 'tambah' : 'ubah', 'semester', $id, $lama, $baru);
            }

            return $id;
        });
    }

    public function hapus(int $id): string
    {
        return $this->db->transaksi(function () use ($id): string {
            $s = $this->ambil($id, kunci: true);
            if ($s['status'] !== 'draft') {
                throw new AturanException('Hanya semester Draft yang bisa dihapus.');
            }
            if ($this->db->nilai('SELECT 1 FROM sesi_kehadiran WHERE semester_id = ? LIMIT 1', [$id]) !== null) {
                throw new AturanException('Semester ini sudah punya data kehadiran, sehingga tidak bisa dihapus.');
            }
            $this->db->jalankan('DELETE FROM kenaikan_draft WHERE semester_baru_id = ?', [$id]);
            $this->db->jalankan('DELETE FROM sekretaris_kelas WHERE kelas_id IN (SELECT id FROM kelas WHERE semester_id = ?)', [$id]);
            foreach (['jadwal', 'jam_pelajaran', 'anggota_kelas', 'kelas'] as $tabel) {
                $this->db->jalankan("DELETE FROM $tabel WHERE semester_id = ?", [$id]);
            }
            $this->db->jalankan('DELETE FROM semester WHERE id = ?', [$id]);
            $this->audit->catat('hapus', 'semester', $id, $s);

            return Semester::label($s);
        });
    }

    /** @return array{id: int, tahun_ajaran: string, semester: string, tgl_mulai: string, tgl_selesai: string, status: string} */
    public function ambil(int $id, bool $kunci = false): array
    {
        return $this->db->satu(
            'SELECT id, tahun_ajaran, semester, tgl_mulai, tgl_selesai, status FROM semester WHERE id = ?' . ($kunci ? ' FOR UPDATE' : ''),
            [$id],
        ) ?? throw new AturanException('Semester tidak ditemukan. Mungkin sudah dihapus.');
    }

    private function periksaRentang(?int $id, string $mulai, string $selesai): ?string
    {
        if ($selesai <= $mulai) {
            return 'Tanggal selesai harus setelah tanggal mulai.';
        }
        $lain = $this->db->satu(
            'SELECT tahun_ajaran, semester, tgl_mulai, tgl_selesai FROM semester WHERE tgl_mulai <= ? AND tgl_selesai >= ? AND id <> ? LIMIT 1',
            [$selesai, $mulai, $id ?? 0],
        );
        if ($lain !== null) {
            return 'Tanggalnya tumpang tindih dengan ' . Semester::label($lain) . ' (' . Waktu::tanggal($lain['tgl_mulai'])
                . ' – ' . Waktu::tanggal($lain['tgl_selesai']) . ').';
        }
        $sesi = $this->db->satu('SELECT MIN(tanggal) AS awal, MAX(tanggal) AS akhir FROM sesi_kehadiran WHERE semester_id = ?', [$id ?? 0]);
        if ($sesi !== null && $sesi['awal'] !== null && ($sesi['awal'] < $mulai || $sesi['akhir'] > $selesai)) {
            return 'Sudah ada data kehadiran dari ' . Waktu::tanggal($sesi['awal']) . ' sampai ' . Waktu::tanggal($sesi['akhir'])
                . '. Rentang semester harus mencakup tanggal itu.';
        }

        return null;
    }
}

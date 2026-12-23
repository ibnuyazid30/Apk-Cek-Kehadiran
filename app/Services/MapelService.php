<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class MapelService
{
    public function __construct(private readonly Database $db, private readonly AuditService $audit)
    {
    }

    /** @param array{kode: string, nama: string} $isi */
    public function simpan(?int $id, array $isi): int
    {
        $isi['kode'] = strtoupper($isi['kode']);

        return $this->db->transaksi(function () use ($id, $isi): int {
            $lama = $id === null ? null : $this->ambil($id);
            $pemilik = $this->db->nilai('SELECT nama FROM mapel WHERE kode = ? AND id <> ?', [$isi['kode'], $id ?? 0]);
            ValidasiException::bilaAda([
                'kode' => match (true) {
                    $isi['kode'] === '' => 'Kode wajib diisi.',
                    !preg_match('/^[A-Z0-9._-]{1,20}$/D', $isi['kode']) => 'Kode hanya boleh huruf, angka, titik, garis bawah, dan tanda hubung, maksimal 20 karakter.',
                    $pemilik !== null => "Kode sudah dipakai mata pelajaran $pemilik.",
                    default => null,
                },
                'nama' => Periksa::teks($isi['nama'], 'Nama', 100),
            ]);
            if ($id === null) {
                $id = $this->db->sisipkan('mapel', $isi);
            } else {
                $this->db->perbarui('mapel', $id, $isi);
            }
            $baru = $this->ambil($id);
            if ($lama !== $baru) {
                $this->audit->catat($lama === null ? 'tambah' : 'ubah', 'mapel', $id, $lama, $baru);
            }

            return $id;
        });
    }

    public function hapus(int $id): string
    {
        return $this->db->transaksi(function () use ($id): string {
            $mapel = $this->ambil($id);
            $guru = array_column($this->db->semua('SELECT g.nama FROM guru_mapel gm JOIN guru g ON g.id = gm.guru_id WHERE gm.mapel_id = ? ORDER BY g.nama LIMIT 4', [$id]), 'nama');
            if ($guru !== []) {
                $daftar = implode(', ', array_slice($guru, 0, 3)) . (count($guru) > 3 ? ', dan lainnya' : '');
                throw new AturanException("{$mapel['nama']} tidak bisa dihapus karena masih diampu $daftar. Lepaskan dulu dari data guru tersebut.");
            }
            if ($this->db->nilai('SELECT 1 FROM jadwal WHERE mapel_id = ? LIMIT 1', [$id]) !== null) {
                throw new AturanException("{$mapel['nama']} tidak bisa dihapus karena dipakai di jadwal pelajaran.");
            }
            $this->db->jalankan('DELETE FROM mapel WHERE id = ?', [$id]);
            $this->audit->catat('hapus', 'mapel', $id, $mapel);

            return $mapel['nama'];
        });
    }

    /** @return array{id: int, kode: string, nama: string} */
    public function ambil(int $id): array
    {
        return $this->db->satu('SELECT id, kode, nama FROM mapel WHERE id = ?', [$id])
            ?? throw new AturanException('Mata pelajaran tidak ditemukan. Mungkin sudah dihapus.');
    }
}

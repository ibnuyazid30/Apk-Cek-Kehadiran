<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Semester;

final class GuruService
{
    public function __construct(
        private readonly Database $db,
        private readonly PasswordService $password,
        private readonly AuditService $audit,
    ) {
    }

    /**
     * @param array{nama: string, nip: string, email: string, username: string, status: string, mapel: list<int>} $isi
     *     username kosong saat menambah berarti dibuat otomatis
     * @return array{id: int, username: string, peringatan: list<string>}
     */
    public function simpan(?int $id, array $isi): array
    {
        $hashDefault = $id === null ? $this->password->hashDefault('guru') : null;

        return $this->db->transaksi(function () use ($id, $isi, $hashDefault): array {
            $lama = $id === null ? null : $this->ambil($id);
            $username = $id === null && $isi['username'] === '' ? $this->usernameDariNama($isi['nama']) : $isi['username'];
            $mapel = array_values(array_unique($isi['mapel']));
            $userId = $lama['user_id'] ?? 0;

            ValidasiException::bilaAda([
                'nama' => Periksa::teks($isi['nama'], 'Nama', 100),
                'nip' => Periksa::nip($isi['nip']) ?? $this->nipDipakai($isi['nip'], $id ?? 0),
                'email' => Periksa::email($isi['email']),
                'username' => Periksa::username($username)
                    ?? ($this->usernameDipakai($username, $userId) ? 'Username sudah dipakai akun lain. Pilih username lain.' : null),
                'status' => Periksa::pilihan($isi['status'], 'status', ['aktif', 'nonaktif']),
                'mapel_1' => match (true) {
                    $mapel === [] => 'Pilih minimal satu mata pelajaran.',
                    count($mapel) > 2 => 'Mata pelajaran maksimal 2.',
                    count($this->namaMapel($mapel)) !== count($mapel) => 'Mata pelajaran tidak ditemukan. Muat ulang halaman.',
                    default => null,
                },
            ]);

            $data = [
                'nama' => $isi['nama'],
                'nip' => $isi['nip'] === '' ? null : $isi['nip'],
                'email' => $isi['email'] === '' ? null : $isi['email'],
                'status' => $isi['status'],
            ];
            if ($id === null) {
                $id = $this->db->sisipkan('guru', $data);
                $this->db->sisipkan('users', [
                    'username' => $username, 'password_hash' => $hashDefault, 'tipe' => 'guru', 'guru_id' => $id,
                ]);
            } else {
                $this->db->perbarui('guru', $id, $data);
                $this->db->perbarui('users', $userId, ['username' => $username]);
            }

            $dilepas = array_values(array_diff($lama['mapel'] ?? [], $mapel));
            // Lepas dulu, baru tambah, supaya tidak pernah melewati 2 mapel.
            foreach ($dilepas as $m) {
                $this->db->jalankan('DELETE FROM guru_mapel WHERE guru_id = ? AND mapel_id = ?', [$id, $m]);
            }
            foreach (array_diff($mapel, $lama['mapel'] ?? []) as $m) {
                $this->db->sisipkan('guru_mapel', ['guru_id' => $id, 'mapel_id' => $m]);
            }

            $baru = $this->ambil($id);
            if ($lama === null || $lama !== $baru) {
                $this->audit->catat($lama === null ? 'tambah' : 'ubah', 'guru', $id, $lama, $baru);
            }

            $peringatan = $this->peringatanMapel($id, $dilepas);
            if ($lama !== null && $lama['status'] === 'aktif' && $isi['status'] === 'nonaktif') {
                $peringatan = [...$peringatan, ...$this->peringatanNonaktif($id)];
            }

            return ['id' => $id, 'username' => $username, 'peringatan' => $peringatan];
        });
    }

    /** @return string nama guru yang dihapus */
    public function hapus(int $id): string
    {
        return $this->db->transaksi(function () use ($id): string {
            $guru = $this->ambil($id);
            $alasan = array_filter([
                $this->ada('SELECT 1 FROM jadwal WHERE guru_id = ?', $id) ? 'punya jadwal mengajar' : '',
                $this->ada('SELECT 1 FROM kelas WHERE wali_kelas_id = ?', $id) ? 'pernah menjadi wali kelas' : '',
                $this->ada('SELECT 1 FROM sesi_kehadiran WHERE diisi_oleh = ?', $guru['user_id'])
                    || $this->ada('SELECT 1 FROM sesi_kehadiran WHERE diverifikasi_oleh = ?', $guru['user_id']) ? 'pernah mengisi kehadiran' : '',
            ]);
            if ($alasan !== []) {
                throw new AturanException("{$guru['nama']} tidak bisa dihapus karena " . implode(', ', $alasan)
                    . '. Ubah statusnya menjadi Nonaktif supaya tidak bisa login lagi.');
            }
            $this->db->jalankan('DELETE FROM guru_mapel WHERE guru_id = ?', [$id]);
            $this->db->jalankan('DELETE FROM users WHERE guru_id = ?', [$id]);
            $this->db->jalankan('DELETE FROM guru WHERE id = ?', [$id]);
            $this->audit->catat('hapus', 'guru', $id, $guru);

            return $guru['nama'];
        });
    }

    /** @return array{id: int, nama: string, nip: string|null, email: string|null, status: string, user_id: int, username: string, mapel: list<int>} */
    public function ambil(int $id): array
    {
        $guru = $this->db->satu(
            'SELECT g.id, g.nama, g.nip, g.email, g.status, u.id AS user_id, u.username
             FROM guru g JOIN users u ON u.guru_id = g.id WHERE g.id = ?',
            [$id],
        ) ?? throw new AturanException('Guru tidak ditemukan. Mungkin sudah dihapus.');
        $guru['mapel'] = array_column(
            $this->db->semua('SELECT gm.mapel_id FROM guru_mapel gm JOIN mapel m ON m.id = gm.mapel_id WHERE gm.guru_id = ? ORDER BY m.nama, m.id', [$id]),
            'mapel_id',
        );

        return $guru;
    }

    /** Huruf kecil tanpa spasi, tanpa gelar di belakang koma, ditambah angka bila sudah dipakai. */
    public function usernameDariNama(string $nama): string
    {
        $inti = explode(',', $nama, 2)[0];
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $inti);
        $dasar = substr((string) preg_replace('/[^a-z0-9]/', '', (string) $ascii), 0, 45);
        if (strlen($dasar) < 3 || !preg_match('/[a-z]/', $dasar)) {
            $dasar = 'guru' . $dasar;
        }
        for ($i = 1; ; $i++) {
            $calon = $i === 1 ? $dasar : $dasar . $i;
            if (!$this->usernameDipakai($calon, 0)) {
                return $calon;
            }
        }
    }

    private function usernameDipakai(string $username, int $kecualiUser): bool
    {
        return $this->db->nilai('SELECT id FROM users WHERE username = ? AND id <> ?', [$username, $kecualiUser]) !== null;
    }

    private function nipDipakai(string $nip, int $kecuali): ?string
    {
        $nama = $nip === '' ? null : $this->db->nilai('SELECT nama FROM guru WHERE nip = ? AND id <> ?', [$nip, $kecuali]);

        return $nama === null ? null : "NIP sudah dipakai $nama.";
    }

    /**
     * @param list<int> $id
     * @return array<int, string>
     */
    private function namaMapel(array $id): array
    {
        return $id === [] ? [] : array_column(
            $this->db->semua('SELECT id, nama FROM mapel WHERE id IN (' . implode(',', array_fill(0, count($id), '?')) . ')', $id),
            'nama',
            'id',
        );
    }

    /**
     * @param list<int> $dilepas
     * @return list<string>
     */
    private function peringatanMapel(int $guruId, array $dilepas): array
    {
        $hasil = [];
        foreach ($this->namaMapel($dilepas) as $mapelId => $nama) {
            $semester = $this->db->semua(
                'SELECT DISTINCT s.id, s.semester, s.tahun_ajaran, s.tgl_mulai FROM jadwal j JOIN semester s ON s.id = j.semester_id
                 WHERE j.guru_id = ? AND j.mapel_id = ? ORDER BY s.tgl_mulai',
                [$guruId, $mapelId],
            );
            if ($semester !== []) {
                $hasil[] = "$nama sudah dilepas, tetapi masih dipakai di jadwal guru ini pada semester "
                    . implode(', ', array_map(Semester::label(...), $semester)) . '. Periksa jadwalnya bila perlu diganti.';
            }
        }

        return $hasil;
    }

    /** @return list<string> */
    private function peringatanNonaktif(int $guruId): array
    {
        $kelas = array_column($this->db->semua(
            "SELECT k.nama FROM kelas k JOIN semester s ON s.id = k.semester_id AND s.status <> 'arsip' WHERE k.wali_kelas_id = ?",
            [$guruId],
        ), 'nama');
        $jadwal = $this->ada("SELECT 1 FROM jadwal j JOIN semester s ON s.id = j.semester_id AND s.status <> 'arsip' WHERE j.guru_id = ?", $guruId);
        $masih = array_filter([$kelas === [] ? '' : 'wali kelas ' . implode(', ', $kelas), $jadwal ? 'pengajar di jadwal pelajaran' : '']);

        return $masih === [] ? [] : ['Guru yang dinonaktifkan ini masih tercatat sebagai ' . implode(' dan ', $masih) . '. Tunjuk penggantinya.'];
    }

    private function ada(string $sql, int $id): bool
    {
        return $this->db->nilai($sql . ' LIMIT 1', [$id]) !== null;
    }
}

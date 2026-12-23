<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Waktu;
use PDOException;

/**
 * Import CSV. Pratinjau menjalankan proses yang sama persis di dalam transaksi
 * yang kemudian dibatalkan, sehingga hasilnya selalu sesuai dengan proses sungguhan.
 *
 * @phpstan-type Baris array{no: int, data: array<string, string>}
 * @phpstan-type Hasil array{no: int, data: array<string, string>, status: 'baru'|'update'|'error', alasan: string}
 */
final class ImportService
{
    public const JENIS = [
        'guru' => ['label' => 'Guru', 'kolom' => ['nama', 'nip', 'email', 'username', 'kode_mapel_1', 'kode_mapel_2']],
        'siswa' => ['label' => 'Siswa', 'kolom' => ['nama', 'jenis_kelamin', 'nis', 'nisn', 'kelas']],
        'mapel' => ['label' => 'Mata pelajaran', 'kolom' => ['kode', 'nama']],
        'kelas' => ['label' => 'Kelas', 'kolom' => ['nama', 'tingkat', 'wali_kelas']],
    ];

    /** Jenis yang membutuhkan semester tujuan. */
    public const PER_SEMESTER = ['siswa', 'kelas'];

    private const TINGKAT_ANGKA = ['7' => 'VII', '8' => 'VIII', '9' => 'IX', '10' => 'X', '11' => 'XI', '12' => 'XII'];

    public function __construct(
        private readonly Database $db,
        private readonly GuruService $guru,
        private readonly SiswaService $siswa,
        private readonly MapelService $mapel,
        private readonly KelasService $kelas,
        private readonly AuditService $audit,
    ) {
    }

    /**
     * @param list<Baris> $baris
     * @return list<Hasil>
     */
    public function pratinjau(string $jenis, ?int $semesterId, array $baris): array
    {
        $this->db->mulai();
        try {
            return $this->jalankan($jenis, $semesterId, $baris);
        } finally {
            $this->db->batalkan();
        }
    }

    /**
     * Baris yang sah disimpan dalam satu transaksi; baris yang salah dilewati.
     *
     * @param list<Baris> $baris
     * @return list<Hasil>
     */
    public function proses(string $jenis, ?int $semesterId, array $baris, string $namaFile, int $userId): array
    {
        return $this->db->transaksi(function () use ($jenis, $semesterId, $baris, $namaFile, $userId): array {
            $hasil = $this->jalankan($jenis, $semesterId, $baris);
            $hitung = self::hitung($hasil);
            $id = $this->db->sisipkan('import_log', [
                'user_id' => $userId,
                'jenis' => $jenis,
                'nama_file' => mb_substr($namaFile, 0, 255),
                'total_baris' => count($hasil),
                'berhasil' => $hitung['baru'],
                'diperbarui' => $hitung['update'],
                'gagal' => $hitung['error'],
                'created_at' => Waktu::db(),
            ]);
            $this->audit->catat('import', 'import_log', $id, null, ['jenis' => $jenis, 'semester_id' => $semesterId] + $hitung);

            return $hasil;
        });
    }

    /**
     * @param list<Hasil> $hasil
     * @return array{baru: int, update: int, error: int}
     */
    public static function hitung(array $hasil): array
    {
        return array_count_values(array_column($hasil, 'status')) + ['baru' => 0, 'update' => 0, 'error' => 0];
    }

    /**
     * @param list<Baris> $baris
     * @return list<Hasil>
     */
    private function jalankan(string $jenis, ?int $semesterId, array $baris): array
    {
        if (in_array($jenis, self::PER_SEMESTER, true)) {
            $status = $this->db->nilai('SELECT status FROM semester WHERE id = ? FOR UPDATE', [$semesterId ?? 0]);
            if (!in_array($status, ['aktif', 'draft'], true)) {
                throw new AturanException('Pilih semester tujuan yang berstatus Aktif atau Draft.');
            }
        }

        $galatWali = $jenis === 'kelas' ? $this->siapkanWali((int) $semesterId, $baris) : [];
        $kerja = match ($jenis) {
            'guru' => $this->barisGuru(...),
            'siswa' => fn (array $d): bool => $this->barisSiswa($d, (int) $semesterId),
            'mapel' => $this->barisMapel(...),
            'kelas' => fn (array $d): bool => $this->barisKelas($d, (int) $semesterId),
            default => throw new \LogicException("Jenis import '$jenis' tidak dikenal."),
        };

        $hasil = [];
        $terlihat = [];
        foreach ($baris as $i => $b) {
            $status = 'error';
            $alasan = '';
            $kunci = self::kunci($jenis, $b['data']);
            try {
                if ($kunci !== '' && isset($terlihat[$kunci])) {
                    throw new AturanException("Data yang sama sudah ada di baris {$terlihat[$kunci]}.");
                }
                if (isset($galatWali[$i])) {
                    throw new AturanException($galatWali[$i]);
                }
                $status = $this->db->transaksi(static fn (): bool => $kerja($b['data'])) ? 'baru' : 'update';
                if ($kunci !== '') {
                    $terlihat[$kunci] = $b['no'];
                }
            } catch (ValidasiException|AturanException $e) {
                $alasan = $e->getMessage();
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
                $alasan = 'Bentrok dengan data yang sudah ada.';
            }
            $hasil[] = $b + ['status' => $status, 'alasan' => $alasan];
        }
        if ($jenis === 'siswa') {
            $this->siswa->urutkanAbsenSemester((int) $semesterId);
        }

        return $hasil;
    }

    /** @param array<string, string> $d */
    private static function kunci(string $jenis, array $d): string
    {
        return mb_strtolower(match ($jenis) {
            'guru' => $d['nip'] !== '' ? $d['nip'] : $d['username'],
            'siswa' => $d['nisn'],
            'mapel' => $d['kode'],
            'kelas' => $d['nama'],
            default => '',
        });
    }

    /**
     * @param array<string, string> $d
     * @return bool true bila data baru
     */
    private function barisGuru(array $d): bool
    {
        if (preg_match('/^[0-9][.,][0-9]+E\+[0-9]+$/i', $d['nip'])) {
            throw new AturanException('NIP rusak karena format angka Excel. Ubah format kolomnya menjadi Teks, lalu ketik ulang NIP-nya.');
        }
        $username = mb_strtolower($d['username']);
        $id = match (true) {
            $d['nip'] !== '' => $this->db->nilai('SELECT id FROM guru WHERE nip = ?', [$d['nip']]),
            $username !== '' => $this->db->nilai('SELECT guru_id FROM users WHERE username = ? AND guru_id IS NOT NULL', [$username]),
            default => null,
        };
        if ($d['nip'] === '' && $username === '' && $this->db->nilai('SELECT 1 FROM guru WHERE nama = ? LIMIT 1', [$d['nama']]) !== null) {
            throw new AturanException('Guru dengan nama ini sudah ada. Isi NIP atau username supaya jelas guru mana yang dimaksud.');
        }
        $mapel = [];
        foreach (array_filter([$d['kode_mapel_1'], $d['kode_mapel_2']], static fn (string $k): bool => $k !== '') as $kode) {
            $mapel[] = $this->db->nilai('SELECT id FROM mapel WHERE kode = ?', [$kode])
                ?? throw new AturanException("Kode mapel \"$kode\" tidak ada. Tambahkan dulu mata pelajarannya.");
        }

        // Kolom kosong mempertahankan data lama.
        $lama = $id === null ? null : $this->guru->ambil($id);
        $this->guru->simpan($id, [
            'nama' => $d['nama'],
            'nip' => $d['nip'] !== '' ? $d['nip'] : (string) ($lama['nip'] ?? ''),
            'email' => $d['email'] !== '' ? $d['email'] : (string) ($lama['email'] ?? ''),
            'username' => $username !== '' ? $username : ($lama['username'] ?? ''),
            'status' => $lama['status'] ?? 'aktif',
            'mapel' => $mapel !== [] ? $mapel : ($lama['mapel'] ?? []),
        ]);

        return $id === null;
    }

    /** @param array<string, string> $d */
    private function barisSiswa(array $d, int $semesterId): bool
    {
        if (preg_match('/^[0-9]{1,9}$/D', $d['nisn'])) {
            throw new AturanException('NISN harus 10 digit. Mungkin angka 0 di depan hilang di Excel; ubah format kolomnya menjadi Teks.');
        }
        $kelasId = null;
        if ($d['kelas'] !== '') {
            $kelasId = $this->db->nilai('SELECT id FROM kelas WHERE semester_id = ? AND nama = ?', [$semesterId, $d['kelas']])
                ?? throw new AturanException("Kelas \"{$d['kelas']}\" tidak ada di semester tujuan. Buat dulu kelasnya.");
        }
        $id = $this->db->nilai('SELECT id FROM siswa WHERE nisn = ? AND dihapus_at IS NULL', [$d['nisn']]);
        $lama = $id === null ? null : $this->siswa->ambil($id, $semesterId);
        if ($lama !== null && $lama['status'] !== 'aktif') {
            throw new AturanException("{$lama['nama']} berstatus " . SiswaService::STATUS[$lama['status']] . '. Aktifkan dulu lewat menu Siswa bila memang kembali.');
        }
        $this->siswa->simpan($id, $semesterId, [
            'nama' => $d['nama'],
            'jenis_kelamin' => match (mb_strtolower($d['jenis_kelamin'])) {
                'l', 'laki-laki', 'laki laki' => 'L',
                'p', 'perempuan' => 'P',
                default => '',
            },
            'nis' => $d['nis'] !== '' ? $d['nis'] : (string) ($lama['nis'] ?? ''),
            'nisn' => $d['nisn'],
            'status' => 'aktif',
            'kelas_id' => $kelasId ?? $lama['kelas_id'] ?? null,
            'tgl_masuk' => '',
            'tgl_keluar' => '',
        ], urutkan: false);

        return $id === null;
    }

    /** @param array<string, string> $d */
    private function barisMapel(array $d): bool
    {
        $id = $this->db->nilai('SELECT id FROM mapel WHERE kode = ?', [$d['kode']]);
        $this->mapel->simpan($id, ['kode' => $d['kode'], 'nama' => $d['nama']]);

        return $id === null;
    }

    /** @param array<string, string> $d */
    private function barisKelas(array $d, int $semesterId): bool
    {
        $lama = $this->db->satu('SELECT id, wali_kelas_id FROM kelas WHERE semester_id = ? AND nama = ?', [$semesterId, $d['nama']]);
        $this->kelas->simpan($lama['id'] ?? null, $semesterId, [
            'nama' => $d['nama'],
            'tingkat' => self::tingkat($d['tingkat']),
            'wali_kelas_id' => $d['wali_kelas'] === '' ? ($lama['wali_kelas_id'] ?? null) : $this->cariWali($d['wali_kelas']),
        ]);

        return $lama === null;
    }

    private static function tingkat(string $t): string
    {
        return self::TINGKAT_ANGKA[$t] ?? strtoupper($t);
    }

    private function cariWali(string $teks): ?int
    {
        return $this->db->nilai(
            "SELECT g.id FROM guru g JOIN users u ON u.guru_id = g.id WHERE g.status = 'aktif' AND (g.nip = ? OR u.username = ?)",
            [$teks, mb_strtolower($teks)],
        );
    }

    /**
     * Wali dihitung dari keadaan akhir seluruh berkas, bukan baris demi baris, supaya
     * pertukaran wali berhasil. Wali lama yang akan diganti dilepas lebih dulu.
     *
     * @param list<Baris> $baris
     * @return array<int, string> galat per indeks baris
     */
    private function siapkanWali(int $semesterId, array $baris): array
    {
        $kini = []; // nama kelas (huruf kecil) => data kelas sekarang
        foreach ($this->db->semua('SELECT id, nama, wali_kelas_id FROM kelas WHERE semester_id = ?', [$semesterId]) as $k) {
            $kini[mb_strtolower($k['nama'])] = $k;
        }

        $galat = [];
        $ubah = []; // nama kelas => [indeks baris, guru baru]
        $dilihat = [];
        foreach ($baris as $i => $b) {
            $nama = mb_strtolower($b['data']['nama']);
            if (isset($dilihat[$nama])) {
                continue; // Baris ganda ditolak di jalankan().
            }
            $dilihat[$nama] = true;
            if ($nama === '' || mb_strlen($nama) > 30 || !in_array(self::tingkat($b['data']['tingkat']), KelasService::TINGKAT, true)) {
                continue; // Akan ditolak KelasService, jadi wali lamanya tidak boleh dilepas.
            }
            if ($b['data']['wali_kelas'] === '') {
                continue;
            }
            $guru = $this->cariWali($b['data']['wali_kelas']);
            if ($guru === null) {
                $galat[$i] = "Wali kelas \"{$b['data']['wali_kelas']}\" tidak ditemukan di antara guru aktif. Tulis NIP atau username-nya.";
            } elseif ($guru !== ($kini[$nama]['wali_kelas_id'] ?? null)) {
                $ubah[$nama] = [$i, $guru];
            }
        }

        // Batalkan baris yang membuat satu guru memegang dua kelas. Pembatalan bisa
        // menimbulkan bentrok baru, jadi diulang sampai tidak ada lagi.
        do {
            $pemegang = [];
            foreach ($kini as $nama => $k) {
                if (!isset($ubah[$nama]) && $k['wali_kelas_id'] !== null) {
                    $pemegang[$k['wali_kelas_id']] = $k['nama'];
                }
            }
            $bentrok = false;
            foreach ($ubah as $nama => [$i, $guru]) {
                if (isset($pemegang[$guru])) {
                    $galat[$i] = "Guru \"{$baris[$i]['data']['wali_kelas']}\" sudah menjadi wali kelas {$pemegang[$guru]}. Satu guru hanya boleh menjadi wali satu kelas.";
                    unset($ubah[$nama]);
                    $bentrok = true;
                } else {
                    $pemegang[$guru] = $baris[$i]['data']['nama'];
                }
            }
        } while ($bentrok);

        foreach (array_keys($ubah) as $nama) {
            if (isset($kini[$nama])) {
                $this->db->perbarui('kelas', $kini[$nama]['id'], ['wali_kelas_id' => null]);
            }
        }

        return $galat;
    }
}

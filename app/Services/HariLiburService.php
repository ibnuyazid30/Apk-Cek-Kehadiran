<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Waktu;

/** @phpstan-type Usulan array{tanggal: string, keterangan: string, nasional: bool, belum_pasti: bool} */
final class HariLiburService
{
    /** Satu tahun penuh; formulir pratinjau tetap di bawah batas jumlah isian PHP. */
    public const MAKS_CSV = 400;

    public function __construct(private readonly Database $db, private readonly AuditService $audit)
    {
    }

    /** @param bool $yakin tetap simpan walaupun tanggalnya sudah punya data kehadiran */
    public function tambah(string $tanggal, string $keterangan, bool $yakin): void
    {
        $this->db->transaksi(function () use ($tanggal, $keterangan, $yakin): void {
            $galat = [
                'tanggal' => Periksa::tanggal($tanggal, 'Tanggal'),
                'keterangan' => Periksa::teks($keterangan, 'Keterangan', 255),
            ];
            if ($galat['tanggal'] === null) {
                $k = $this->keadaan([$tanggal])[$tanggal];
                $galat['tanggal'] = $k['larangan'] ?? null;
                if ($galat['tanggal'] === null && $k['kehadiran'] > 0 && !$yakin) {
                    $galat['yakin'] = "Tanggal ini sudah punya data kehadiran di {$k['kehadiran']} kelas. Bila tetap dijadikan libur, tanggal ini tidak lagi dihitung sebagai hari sekolah.";
                }
            }
            ValidasiException::bilaAda($galat);
            $this->sisipkan($tanggal, $keterangan);
        });
    }

    public function hapus(int $id): string
    {
        return $this->db->transaksi(function () use ($id): string {
            $libur = $this->db->satu('SELECT id, tanggal, keterangan FROM hari_libur WHERE id = ?', [$id])
                ?? throw new AturanException('Hari libur tidak ditemukan. Mungkin sudah dihapus.');
            if (($this->keadaan([$libur['tanggal']], abaikanTerdaftar: true)[$libur['tanggal']]['larangan'] ?? null) !== null) {
                throw new AturanException('Tanggal ini berada di semester arsip, sehingga tidak bisa diubah.');
            }
            $this->db->jalankan('DELETE FROM hari_libur WHERE id = ?', [$id]);
            $this->audit->catat('hapus', 'hari_libur', $id, $libur);

            return Waktu::tanggal($libur['tanggal']);
        });
    }

    /**
     * Lengkapi usulan dengan keadaan tanggalnya di database dan saran centangnya.
     *
     * @param list<Usulan> $usulan
     * @return list<array{tanggal: string, keterangan: string, nasional: bool, belum_pasti: bool, larangan: string|null, kehadiran: int, minggu: bool, centang: bool}>
     */
    public function pratinjau(array $usulan): array
    {
        $keadaan = $this->keadaan(array_column($usulan, 'tanggal'));

        return array_map(static function (array $u) use ($keadaan): array {
            $k = $keadaan[$u['tanggal']];
            $minggu = (new \DateTimeImmutable($u['tanggal']))->format('N') === '7';

            return $u + $k + [
                'minggu' => $minggu,
                'centang' => $u['nasional'] && !$minggu && $k['larangan'] === null && $k['kehadiran'] === 0,
            ];
        }, $usulan);
    }

    /**
     * Simpan tanggal yang dicentang. Tanggal yang sementara itu sudah terdaftar dilewati.
     *
     * @param list<Usulan> $usulan
     * @param array<int, string> $dipilih indeks usulan => keterangan
     * @return array{tersimpan: int, dilewati: int}
     */
    public function simpanPilihan(array $usulan, array $dipilih): array
    {
        return $this->db->transaksi(function () use ($usulan, $dipilih): array {
            $dipilih = array_intersect_key($dipilih, $usulan);
            if ($dipilih === []) {
                throw new AturanException('Belum ada tanggal yang dicentang.');
            }
            ValidasiException::bilaAda(array_combine(
                array_map(static fn (int $i): string => "ket_$i", array_keys($dipilih)),
                array_map(static fn (string $k): ?string => Periksa::teks($k, 'Keterangan', 255), $dipilih),
            ));
            $keadaan = $this->keadaan(array_column($usulan, 'tanggal'));
            $hasil = ['tersimpan' => 0, 'dilewati' => 0];
            foreach ($dipilih as $i => $keterangan) {
                $tanggal = $usulan[$i]['tanggal'];
                if ($keadaan[$tanggal]['larangan'] !== null) {
                    $hasil['dilewati']++;
                    continue;
                }
                $this->sisipkan($tanggal, $keterangan);
                $hasil['tersimpan']++;
            }

            return $hasil;
        });
    }

    /** @return list<Usulan> */
    public static function dariCsv(string $isi): array
    {
        $baris = Csv::baca($isi, ['tanggal', 'keterangan']);
        if (count($baris) > self::MAKS_CSV) {
            throw new AturanException('Berkas hari libur maksimal ' . self::MAKS_CSV . ' baris. Bagi menjadi beberapa berkas.');
        }
        $hasil = [];
        $galat = [];
        foreach ($baris as $b) {
            $tanggal = $b['data']['tanggal'];
            if (preg_match('#^([0-9]{1,2})/([0-9]{1,2})/([0-9]{4})$#D', $tanggal, $m)) {
                $tanggal = sprintf('%s-%02d-%02d', $m[3], $m[2], $m[1]);
            }
            $pesan = Periksa::tanggal($tanggal, 'tanggal') === null ? null : "tanggal \"{$b['data']['tanggal']}\" tidak dikenali (pakai YYYY-MM-DD atau DD/MM/YYYY)";
            $pesan ??= Periksa::teks($b['data']['keterangan'], 'keterangan', 255);
            $pesan ??= isset($hasil[$tanggal]) ? 'tanggal ini sudah ada di baris sebelumnya' : null;
            if ($pesan !== null) {
                $galat[] = "baris {$b['no']}: " . rtrim($pesan, '.');
                continue;
            }
            $hasil[$tanggal] = ['tanggal' => $tanggal, 'keterangan' => $b['data']['keterangan'], 'nasional' => true, 'belum_pasti' => str_contains(mb_strtolower($b['data']['keterangan']), 'belum pasti')];
        }
        if ($galat !== []) {
            throw new AturanException('Berkas belum bisa dipakai. ' . ucfirst(implode('; ', array_slice($galat, 0, 5)))
                . (count($galat) > 5 ? '; dan ' . (count($galat) - 5) . ' baris lain' : '') . '.');
        }
        ksort($hasil);

        return array_values($hasil);
    }

    /** Tanggal paling awal yang masih mungkin diubah: awal semester Aktif/Draft pertama, atau hari ini. */
    public function awalUsulan(): string
    {
        return $this->db->nilai("SELECT MIN(tgl_mulai) FROM semester WHERE status <> 'arsip'") ?? Waktu::sekarang()->format('Y-m-d');
    }

    /**
     * @param list<string> $tanggal
     * @return array<string, array{larangan: string|null, kehadiran: int}>
     */
    private function keadaan(array $tanggal, bool $abaikanTerdaftar = false): array
    {
        if ($tanggal === []) {
            return [];
        }
        $hasil = array_fill_keys($tanggal, ['larangan' => null, 'kehadiran' => 0]);
        $rentang = [min($tanggal), max($tanggal)];
        foreach ($this->db->semua('SELECT tanggal, COUNT(DISTINCT kelas_id) AS n FROM sesi_kehadiran WHERE tanggal BETWEEN ? AND ? GROUP BY tanggal', $rentang) as $s) {
            if (isset($hasil[$s['tanggal']])) {
                $hasil[$s['tanggal']]['kehadiran'] = $s['n'];
            }
        }
        if (!$abaikanTerdaftar) {
            foreach ($this->db->semua('SELECT tanggal, keterangan FROM hari_libur WHERE tanggal BETWEEN ? AND ?', $rentang) as $l) {
                if (isset($hasil[$l['tanggal']])) {
                    $hasil[$l['tanggal']]['larangan'] = "Sudah terdaftar: {$l['keterangan']}.";
                }
            }
        }
        foreach ($this->db->semua("SELECT tgl_mulai, tgl_selesai FROM semester WHERE status = 'arsip'") as $s) {
            foreach ($tanggal as $t) {
                if ($t >= $s['tgl_mulai'] && $t <= $s['tgl_selesai']) {
                    $hasil[$t]['larangan'] = 'Tanggal ini berada di semester arsip, sehingga tidak bisa diubah.';
                }
            }
        }

        return $hasil;
    }

    private function sisipkan(string $tanggal, string $keterangan): void
    {
        $data = ['tanggal' => $tanggal, 'keterangan' => $keterangan];
        $this->audit->catat('tambah', 'hari_libur', $this->db->sisipkan('hari_libur', $data), null, $data);
    }
}

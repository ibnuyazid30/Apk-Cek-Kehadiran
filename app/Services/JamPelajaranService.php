<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Waktu;

final class JamPelajaranService
{
    public const MAKS_JAM = 10;

    public function __construct(private readonly Database $db, private readonly AuditService $audit)
    {
    }

    /** @return array<int, list<array{mulai: string, selesai: string}>> per hari (1 = Senin), urut jam ke-1, ke-2, ... */
    public function ambil(int $semesterId): array
    {
        $hasil = array_fill(1, 6, []);
        foreach ($this->db->semua(
            "SELECT hari, TIME_FORMAT(jam_mulai, '%H:%i') AS mulai, TIME_FORMAT(jam_selesai, '%H:%i') AS selesai
             FROM jam_pelajaran WHERE semester_id = ? ORDER BY hari, jam_ke",
            [$semesterId],
        ) as $j) {
            $hasil[$j['hari']][] = ['mulai' => $j['mulai'], 'selesai' => $j['selesai']];
        }

        return $hasil;
    }

    /**
     * Mengganti seluruh jam pelajaran satu semester. Nomor jam mengikuti urutan barisnya.
     *
     * @param array<int, list<array{mulai: string, selesai: string}>> $jam per hari
     */
    public function simpan(int $semesterId, int $hariSekolah, array $jam): void
    {
        if (!in_array($hariSekolah, [5, 6], true)) {
            throw new ValidasiException(['hari_sekolah' => 'Pilih 5 atau 6 hari sekolah.']);
        }
        $this->db->transaksi(function () use ($semesterId, $hariSekolah, $jam): void {
            $semester = $this->db->satu('SELECT status, hari_sekolah FROM semester WHERE id = ? FOR UPDATE', [$semesterId])
                ?? throw new AturanException('Semester tidak ditemukan. Mungkin sudah dihapus.');
            if ($semester['status'] === 'arsip') {
                throw new AturanException('Jam pelajaran semester arsip tidak bisa diubah.');
            }

            $jam = array_intersect_key($jam, array_flip(range(1, $hariSekolah))) + array_fill(1, 6, []);
            ksort($jam);
            ValidasiException::bilaAda(self::periksa($jam));
            $this->pastikanTidakDipakai($semesterId, $hariSekolah, $jam);

            $lama = ['hari_sekolah' => $semester['hari_sekolah'], 'jam' => $this->ambil($semesterId)];
            foreach ($jam as $hari => $baris) {
                $this->db->jalankan('DELETE FROM jam_pelajaran WHERE semester_id = ? AND hari = ? AND jam_ke > ?', [$semesterId, $hari, count($baris)]);
                foreach ($baris as $i => $j) {
                    $this->db->jalankan(
                        'INSERT INTO jam_pelajaran (semester_id, hari, jam_ke, jam_mulai, jam_selesai) VALUES (?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE jam_mulai = VALUES(jam_mulai), jam_selesai = VALUES(jam_selesai)',
                        [$semesterId, $hari, $i + 1, $j['mulai'], $j['selesai']],
                    );
                }
            }
            $this->db->perbarui('semester', $semesterId, ['hari_sekolah' => $hariSekolah]);
            $baru = ['hari_sekolah' => $hariSekolah, 'jam' => $this->ambil($semesterId)];
            if ($lama !== $baru) {
                $this->audit->catat('ubah_jam', 'semester', $semesterId, $lama, $baru);
            }
        });
    }

    /**
     * @param array<int, list<array{mulai: string, selesai: string}>> $jam
     * @return array<string, string>
     */
    private static function periksa(array $jam): array
    {
        $galat = [];
        $benar = static fn (string $w): bool => preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/D', $w) === 1;
        foreach ($jam as $hari => $baris) {
            if (count($baris) > self::MAKS_JAM) {
                $galat["jam_{$hari}_0"] = Waktu::HARI[$hari] . ': maksimal ' . self::MAKS_JAM . ' jam pelajaran per hari.';
                continue;
            }
            $sebelum = null;
            foreach ($baris as $i => $j) {
                $ke = $i + 1;
                $pesan = match (true) {
                    !$benar($j['mulai']) || !$benar($j['selesai']) => 'jam mulai dan selesai wajib diisi.',
                    $j['selesai'] <= $j['mulai'] => 'jam selesai harus setelah jam mulai.',
                    $sebelum !== null && $j['mulai'] < $sebelum => "tumpang tindih dengan jam ke-$i, yang selesai pukul $sebelum.",
                    default => null,
                };
                if ($pesan !== null) {
                    $galat["jam_{$hari}_$i"] = Waktu::HARI[$hari] . " jam ke-$ke: $pesan";
                }
                $sebelum = $benar($j['selesai']) ? $j['selesai'] : $sebelum;
            }
        }

        return $galat;
    }

    /** @param array<int, list<array{mulai: string, selesai: string}>> $jam */
    private function pastikanTidakDipakai(int $semesterId, int $hariSekolah, array $jam): void
    {
        foreach ($this->db->semua(
            "SELECT j.hari, j.jam_ke, GROUP_CONCAT(DISTINCT k.nama ORDER BY k.nama SEPARATOR ', ') AS kelas
             FROM jadwal j JOIN kelas k ON k.id = j.kelas_id WHERE j.semester_id = ? GROUP BY j.hari, j.jam_ke ORDER BY j.hari, j.jam_ke",
            [$semesterId],
        ) as $j) {
            if ($j['jam_ke'] > count($jam[$j['hari']])) {
                throw new AturanException(Waktu::HARI[$j['hari']] . " jam ke-{$j['jam_ke']} tidak bisa dihapus karena dipakai di jadwal kelas {$j['kelas']}. Kosongkan dulu jadwalnya.");
            }
        }
        // WEEKDAY: 5 = Sabtu.
        if ($hariSekolah === 5 && $this->db->nilai('SELECT 1 FROM sesi_kehadiran WHERE semester_id = ? AND WEEKDAY(tanggal) = 5 LIMIT 1', [$semesterId]) !== null) {
            throw new AturanException('Tidak bisa diubah menjadi 5 hari sekolah karena sudah ada data kehadiran pada hari Sabtu.');
        }
    }
}

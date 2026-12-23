<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Pengguna;
use App\Core\Waktu;

/**
 * Jadwal pelajaran. Setiap baris berlaku pada satu rentang tanggal, sehingga perubahan di
 * tengah semester tidak pernah menyentuh jadwal yang sudah dipakai data kehadiran.
 *
 * @phpstan-type Baris array{id: int, mapel_id: int, guru_id: int, berlaku_mulai: string|null, berlaku_sampai: string|null, ada_sesi: int}
 */
final class JadwalService
{
    public const HAK_SEMUA = 'semua';

    /** Guru Mapel: hanya slot kosong atau miliknya. */
    public const HAK_SENDIRI = 'sendiri';

    public function __construct(private readonly Database $db, private readonly AuditService $audit)
    {
    }

    /** @param array{id: int, semester_id: int, status: string} $kelas */
    public static function hak(Pengguna $p, array $kelas): ?string
    {
        if ($kelas['status'] === 'arsip') {
            return null;
        }
        if ($p->peran->admin) {
            return self::HAK_SEMUA;
        }
        if ($kelas['status'] !== 'aktif') {
            return null;
        }

        return match (true) {
            $p->peran->kelasWali !== null && $p->peran->kelasWali['id'] === $kelas['id'],
            $p->peran->kelasSekretaris !== null && $p->peran->kelasSekretaris['id'] === $kelas['id'] => self::HAK_SEMUA,
            $p->peran->guruMapel => self::HAK_SENDIRI,
            default => null,
        };
    }

    /**
     * Kapan perubahan berlaku. null = langsung, karena semester belum berjalan.
     *
     * @param array{status: string, tgl_mulai: string, tgl_selesai: string} $semester
     */
    public static function mulaiBerlaku(array $semester): ?string
    {
        $hariIni = Waktu::sekarang();

        return $semester['status'] === 'draft' || $hariIni->format('Y-m-d') < $semester['tgl_mulai']
            ? null
            : $hariIni->modify('next monday')->format('Y-m-d');
    }

    /** @param array{status: string, tgl_mulai: string, tgl_selesai: string} $semester */
    public static function sudahTertutup(array $semester): bool
    {
        return self::mulaiBerlaku($semester) > $semester['tgl_selesai'];
    }

    /**
     * Simpan isian grid. Slot yang tidak dikirim atau tidak berubah dibiarkan.
     * Bila satu slot salah, tidak ada yang disimpan.
     *
     * @param array<string, string> $isian "hari-jam" => "mapelId-guruId", atau "" untuk mengosongkan
     * @param int|null $hanyaGuru diisi untuk Guru Mapel: hanya slot kosong atau milik guru ini
     * @return array{langsung: int, nanti: int, mulai: string|null} jumlah slot yang berubah
     */
    public function simpan(int $kelasId, int $versi, array $isian, ?int $hanyaGuru = null): array
    {
        return $this->db->transaksi(function () use ($kelasId, $versi, $isian, $hanyaGuru): array {
            $semesterId = $this->db->nilai('SELECT semester_id FROM kelas WHERE id = ?', [$kelasId])
                ?? throw new AturanException('Kelas tidak ditemukan. Mungkin sudah dihapus.');
            // Mengunci semester membuat simpanan jadwal bergantian, sehingga dua kelas tidak bisa memakai guru yang sama bersamaan.
            $semester = $this->db->satu('SELECT id, status, tgl_mulai, tgl_selesai, hari_sekolah FROM semester WHERE id = ? FOR UPDATE', [$semesterId]);
            \assert($semester !== null);
            if ($semester['status'] === 'arsip') {
                throw new AturanException('Jadwal semester arsip tidak bisa diubah.');
            }
            $mulai = self::mulaiBerlaku($semester);
            if (self::sudahTertutup($semester)) {
                throw new AturanException('Jadwal tidak bisa diubah lagi: perubahan baru berlaku ' . Waktu::hariTanggal((string) $mulai)
                    . ', sedangkan semester berakhir ' . Waktu::tanggal($semester['tgl_selesai']) . '.');
            }
            if ($this->db->nilai('SELECT jadwal_versi FROM kelas WHERE id = ? FOR UPDATE', [$kelasId]) !== $versi) {
                throw new AturanException('Jadwal kelas ini baru saja diubah orang lain, jadi perubahan Anda belum tersimpan. Jadwal terbaru sudah dimuat; silakan ulangi perubahan Anda.');
            }

            $slot = $this->semuaSlot($kelasId);
            $jam = [];
            foreach ($this->db->semua('SELECT hari, jam_ke FROM jam_pelajaran WHERE semester_id = ?', [$semesterId]) as $j) {
                $jam["{$j['hari']}-{$j['jam_ke']}"] = true;
            }

            $galat = [];
            $catatan = [];
            $hitung = ['langsung' => 0, 'nanti' => 0];
            foreach ($isian as $kunci => $nilai) {
                $baris = $slot[$kunci] ?? [];
                $target = self::target($baris, $mulai);
                $lama = $target === null ? '' : self::nilai($target);
                if ($nilai === $lama) {
                    continue;
                }
                try {
                    if (!isset($jam[$kunci])) {
                        throw new AturanException('jam pelajaran ini sudah tidak ada. Muat ulang halaman.');
                    }
                    $pilihan = $this->pilihan($nilai);
                    if ($hanyaGuru !== null && (($target !== null && $target['guru_id'] !== $hanyaGuru) || ($pilihan !== null && $pilihan['guru_id'] !== $hanyaGuru))) {
                        throw new AturanException('Guru Mapel hanya bisa mengisi slot kosong atau slot miliknya sendiri, dengan mapel yang ia ampu.');
                    }
                    [$hari, $jamKe] = array_map(intval(...), explode('-', $kunci));
                    $nanti = $this->ubahSlot(
                        ['semester_id' => $semesterId, 'kelas_id' => $kelasId, 'hari' => $hari, 'jam_ke' => $jamKe],
                        $baris,
                        $pilihan,
                        $mulai,
                        $hanyaGuru,
                    );
                    $hitung[$nanti ? 'nanti' : 'langsung']++;
                    $catatan['lama'][$kunci] = $lama;
                    $catatan['baru'][$kunci] = $nilai;
                } catch (AturanException $e) {
                    $galat["slot_$kunci"] = self::namaSlot($kunci) . ': ' . $e->getMessage();
                }
            }
            ValidasiException::bilaAda($galat);
            if ($catatan !== []) {
                $this->db->jalankan('UPDATE kelas SET jadwal_versi = jadwal_versi + 1 WHERE id = ?', [$kelasId]);
                $this->audit->catat('ubah_jadwal', 'kelas', $kelasId, $catatan['lama'], $catatan['baru'] + ['berlaku_mulai' => $mulai]);
            }

            return $hitung + ['mulai' => $mulai];
        });
    }

    /**
     * @param array{semester_id: int, kelas_id: int, hari: int, jam_ke: int} $slot
     * @param list<Baris> $baris
     * @param array{mapel_id: int, guru_id: int}|null $baru
     * @return bool true bila baru berlaku Senin depan
     */
    private function ubahSlot(array $slot, array $baris, ?array $baru, ?string $mulai, ?int $hanyaGuru): bool
    {
        if ($mulai === null) {
            $this->hapusBaris(array_column($baris, 'id'));
            if ($baru !== null) {
                $this->pastikanTidakBentrok($slot, $baru['guru_id'], null);
                $this->db->sisipkan('jadwal', $slot + $baru);
            }

            return false;
        }

        $kini = self::padaTanggal($baris, Waktu::sekarang()->format('Y-m-d'));
        // Perubahan yang belum berlaku selalu diganti oleh pilihan yang terbaru.
        $this->hapusBaris(array_column(array_filter($baris, static fn (array $b): bool => $b['berlaku_mulai'] !== null && $b['berlaku_mulai'] >= $mulai), 'id'));

        // Kembali ke isi minggu ini: perubahan yang belum berlaku dibatalkan.
        if ($kini !== null && $baru !== null && self::nilai($kini) === self::nilai($baru)) {
            $this->pastikanTidakBentrok($slot, $baru['guru_id'], $mulai);
            $this->db->perbarui('jadwal', $kini['id'], ['berlaku_sampai' => null]);

            return false;
        }

        // Slot yang belum punya data kehadiran langsung berubah. Guru Mapel tidak boleh menggeser guru lain yang masih mengajar minggu ini.
        $bisaLangsung = $kini === null || ($kini['ada_sesi'] === 0 && ($hanyaGuru === null || $kini['guru_id'] === $hanyaGuru));
        if ($bisaLangsung) {
            $awal = $kini !== null ? $kini['berlaku_mulai'] : $this->awalSlotBaru($slot['kelas_id'], $mulai);
            if ($baru === null) {
                $this->hapusBaris($kini === null ? [] : [$kini['id']]);

                return false;
            }
            if ($this->cariBentrok($slot, $baru['guru_id'], $awal) === null) {
                $kini === null
                    ? $this->db->sisipkan('jadwal', $slot + $baru + ['berlaku_mulai' => $awal])
                    : $this->db->perbarui('jadwal', $kini['id'], $baru + ['berlaku_sampai' => null]);

                return false;
            }
            // Gurunya masih mengajar kelas lain minggu ini, tetapi mungkin sudah bebas mulai Senin depan.
        }

        if ($baru !== null) {
            $this->pastikanTidakBentrok($slot, $baru['guru_id'], $mulai);
        }
        if ($kini !== null) {
            $this->db->perbarui('jadwal', $kini['id'], ['berlaku_sampai' => self::geser($mulai, '-1 day')]);
        }
        if ($baru !== null) {
            $this->db->sisipkan('jadwal', $slot + $baru + ['berlaku_mulai' => $mulai]);
        }

        return true;
    }

    /**
     * Slot kosong yang baru diisi berlaku sejak awal semester bila kelasnya belum punya data kehadiran.
     * Selain itu sejak Senin minggu ini, supaya minggu-minggu lalu tidak mendadak dianggap "belum diisi".
     */
    private function awalSlotBaru(int $kelasId, string $mulai): ?string
    {
        return $this->db->nilai('SELECT 1 FROM sesi_kehadiran WHERE kelas_id = ? LIMIT 1', [$kelasId]) === null
            && $this->db->nilai('SELECT 1 FROM jadwal WHERE kelas_id = ? AND berlaku_sampai IS NOT NULL LIMIT 1', [$kelasId]) === null
            ? null
            : self::geser($mulai, '-7 days');
    }

    /** @return array{mapel_id: int, guru_id: int}|null */
    private function pilihan(string $nilai): ?array
    {
        if ($nilai === '') {
            return null;
        }
        $pasangan = preg_match('/^([1-9][0-9]{0,9})-([1-9][0-9]{0,9})$/D', $nilai, $m) ? $this->db->satu(
            "SELECT gm.mapel_id, gm.guru_id FROM guru_mapel gm JOIN guru g ON g.id = gm.guru_id AND g.status = 'aktif' WHERE gm.mapel_id = ? AND gm.guru_id = ?",
            [(int) $m[1], (int) $m[2]],
        ) : null;

        return $pasangan ?? throw new AturanException('guru yang dipilih tidak aktif atau tidak lagi mengampu mapel itu. Pilih dari daftar.');
    }

    /** @param array{semester_id: int, kelas_id: int, hari: int, jam_ke: int} $slot */
    private function pastikanTidakBentrok(array $slot, int $guruId, ?string $mulai): void
    {
        $lain = $this->cariBentrok($slot, $guruId, $mulai);
        if ($lain !== null) {
            throw new AturanException("{$lain['guru']} sudah mengajar {$lain['mapel']} di kelas {$lain['kelas']} pada jam yang sama. Pilih guru lain atau ubah dulu jadwal kelas {$lain['kelas']}.");
        }
    }

    /**
     * Jadwal guru di kelas lain pada hari dan jam yang sama, mulai $mulai sampai akhir semester.
     *
     * @param array{semester_id: int, kelas_id: int, hari: int, jam_ke: int} $slot
     * @return array{guru: string, mapel: string, kelas: string}|null
     */
    private function cariBentrok(array $slot, int $guruId, ?string $mulai): ?array
    {
        return $this->db->satu(
            'SELECT g.nama AS guru, m.nama AS mapel, k.nama AS kelas
             FROM jadwal j JOIN guru g ON g.id = j.guru_id JOIN mapel m ON m.id = j.mapel_id JOIN kelas k ON k.id = j.kelas_id
             WHERE j.guru_id = ? AND j.semester_id = ? AND j.hari = ? AND j.jam_ke = ? AND j.kelas_id <> ?
               AND (j.berlaku_sampai IS NULL OR ? IS NULL OR j.berlaku_sampai >= ?)
             ORDER BY j.id LIMIT 1',
            [$guruId, $slot['semester_id'], $slot['hari'], $slot['jam_ke'], $slot['kelas_id'], $mulai, $mulai],
        );
    }

    /** @return array<string, list<Baris>> */
    private function semuaSlot(int $kelasId): array
    {
        $slot = [];
        foreach ($this->db->semua(
            'SELECT j.id, j.hari, j.jam_ke, j.mapel_id, j.guru_id, j.berlaku_mulai, j.berlaku_sampai,
                    EXISTS (SELECT 1 FROM sesi_kehadiran s WHERE s.jadwal_id = j.id) AS ada_sesi
             FROM jadwal j WHERE j.kelas_id = ? ORDER BY j.berlaku_mulai',
            [$kelasId],
        ) as $j) {
            $slot["{$j['hari']}-{$j['jam_ke']}"][] = $j;
        }

        return $slot;
    }

    /**
     * Isi slot yang akan berlaku, yaitu yang dilihat dan diubah di grid.
     *
     * @param list<Baris> $baris
     * @return Baris|null
     */
    private static function target(array $baris, ?string $mulai): ?array
    {
        return $mulai === null ? ($baris[0] ?? null) : self::padaTanggal($baris, $mulai);
    }

    /**
     * @param list<Baris> $baris
     * @return Baris|null
     */
    private static function padaTanggal(array $baris, string $tanggal): ?array
    {
        foreach ($baris as $b) {
            if (($b['berlaku_mulai'] ?? '') <= $tanggal && ($b['berlaku_sampai'] ?? '9999') >= $tanggal) {
                return $b;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $b */
    private static function nilai(array $b): string
    {
        return $b['mapel_id'] . '-' . $b['guru_id'];
    }

    private static function geser(string $tanggal, string $jarak): string
    {
        return (new \DateTimeImmutable($tanggal))->modify($jarak)->format('Y-m-d');
    }

    private static function namaSlot(string $kunci): string
    {
        [$hari, $jam] = explode('-', $kunci);

        return (Waktu::HARI[(int) $hari] ?? 'Hari ?') . " jam ke-$jam";
    }

    /** @param list<int> $id */
    private function hapusBaris(array $id): void
    {
        foreach ($id as $i) {
            $this->db->jalankan('DELETE FROM jadwal WHERE id = ?', [$i]);
        }
    }
}

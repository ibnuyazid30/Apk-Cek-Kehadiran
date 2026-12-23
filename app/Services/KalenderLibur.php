<?php

declare(strict_types=1);

namespace App\Services;

/** Membaca kalender "Hari libur di Indonesia" dari Google (format iCal). */
final class KalenderLibur
{
    private const MAKS_UKURAN = 5 * 1024 * 1024;

    public static function unduh(string $url): string
    {
        $gagal = 'Kalender libur nasional tidak bisa diambil. Periksa koneksi internet server, coba lagi nanti, atau pakai import CSV.';
        $ch = curl_init($url);
        if ($ch === false) {
            throw new AturanException($gagal);
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS_STR => 'http,https',
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_FAILONERROR => true,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => static fn (mixed $ch, int $total, int $terima): int => $terima > self::MAKS_UKURAN ? 1 : 0,
        ]);
        $isi = curl_exec($ch);
        if (!is_string($isi) || !str_starts_with($isi, 'BEGIN:VCALENDAR')) {
            throw new AturanException($gagal);
        }

        return $isi;
    }

    /**
     * @return list<array{tanggal: string, keterangan: string, nasional: bool, belum_pasti: bool}> urut tanggal, satu baris per tanggal
     */
    public static function urai(string $ics, string $dari): array
    {
        // Baris panjang dilipat: sambungannya diawali spasi atau tab.
        $ics = (string) preg_replace('/\r?\n[ \t]/', '', $ics);
        preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $ics, $acara);
        $hasil = [];
        foreach ($acara[1] as $isi) {
            $mulai = self::tanggal($isi, 'DTSTART');
            $nama = self::teks($isi, 'SUMMARY');
            if ($mulai === null || $nama === '' || trim(self::teks($isi, 'STATUS')) === 'CANCELLED') {
                continue;
            }
            $selesai = self::tanggal($isi, 'DTEND') ?? $mulai->modify('+1 day');
            $keterangan = self::teks($isi, 'DESCRIPTION');
            // DTEND tidak ikut dihitung. Batas 31 hari melindungi dari data yang rusak.
            for ($t = $mulai, $n = 0; $n === 0 || ($t < $selesai && $n < 31); $t = $t->modify('+1 day'), $n++) {
                $tgl = $t->format('Y-m-d');
                if ($tgl < $dari) {
                    continue;
                }
                $ada = $hasil[$tgl] ?? ['tanggal' => $tgl, 'keterangan' => [], 'nasional' => false, 'belum_pasti' => false];
                $ada['keterangan'][$nama] = $nama;
                $ada['nasional'] = $ada['nasional'] || str_starts_with(mb_strtolower($keterangan), 'hari libur nasional');
                $ada['belum_pasti'] = $ada['belum_pasti'] || str_contains(mb_strtolower($nama), 'belum pasti') || str_contains(mb_strtolower($keterangan), 'tentatif');
                $hasil[$tgl] = $ada;
            }
        }
        ksort($hasil);

        return array_values(array_map(
            static fn (array $h): array => ['keterangan' => mb_substr(implode(' / ', $h['keterangan']), 0, 255)] + $h,
            $hasil,
        ));
    }

    private static function tanggal(string $isi, string $nama): ?\DateTimeImmutable
    {
        return preg_match('/^' . $nama . '[^:\r\n]*:([0-9]{8})/m', $isi, $m)
            ? (\DateTimeImmutable::createFromFormat('!Ymd', $m[1]) ?: null)
            : null;
    }

    private static function teks(string $isi, string $nama): string
    {
        return preg_match('/^' . $nama . '[^:\r\n]*:([^\r\n]*)/m', $isi, $m)
            ? trim(strtr($m[1], ['\\n' => "\n", '\\N' => "\n", '\\,' => ',', '\\;' => ';', '\\\\' => '\\']))
            : '';
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Berkas;

/** Membaca CSV unggahan dan menulis CSV unduhan. */
final class Csv
{
    public const MAKS_UKURAN = 2 * 1024 * 1024;

    public const MAKS_BARIS = 2000;

    private const BOM = "\xEF\xBB\xBF";

    /** Periksa unggahan sebelum isinya dibaca. */
    public static function periksaBerkas(?Berkas $b): ?string
    {
        return match (true) {
            $b === null => 'Pilih berkas CSV lebih dulu.',
            $b->terlaluBesar(self::MAKS_UKURAN) => 'Ukuran berkas maksimal 2 MB. Bagi menjadi beberapa berkas.',
            $b->galat !== UPLOAD_ERR_OK => 'Berkas gagal diunggah. Coba lagi.',
            strtolower(pathinfo($b->nama, PATHINFO_EXTENSION)) !== 'csv' => 'Berkas harus berakhiran .csv. Di Excel, pilih Simpan Sebagai > CSV UTF-8.',
            default => null,
        };
    }

    /**
     * @param list<string> $kolom nama kolom yang wajib ada di baris judul, urutannya bebas
     * @return list<array{no: int, data: array<string, string>}> no = nomor baris di berkas
     */
    public static function baca(string $isi, array $kolom): array
    {
        if (str_starts_with($isi, self::BOM)) {
            $isi = substr($isi, 3);
        }
        if (!mb_check_encoding($isi, 'UTF-8') || str_contains($isi, "\0")) {
            throw new AturanException('Berkas bukan CSV UTF-8. Di Excel, pilih Simpan Sebagai > CSV UTF-8, lalu unggah lagi.');
        }
        $isi = str_replace(["\r\n", "\r"], "\n", $isi);

        $fp = fopen('php://temp', 'r+b');
        \assert($fp !== false);
        fwrite($fp, $isi);
        rewind($fp);

        $judul = null;
        $pemisah = self::pemisah($isi);
        $hasil = [];
        $barisFisik = 1;
        while (true) {
            $awal = (int) ftell($fp);
            $sel = fgetcsv($fp, null, $pemisah, '"', '');
            if ($sel === false) {
                break;
            }
            $no = $barisFisik;
            // Sel boleh memuat ganti baris, jadi nomor baris dihitung dari isi yang terbaca.
            $barisFisik += substr_count(substr($isi, $awal, (int) ftell($fp) - $awal), "\n");
            $sel = array_map(self::rapikan(...), $sel);
            if (implode('', $sel) === '') {
                continue;
            }
            if ($judul === null) {
                $judul = array_map(mb_strtolower(...), $sel);
                $kurang = array_diff($kolom, $judul);
                if ($kurang !== []) {
                    throw new AturanException('Baris judul tidak sesuai. Kolom yang belum ada: ' . implode(', ', $kurang)
                        . '. Pakai template yang disediakan.');
                }
                continue;
            }
            if (count($hasil) >= self::MAKS_BARIS) {
                throw new AturanException('Berkas berisi lebih dari ' . number_format(self::MAKS_BARIS, 0, ',', '.') . ' baris data. Bagi menjadi beberapa berkas.');
            }
            $data = [];
            foreach ($kolom as $k) {
                $data[$k] = $sel[(int) array_search($k, $judul, true)] ?? '';
            }
            $hasil[] = ['no' => $no, 'data' => $data];
        }
        fclose($fp);
        if ($hasil === []) {
            throw new AturanException($judul === null ? 'Berkas kosong.' : 'Berkas hanya berisi baris judul. Isi datanya di baris berikutnya.');
        }

        return $hasil;
    }

    /**
     * CSV untuk Excel Indonesia: titik koma dan BOM. Sel yang bisa dibaca sebagai rumus dinetralkan.
     *
     * @param list<string> $judul
     * @param iterable<array<string|int|float|null>> $baris
     */
    public static function tulis(array $judul, iterable $baris): string
    {
        $fp = fopen('php://temp', 'r+b');
        \assert($fp !== false);
        fwrite($fp, self::BOM);
        fputcsv($fp, $judul, ';', '"', '');
        foreach ($baris as $b) {
            fputcsv($fp, array_map(self::netralkan(...), array_values($b)), ';', '"', '');
        }
        rewind($fp);
        $hasil = (string) stream_get_contents($fp);
        fclose($fp);

        return $hasil;
    }

    /** Template disimpan tanpa BOM; Excel membutuhkannya. */
    public static function template(string $path): string
    {
        return self::BOM . file_get_contents($path);
    }

    private static function netralkan(string|int|float|null $sel): string
    {
        $teks = (string) $sel;

        return !is_string($sel) || $teks === '' || !preg_match('/^[\s\p{C}]*[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]|^[\t\r\n]/u', $teks) ? $teks : "'" . $teks;
    }

    /** Kebalikan dari netralkan(), supaya berkas baris gagal bisa diperbaiki dan diunggah lagi. */
    private static function rapikan(?string $sel): string
    {
        $sel = trim((string) $sel);

        return (string) preg_replace("/^'(?=[=+\-@])/", '', $sel);
    }

    private static function pemisah(string $isi): string
    {
        $judul = strtok(ltrim($isi), "\n") ?: '';

        return substr_count($judul, ';') >= substr_count($judul, ',') ? ';' : ',';
    }
}

<?php

declare(strict_types=1);

namespace App\Core;

/** Menjalankan berkas .sql yang memakai perintah DELIMITER (seperti klien mysql). */
final class SkemaDatabase
{
    public function __construct(private readonly Database $db, private readonly string $folder)
    {
    }

    public function kosong(): bool
    {
        return (int) $this->db->nilai('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()') === 0;
    }

    public function pasang(): void
    {
        foreach (['schema.sql', 'seed.sql'] as $berkas) {
            $isi = file_get_contents($this->folder . '/' . $berkas);
            if ($isi === false) {
                throw new \RuntimeException("Berkas database/$berkas tidak bisa dibaca.");
            }
            foreach (self::pisahkan($isi) as $pernyataan) {
                $this->db->pdo->exec($pernyataan);
            }
        }
    }

    /** @return list<string> */
    public static function pisahkan(string $sql): array
    {
        $hasil = [];
        $penutup = ';';
        $kumpul = '';
        foreach (preg_split('/\R/', $sql) ?: [] as $baris) {
            if (preg_match('/^DELIMITER\s+(\S+)\s*$/', $baris, $m)) {
                $penutup = $m[1];
                continue;
            }
            if ($kumpul === '' && (trim($baris) === '' || str_starts_with(ltrim($baris), '--'))) {
                continue;
            }
            $kumpul .= $baris . "\n";
            if (str_ends_with(rtrim($baris), $penutup)) {
                $hasil[] = substr(rtrim($kumpul), 0, -strlen($penutup));
                $kumpul = '';
            }
        }
        if (trim($kumpul) !== '') {
            throw new \RuntimeException('Berkas SQL berakhir di tengah pernyataan: ' . mb_substr(trim($kumpul), 0, 80));
        }

        return $hasil;
    }
}

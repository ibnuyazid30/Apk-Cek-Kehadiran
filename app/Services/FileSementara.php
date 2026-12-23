<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Core\Waktu;

/** Data pratinjau yang menunggu persetujuan. Hanya pengunggahnya yang bisa membukanya. */
final class FileSementara
{
    private const UMUR_JAM = 24;

    public function __construct(private readonly string $folder, private readonly int $userId)
    {
    }

    /**
     * @param array<string, mixed> $data
     * @return string token
     */
    public function buat(string $jenis, array $data): string
    {
        $this->bersihkan();
        $token = bin2hex(random_bytes(16));
        $this->tulis($token, ['jenis_berkas' => $jenis, 'user_id' => $this->userId, 'selesai' => false] + $data);

        return $token;
    }

    /** @return array<string, mixed> */
    public function baca(string $jenis, string $token): array
    {
        $isi = preg_match('/^[0-9a-f]{32}$/D', $token) ? @file_get_contents($this->path($token)) : false;
        $data = $isi === false ? null : json_decode($isi, true);
        if (!is_array($data) || $data['jenis_berkas'] !== $jenis || $data['user_id'] !== $this->userId) {
            throw new HttpException(404, 'Pratinjau ini tidak ditemukan atau sudah lebih dari 24 jam. Unggah ulang berkasnya.');
        }

        return $data;
    }

    /**
     * Proses tepat satu kali, walaupun tombolnya ditekan dua kali bersamaan.
     *
     * @param callable(array<string, mixed>): array<string, mixed> $kerja mengembalikan data pengganti
     */
    public function selesaikan(string $jenis, string $token, callable $kerja): void
    {
        $this->baca($jenis, $token);
        $kunci = fopen($this->path($token) . '.kunci', 'c');
        if ($kunci === false || !flock($kunci, LOCK_EX)) {
            throw new \RuntimeException('Berkas kunci tidak bisa dibuat. Periksa izin folder storage/import.');
        }
        try {
            $data = $this->baca($jenis, $token);
            if (!$data['selesai']) {
                $this->tulis($token, ['selesai' => true] + $kerja($data) + $data);
            }
        } finally {
            flock($kunci, LOCK_UN);
            fclose($kunci);
        }
    }

    /** @return int jumlah berkas lebih tua dari 24 jam yang dihapus */
    public function bersihkan(): int
    {
        $batas = Waktu::sekarang()->getTimestamp() - self::UMUR_JAM * 3600;
        $jumlah = 0;
        foreach (glob($this->folder . '/*.json*') ?: [] as $f) {
            if ((int) @filemtime($f) < $batas && @unlink($f)) {
                $jumlah++;
            }
        }

        return $jumlah;
    }

    /** @param array<string, mixed> $data */
    private function tulis(string $token, array $data): void
    {
        $sementara = $this->path($token) . '.tmp';
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (file_put_contents($sementara, $json) === false || !rename($sementara, $this->path($token))) {
            throw new \RuntimeException('Berkas sementara tidak bisa disimpan. Periksa izin folder storage/import.');
        }
    }

    private function path(string $token): string
    {
        return $this->folder . '/' . $token . '.json';
    }
}

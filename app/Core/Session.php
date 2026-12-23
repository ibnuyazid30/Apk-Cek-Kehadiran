<?php

declare(strict_types=1);

namespace App\Core;

/** Sesi di memori, dipakai langsung oleh tes. Versi browser ada di PhpSession. */
class Session
{
    /** @param array<string, mixed> $data */
    public function __construct(protected array $data = [])
    {
    }

    public function ambil(string $kunci, mixed $bawaan = null): mixed
    {
        return $this->data[$kunci] ?? $bawaan;
    }

    public function simpan(string $kunci, mixed $nilai): void
    {
        $this->data[$kunci] = $nilai;
    }

    public function hapus(string $kunci): void
    {
        unset($this->data[$kunci]);
    }

    /** Kosongkan seluruh isi dan ganti ID sesi. */
    public function kosongkan(): void
    {
        $this->data = [];
        $this->gantiId();
    }

    public function gantiId(): void
    {
    }

    public function flash(string $tipe, string $pesan): void
    {
        $this->data['flash'][] = ['tipe' => $tipe, 'pesan' => $pesan];
    }

    /** @return list<array{tipe: string, pesan: string}> */
    public function ambilFlash(): array
    {
        $flash = $this->data['flash'] ?? [];
        unset($this->data['flash']);

        return $flash;
    }

    /**
     * Titipkan isian form dan pesan kesalahannya untuk halaman berikutnya.
     *
     * @param array<string, string> $galat
     * @param array<string, mixed> $lama
     */
    public function titipForm(array $galat, array $lama = []): void
    {
        $this->data['form'] = ['galat' => $galat, 'lama' => $lama];
    }

    /** @return array{galat: array<string, string>, lama: array<string, mixed>} */
    public function ambilForm(): array
    {
        $form = $this->data['form'] ?? ['galat' => [], 'lama' => []];
        unset($this->data['form']);

        return $form;
    }
}

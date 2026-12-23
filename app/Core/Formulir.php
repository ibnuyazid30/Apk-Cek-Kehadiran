<?php

declare(strict_types=1);

namespace App\Core;

/** Membuat kolom formulir lengkap dengan label, isian lama, dan pesan kesalahannya. */
final class Formulir
{
    /**
     * @param array<string, string> $galat
     * @param array<string, mixed> $nilai
     */
    private function __construct(private readonly array $galat, private readonly array $nilai)
    {
    }

    /**
     * @param array{galat: array<string, string>, lama: array<string, mixed>} $titipan isian yang gagal disimpan
     * @param array<string, mixed> $awal nilai dari database
     */
    public static function dari(array $titipan, array $awal = []): self
    {
        return new self($titipan['galat'], $titipan['lama'] === [] ? $awal : $titipan['lama'] + $awal);
    }

    public function nilai(string $nama): string
    {
        $nilai = $this->nilai[$nama] ?? '';

        return is_scalar($nilai) ? (string) $nilai : '';
    }

    /** @return array<string, string> */
    public function semuaGalat(): array
    {
        return $this->galat;
    }

    /** @param array<string, string|int|bool> $atribut */
    public function teks(string $nama, string $label, string $bantuan = '', array $atribut = []): string
    {
        $atribut += ['type' => 'text'];
        $nilai = $atribut['type'] === 'password' ? '' : $this->nilai($nama);

        return $this->bungkus($nama, $label, $bantuan, '<input class="form-control' . $this->kelasGalat($nama) . '" id="' . e($nama) . '" name="' . e($nama)
            . '" value="' . e($nilai) . '"' . $this->atribut($nama, $bantuan, $atribut) . '>');
    }

    /** @param array<string, string|int|bool> $atribut */
    public function area(string $nama, string $label, string $bantuan = '', array $atribut = []): string
    {
        return $this->bungkus($nama, $label, $bantuan, '<textarea class="form-control' . $this->kelasGalat($nama) . '" id="' . e($nama) . '" name="' . e($nama)
            . '"' . $this->atribut($nama, $bantuan, $atribut + ['rows' => 2]) . '>' . "\n" . e($this->nilai($nama)) . '</textarea>');
    }

    /**
     * @param array<int|string, string> $pilihan
     * @param array<string, string|int|bool> $atribut
     */
    public function pilih(string $nama, string $label, array $pilihan, string $bantuan = '', array $atribut = []): string
    {
        $isi = '';
        foreach ($pilihan as $nilai => $teks) {
            $isi .= '<option value="' . e((string) $nilai) . '"' . ((string) $nilai === $this->nilai($nama) ? ' selected' : '') . '>' . e($teks) . '</option>';
        }

        return $this->bungkus($nama, $label, $bantuan, '<select class="form-select' . $this->kelasGalat($nama) . '" id="' . e($nama) . '" name="' . e($nama)
            . '"' . $this->atribut($nama, $bantuan, $atribut) . '>' . $isi . '</select>');
    }

    private function kelasGalat(string $nama): string
    {
        return isset($this->galat[$nama]) ? ' is-invalid' : '';
    }

    /** @param array<string, string|int|bool> $atribut */
    private function atribut(string $nama, string $bantuan, array $atribut): string
    {
        $rujukan = array_filter([isset($this->galat[$nama]) ? "$nama-galat" : '', $bantuan !== '' ? "$nama-bantuan" : '']);
        if ($rujukan !== []) {
            $atribut['aria-describedby'] = implode(' ', $rujukan);
        }
        $html = '';
        foreach ($atribut as $kunci => $nilai) {
            if ($nilai !== false) {
                $html .= ' ' . e($kunci) . ($nilai === true ? '' : '="' . e((string) $nilai) . '"');
            }
        }

        return $html;
    }

    private function bungkus(string $nama, string $label, string $bantuan, string $kontrol): string
    {
        return '<div class="mb-3"><label class="form-label" for="' . e($nama) . '">' . e($label) . '</label>' . $kontrol
            . (isset($this->galat[$nama]) ? '<div class="invalid-feedback" id="' . e($nama) . '-galat">' . e($this->galat[$nama]) . '</div>' : '')
            . ($bantuan !== '' ? '<div class="form-text" id="' . e($nama) . '-bantuan">' . e($bantuan) . '</div>' : '')
            . '</div>';
    }
}

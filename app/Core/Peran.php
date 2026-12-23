<?php

declare(strict_types=1);

namespace App\Core;

/** Hak akses satu pengguna, dihitung ulang dari data semester aktif pada setiap permintaan. */
final class Peran
{
    /**
     * @param array{id: int, nama: string}|null $kelasWali kelas yang diwali di semester aktif
     * @param array{id: int, nama: string}|null $kelasSekretaris kelas tempat menjadi sekretaris di semester aktif
     */
    public function __construct(
        public readonly bool $admin = false,
        public readonly bool $guru = false,
        public readonly ?array $kelasWali = null,
        public readonly bool $guruMapel = false,
        public readonly bool $punyaRiwayatMengajar = false,
        public readonly ?array $kelasSekretaris = null,
    ) {
    }

    public function punya(string $peran): bool
    {
        return match ($peran) {
            'admin' => $this->admin,
            'guru' => $this->guru,
            'wali_kelas' => $this->kelasWali !== null,
            'guru_mapel' => $this->guruMapel,
            'sekretaris' => $this->kelasSekretaris !== null,
            default => throw new \InvalidArgumentException("Peran '$peran' tidak dikenal."),
        };
    }

    /** @return list<string> */
    public function label(): array
    {
        $label = [];
        if ($this->admin) {
            $label[] = 'Admin';
        }
        if ($this->kelasWali !== null) {
            $label[] = 'Wali Kelas ' . $this->kelasWali['nama'];
        }
        if ($this->guruMapel) {
            $label[] = 'Guru Mapel';
        }
        if ($this->kelasSekretaris !== null) {
            $label[] = 'Sekretaris ' . $this->kelasSekretaris['nama'];
        }

        return $label;
    }
}

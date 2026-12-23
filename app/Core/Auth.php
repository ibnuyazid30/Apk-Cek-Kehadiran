<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\User;
use App\Services\PeranService;

/**
 * Identitas pengguna pada permintaan ini. Sesi hanya menyimpan ID pengguna dan
 * sidik password; nama, status akun, dan peran selalu dibaca ulang dari database.
 */
final class Auth
{
    private ?Pengguna $pengguna = null;

    private bool $dimuat = false;

    public function __construct(
        private readonly Session $sesi,
        private readonly User $user,
        private readonly PeranService $peran,
    ) {
    }

    public function pengguna(): ?Pengguna
    {
        if ($this->dimuat) {
            return $this->pengguna;
        }
        $this->dimuat = true;

        $id = $this->sesi->ambil('user_id');
        if (!is_int($id)) {
            return null;
        }

        $baris = $this->user->cari($id);
        if ($baris === null || !User::bolehMasuk($baris)) {
            $this->sesi->kosongkan();
            $this->sesi->flash('peringatan', 'Akun Anda sudah tidak aktif. Hubungi Admin sekolah bila ini keliru.');

            return null;
        }
        if (!hash_equals(self::sidik($baris['password_hash']), (string) $this->sesi->ambil('sidik', ''))) {
            $this->sesi->kosongkan();
            $this->sesi->flash('peringatan', 'Password akun ini baru saja diganti. Silakan masuk lagi.');

            return null;
        }

        return $this->pengguna = new Pengguna(
            id: $baris['id'],
            username: $baris['username'],
            nama: $baris['nama'],
            tipe: $baris['tipe'],
            guruId: $baris['guru_id'],
            siswaId: $baris['siswa_id'],
            wajibGantiPassword: (bool) $baris['wajib_ganti_password'],
            peran: $this->peran->untuk($baris['tipe'], $baris['guru_id'], $baris['siswa_id']),
        );
    }

    /** Dipanggil setelah password terbukti benar, atau setelah password diganti. */
    public function masuk(int $userId, string $passwordHash): void
    {
        $flash = $this->sesi->ambilFlash();
        $this->sesi->kosongkan();
        $this->sesi->simpan('user_id', $userId);
        $this->sesi->simpan('sidik', self::sidik($passwordHash));
        foreach ($flash as $f) {
            $this->sesi->flash($f['tipe'], $f['pesan']);
        }
        $this->dimuat = false;
        $this->pengguna = null;
    }

    public function keluar(): void
    {
        $this->sesi->kosongkan();
        $this->dimuat = true;
        $this->pengguna = null;
    }

    /** Berubah bersama password, sehingga sesi lama di perangkat lain ikut berakhir. */
    private static function sidik(string $passwordHash): string
    {
        return hash('sha256', $passwordHash);
    }
}

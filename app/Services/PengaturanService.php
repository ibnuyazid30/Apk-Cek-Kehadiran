<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Berkas;
use App\Core\Database;
use App\Models\Pengaturan;

final class PengaturanService
{
    public const ZONA = [
        'Asia/Jakarta' => 'WIB (Jakarta, Sumatra, Jawa, Kalimantan Barat dan Tengah)',
        'Asia/Makassar' => 'WITA (Makassar, Bali, Nusa Tenggara, Kalimantan Timur, Utara, dan Selatan)',
        'Asia/Jayapura' => 'WIT (Jayapura, Maluku, Papua)',
    ];

    public const LOGO = ['logo_sekolah' => 'Logo sekolah', 'logo_pemda' => 'Logo pemda'];

    public const MAKS_LOGO = 1024 * 1024;

    private const TIPE_LOGO = ['image/png' => 'png', 'image/jpeg' => 'jpg'];

    private const TEKS = [
        'kop_instansi', 'nama_sekolah', 'alamat_sekolah', 'kepala_sekolah_nama', 'kepala_sekolah_nip', 'zona_waktu',
        'batas_hari_edit_guru', 'ambang_rajin', 'ambang_cukup', 'batas_alpa', 'batas_cabut',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly Pengaturan $pengaturan,
        private readonly PasswordService $password,
        private readonly AuditService $audit,
        private readonly string $folderLogo,
    ) {
    }

    /** @return array<string, string|null> */
    public function untukFormulir(): array
    {
        $hasil = [];
        foreach (self::TEKS as $k) {
            $hasil[$k] = $this->pengaturan->ambil($k);
        }

        return $hasil;
    }

    /**
     * @param array<string, string> $isi
     * @param array{password_default_guru: string, password_default_sekretaris: string} $sandi kosong = tidak diubah
     * @param array<string, Berkas|null> $logo
     * @param list<string> $hapusLogo
     */
    public function simpan(array $isi, array $sandi, array $logo, array $hapusLogo): void
    {
        $isi['kop_instansi'] = trim((string) preg_replace('/\R/', "\n", $isi['kop_instansi']));
        $galat = [
            'kop_instansi' => Periksa::teks($isi['kop_instansi'], 'Kop instansi', 300, false)
                ?? (substr_count($isi['kop_instansi'], "\n") > 2 ? 'Kop instansi maksimal 3 baris.' : null),
            'nama_sekolah' => Periksa::teks($isi['nama_sekolah'], 'Nama sekolah', 150),
            'alamat_sekolah' => Periksa::teks($isi['alamat_sekolah'], 'Alamat', 300, false),
            'kepala_sekolah_nama' => Periksa::teks($isi['kepala_sekolah_nama'], 'Nama kepala sekolah', 100, false),
            'kepala_sekolah_nip' => Periksa::nip($isi['kepala_sekolah_nip']),
            'zona_waktu' => Periksa::pilihan($isi['zona_waktu'], 'zona waktu', array_keys(self::ZONA)),
            'batas_hari_edit_guru' => Periksa::angka($isi['batas_hari_edit_guru'], 'Batas hari edit', 0, 60),
            'ambang_rajin' => Periksa::angka($isi['ambang_rajin'], 'Ambang Rajin', 1, 100),
            'ambang_cukup' => Periksa::angka($isi['ambang_cukup'], 'Ambang Cukup', 0, 99),
            'batas_alpa' => Periksa::angka($isi['batas_alpa'], 'Batas alpa', 0, 30),
            'batas_cabut' => Periksa::angka($isi['batas_cabut'], 'Batas cabut', 0, 100),
        ];
        if ($galat['ambang_rajin'] === null && $galat['ambang_cukup'] === null && (int) $isi['ambang_cukup'] >= (int) $isi['ambang_rajin']) {
            $galat['ambang_cukup'] = 'Ambang Cukup harus lebih kecil dari ambang Rajin.';
        }
        foreach ($sandi as $k => $p) {
            $galat[$k] = $p === '' ? null : PasswordService::periksaDefault($p);
        }
        $ekstensi = [];
        foreach ($logo as $k => $berkas) {
            if ($berkas !== null) {
                $galat[$k] = self::periksaLogo($berkas, $ekstensi[$k]);
            }
        }
        ValidasiException::bilaAda($galat);

        $baru = array_intersect_key($isi, array_flip(self::TEKS));
        $tersimpan = [];
        try {
            foreach ($logo as $k => $berkas) {
                if ($berkas !== null) {
                    $nama = bin2hex(random_bytes(16)) . '.' . $ekstensi[$k];
                    $this->simpanBerkas($berkas, $nama);
                    $tersimpan[] = $nama;
                    $baru[$k] = $nama;
                } elseif (in_array($k, $hapusLogo, true)) {
                    $baru[$k] = null;
                }
            }
            $lama = array_map(fn (string $k): ?string => $this->pengaturan->ambil($k), array_combine(array_keys($baru), array_keys($baru)));
            $this->db->transaksi(function () use ($baru, $lama, $sandi): void {
                foreach ($baru as $k => $nilai) {
                    $this->pengaturan->simpan($k, $nilai);
                }
                $berubah = array_filter($baru, static fn (?string $n, string $k): bool => $n !== $lama[$k], ARRAY_FILTER_USE_BOTH);
                $catatanSandi = [];
                foreach ($sandi as $k => $p) {
                    if ($p !== '') {
                        $this->pengaturan->simpan($k, $this->password->hash($p));
                        $catatanSandi[$k] = '(diganti)';
                    }
                }
                if ($berubah !== [] || $catatanSandi !== []) {
                    $this->audit->catat('ubah', 'pengaturan', null, array_intersect_key($lama, $berubah), $berubah + $catatanSandi);
                }
            });
        } catch (\Throwable $e) {
            foreach ($tersimpan as $nama) {
                @unlink($this->folderLogo . '/' . $nama);
            }
            throw $e;
        }

        foreach (array_keys(self::LOGO) as $k) {
            if (array_key_exists($k, $baru) && $lama[$k] !== null) {
                @unlink($this->folderLogo . '/' . $lama[$k]);
            }
        }
    }

    /** @return array{path: string, mime: string}|null */
    public function logo(string $kunci): ?array
    {
        $nama = isset(self::LOGO[$kunci]) ? $this->pengaturan->ambil($kunci) : null;
        $path = $this->folderLogo . '/' . basename((string) $nama);

        return $nama !== null && is_file($path)
            ? ['path' => $path, 'mime' => str_ends_with($nama, '.png') ? 'image/png' : 'image/jpeg']
            : null;
    }

    private static function periksaLogo(Berkas $b, ?string &$ekstensi): ?string
    {
        if ($b->terlaluBesar(self::MAKS_LOGO)) {
            return 'Ukuran logo maksimal 1 MB. Perkecil gambarnya lalu unggah lagi.';
        }
        if ($b->galat !== UPLOAD_ERR_OK) {
            return 'Logo gagal diunggah. Coba lagi.';
        }
        // Isi berkas yang diperiksa, bukan nama atau tipe yang dikirim browser.
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($b->path);
        $ekstensi = self::TIPE_LOGO[$mime] ?? null;
        $info = $ekstensi === null ? false : @getimagesize($b->path);
        if ($info === false || $info['mime'] !== $mime) {
            return 'Logo harus berupa gambar PNG atau JPG.';
        }

        return max($info[0], $info[1]) > 3000 ? 'Ukuran gambar maksimal 3000 x 3000 piksel. Perkecil lalu unggah lagi.' : null;
    }

    private function simpanBerkas(Berkas $b, string $nama): void
    {
        if (!is_dir($this->folderLogo) && !mkdir($this->folderLogo, 0750, true) && !is_dir($this->folderLogo)) {
            throw new \RuntimeException('Folder logo tidak bisa dibuat. Periksa izin storage/upload.');
        }
        if (!copy($b->path, $this->folderLogo . '/' . $nama)) {
            throw new \RuntimeException('Logo tidak bisa disimpan. Periksa izin storage/upload.');
        }
    }
}

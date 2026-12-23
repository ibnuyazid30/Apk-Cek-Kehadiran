<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Formulir;
use App\Core\Request;
use App\Core\Response;
use App\Models\Kelas;
use App\Models\Semester;
use App\Services\AktivasiService;
use App\Services\AturanException;
use App\Services\KelasService;
use App\Services\KenaikanService;
use App\Services\SalinSemesterService;
use App\Services\SemesterService;
use App\Services\SiswaService;

/** Menyiapkan semester Draft sampai aktif: salin data, kenaikan kelas, lalu aktivasi. */
final class PergantianController extends Controller
{
    public function siapkan(Request $req): Response
    {
        $semester = $this->draft($req);
        $asal = $this->app->semester->sebelum($semester);
        $kenaikan = null;
        if ($asal !== null && $asal['status'] === 'aktif' && $asal['tahun_ajaran'] !== $semester['tahun_ajaran']) {
            $siswa = $this->kenaikan($req)->daftarSiswa($asal['id'], $semester['id']);
            $kenaikan = ['jumlah' => count($siswa), 'belum' => KenaikanService::tanpaTujuan($siswa)];
        }

        return $this->app->tampilkan('admin/semester/siapkan', [
            'judul' => 'Siapkan ' . Semester::label($semester),
            'semester' => $semester,
            'asal' => $asal,
            'aktif' => $this->app->semester->aktif(),
            'salin' => $asal === null ? [] : $this->salinan($req)->pilihan($asal, $semester),
            'kenaikan' => $kenaikan,
            'kesiapan' => $this->aktivasi($req)->kesiapan($semester),
        ]);
    }

    public function salin(Request $req): Response
    {
        $id = $req->id('id');
        $tujuan = "/admin/semester/$id/siapkan";

        return $this->proses($req, $tujuan, $tujuan, function () use ($req, $id): string {
            $hasil = $this->salinan($req)->salin($id, array_values(array_filter($req->larik('bagian'), is_string(...))));
            if ($hasil === []) {
                return 'Tidak ada yang disalin karena bagian yang dicentang sudah terisi.';
            }
            $rincian = array_map(
                static fn (string $b, int $n): string => mb_strtolower(SalinSemesterService::BAGIAN[$b]) . " ($n)",
                array_keys($hasil),
                $hasil,
            );

            return 'Tersalin: ' . implode(', ', $rincian) . '.';
        });
    }

    public function formKenaikan(Request $req): Response
    {
        ['baru' => $baru, 'asal' => $asal] = $this->kenaikan($req)->semester($req->id('id'));
        $titipan = $this->app->sesi->ambilForm();
        $perKelas = [];
        foreach ($this->kenaikan($req)->daftarSiswa($asal['id'], $baru['id']) as $s) {
            $perKelas[$s['kelas_id']][] = $s;
        }
        $baris = [];
        foreach ($this->kelas()->daftar($asal['id']) as $k) {
            $siswa = $perKelas[$k['id']] ?? [];
            if ($siswa !== []) {
                [$tujuan, $kelasTujuan] = KenaikanService::tujuanKelas($siswa);
                $baris[] = [
                    'id' => $k['id'],
                    'nama' => $k['nama'],
                    'jumlah' => count($siswa),
                    'belum' => KenaikanService::tanpaTujuan($siswa),
                    'khusus' => array_sum(array_column($siswa, 'diatur_per_siswa')),
                    'tujuan' => is_string($titipan['lama']['tujuan'][$k['id']] ?? null) ? $titipan['lama']['tujuan'][$k['id']] : (string) ($kelasTujuan ?? $tujuan),
                    'galat' => $titipan['galat']["kelas_{$k['id']}"] ?? null,
                ];
            }
        }

        return $this->app->tampilkan('admin/semester/kenaikan', [
            'judul' => 'Kenaikan Kelas',
            'baru' => $baru,
            'asal' => $asal,
            'baris' => $baris,
            'kelasBaru' => $this->kelas()->pilihan($baru['id']),
            'form' => Formulir::dari($titipan),
        ]);
    }

    /** Pilihan tujuan dan kelas baru dikirim bersama, supaya pilihan yang belum disimpan tidak hilang. */
    public function simpanKenaikan(Request $req): Response
    {
        $id = $req->id('id');
        $tujuan = "/admin/semester/$id/kenaikan";

        return $this->proses($req, $tujuan, $tujuan, fn (): string => $this->app->db->transaksi(function () use ($req, $id): string {
            $this->kenaikan($req)->simpanPerKelas($id, self::teksSaja($req->larik('tujuan')));
            if ($req->teks('nama') === '') {
                return 'Pilihan kenaikan tersimpan.';
            }
            (new KelasService($this->app->db, $this->app->audit($req)))
                ->simpan(null, $id, ['nama' => $req->teks('nama'), 'tingkat' => $req->teks('tingkat'), 'wali_kelas_id' => null]);

            return 'Kelas ' . $req->teks('nama') . ' ditambahkan dan pilihan kenaikan tersimpan.';
        }));
    }

    public function formPerSiswa(Request $req): Response
    {
        ['baru' => $baru, 'asal' => $asal] = $this->kenaikan($req)->semester($req->id('id'));
        $kelas = $this->kelasAsal($asal['id'], $req->id('kelas'));
        $siswa = $this->kenaikan($req)->daftarSiswa($asal['id'], $baru['id'], $kelas['id']);
        $titipan = $this->app->sesi->ambilForm();
        foreach ($siswa as &$s) {
            $lama = $titipan['lama']['siswa'][$s['siswa_id']] ?? null;
            $s['nilai'] = is_string($lama) ? $lama : match (true) {
                $s['diatur_per_siswa'] === 0 => '',
                $s['tujuan'] === null => 'belum',
                default => $s['tujuan'] . ($s['kelas_tujuan_id'] === null ? '' : ":{$s['kelas_tujuan_id']}"),
            };
        }
        unset($s);

        return $this->app->tampilkan('admin/semester/kenaikan-siswa', [
            'judul' => "Kenaikan Siswa {$kelas['nama']}",
            'baru' => $baru,
            'kelas' => $kelas,
            'siswa' => $siswa,
            'kelasBaru' => $this->kelas()->daftar($baru['id']),
            'ikut' => KenaikanService::tujuanKelas($siswa),
            'galat' => $titipan['galat'],
        ]);
    }

    public function simpanPerSiswa(Request $req): Response
    {
        $id = $req->id('id');
        $kelas = $req->id('kelas');

        return $this->proses($req, "/admin/semester/$id/kenaikan", "/admin/semester/$id/kenaikan/$kelas", function () use ($req, $id, $kelas): string {
            $this->kenaikan($req)->simpanPerSiswa($id, $kelas, self::teksSaja($req->larik('siswa')));

            return 'Pilihan siswa tersimpan.';
        });
    }

    public function ringkasan(Request $req): Response
    {
        ['baru' => $baru, 'asal' => $asal] = $this->kenaikan($req)->semester($req->id('id'));
        $siswa = $this->kenaikan($req)->daftarSiswa($asal['id'], $baru['id']);
        $namaAsal = $this->kelas()->pilihan($asal['id']);
        $kelompok = array_fill_keys(['belum', ...array_keys($this->kelas()->pilihan($baru['id'])), ...array_keys(KenaikanService::STATUS)], []);
        foreach ($siswa as $s) {
            $kunci = KenaikanService::punyaTujuan($s) ? $s['kelas_tujuan_id'] ?? $s['tujuan'] : 'belum';
            $kelompok[$kunci][$namaAsal[$s['kelas_id']]][] = $s['nama'] . ($s['tujuan'] === 'tinggal' ? ' (tinggal kelas)' : '');
        }

        return $this->app->tampilkan('admin/semester/ringkasan', [
            'judul' => 'Ringkasan Kenaikan',
            'baru' => $baru,
            'asal' => $asal,
            'jumlah' => count($siswa),
            'belum' => KenaikanService::tanpaTujuan($siswa),
            'kelompok' => array_filter($kelompok),
            'label' => ['belum' => 'Belum punya tujuan'] + $this->kelas()->pilihan($baru['id']) + KenaikanService::STATUS,
        ]);
    }

    public function prosesKenaikan(Request $req): Response
    {
        $id = $req->id('id');

        return $this->proses($req, "/admin/semester/$id/siapkan", "/admin/semester/$id/kenaikan/ringkasan", fn (): string => 'Kenaikan diproses. '
            . $this->kenaikan($req)->proses($id) . ' siswa sudah punya kelas di semester baru. Status Lulus, Pindah, dan Keluar berlaku saat semester diaktifkan.');
    }

    public function aktifkan(Request $req): Response
    {
        $id = $req->id('id');

        return $this->proses($req, '/admin/semester', "/admin/semester/$id/siapkan", fn (): string => $this->aktivasi($req)->aktifkan($id) . ' sekarang menjadi semester aktif.');
    }

    /** @return array<string, mixed> */
    private function draft(Request $req): array
    {
        (new SemesterService($this->app->db, $this->app->audit($req)))->ambil($req->id('id'));
        $semester = $this->app->db->satu("SELECT * FROM semester WHERE id = ? AND status = 'draft'", [$req->id('id')]);

        return $semester ?? throw new AturanException('Hanya semester Draft yang bisa disiapkan.');
    }

    /** @return array<string, mixed> */
    private function kelasAsal(int $semesterId, int $kelasId): array
    {
        return $this->app->db->satu('SELECT id, nama, tingkat FROM kelas WHERE id = ? AND semester_id = ?', [$kelasId, $semesterId])
            ?? throw new AturanException('Kelas asal tidak ditemukan.');
    }

    /**
     * @param array<mixed> $isian
     * @return array<int, string>
     */
    private static function teksSaja(array $isian): array
    {
        return array_filter($isian, static fn (mixed $v, int|string $k): bool => is_int($k) && is_string($v), ARRAY_FILTER_USE_BOTH);
    }

    private function kelas(): Kelas
    {
        return new Kelas($this->app->db);
    }

    private function salinan(Request $req): SalinSemesterService
    {
        return new SalinSemesterService($this->app->db, $this->siswa($req), $this->app->audit($req));
    }

    private function kenaikan(Request $req): KenaikanService
    {
        return new KenaikanService($this->app->db, $this->siswa($req), $this->app->audit($req));
    }

    private function aktivasi(Request $req): AktivasiService
    {
        return new AktivasiService($this->app->db, $this->kenaikan($req), $this->app->audit($req));
    }

    private function siswa(Request $req): SiswaService
    {
        return new SiswaService($this->app->db, $this->app->audit($req));
    }
}

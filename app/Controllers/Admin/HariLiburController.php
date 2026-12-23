<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Formulir;
use App\Core\Request;
use App\Core\Response;
use App\Core\Waktu;
use App\Services\Csv;
use App\Services\HariLiburService;
use App\Services\KalenderLibur;
use App\Services\ValidasiException;

final class HariLiburController extends Controller
{
    private const DASAR = '/admin/hari-libur';

    private const BERKAS = 'libur';

    public function daftar(Request $req): Response
    {
        $tahunIni = (int) Waktu::sekarang()->format('Y');
        $tahun = array_column($this->app->db->semua('SELECT DISTINCT YEAR(tanggal) AS t FROM hari_libur'), 't');
        $tahun = array_unique([...$tahun, $tahunIni]);
        rsort($tahun);
        $pilih = in_array((int) $req->teks('tahun'), $tahun, true) ? (int) $req->teks('tahun') : $tahunIni;

        return $this->app->tampilkan('admin/hari-libur/daftar', [
            'judul' => 'Hari Libur',
            'form' => Formulir::dari($this->app->sesi->ambilForm()),
            'pilihanTahun' => $tahun,
            'tahun' => $pilih,
            'libur' => $this->app->db->semua(
                "SELECT l.id, l.tanggal, l.keterangan,
                        EXISTS (SELECT 1 FROM semester s WHERE s.status = 'arsip' AND l.tanggal BETWEEN s.tgl_mulai AND s.tgl_selesai) AS arsip,
                        (SELECT COUNT(DISTINCT kelas_id) FROM sesi_kehadiran k WHERE k.tanggal = l.tanggal) AS kehadiran
                 FROM hari_libur l WHERE l.tanggal BETWEEN ? AND ? ORDER BY l.tanggal",
                ["$pilih-01-01", "$pilih-12-31"],
            ),
        ]);
    }

    public function tambah(Request $req): Response
    {
        $tujuan = self::DASAR . (preg_match('/^[0-9]{4}(?=-)/', $req->teks('tanggal'), $m) ? '?tahun=' . $m[0] : '');

        return $this->proses($req, $tujuan, self::DASAR, function () use ($req): string {
            $this->layanan($req)->tambah($req->teks('tanggal'), $req->teks('keterangan'), $req->teks('yakin') === '1');

            return Waktu::hariTanggal($req->teks('tanggal')) . ' ditambahkan sebagai hari libur.';
        });
    }

    public function hapus(Request $req): Response
    {
        $tujuan = $this->kembali($req, self::DASAR);

        return $this->proses($req, $tujuan, $tujuan, fn (): string => $this->layanan($req)->hapus($req->id('id')) . ' tidak lagi menjadi hari libur.');
    }

    public function nasional(Request $req): Response
    {
        return $this->kePratinjau($req, fn (): array => KalenderLibur::urai(
            KalenderLibur::unduh($this->app->config->ambil('libur_ical_url')),
            $this->layanan($req)->awalUsulan(),
        ));
    }

    public function csv(Request $req): Response
    {
        return $this->kePratinjau($req, static function () use ($req): array {
            $berkas = $req->berkas('berkas');
            ValidasiException::bilaAda(['berkas' => Csv::periksaBerkas($berkas)]);
            \assert($berkas !== null);

            return HariLiburService::dariCsv((string) file_get_contents($berkas->path));
        });
    }

    public function pratinjau(Request $req): Response
    {
        $data = $this->app->fileSementara()->baca(self::BERKAS, $req->param('token'));
        if ($data['selesai']) {
            return Response::alihkan(self::DASAR);
        }
        $titipan = $this->app->sesi->ambilForm();

        return $this->app->tampilkan('admin/hari-libur/pratinjau', [
            'judul' => 'Pratinjau Hari Libur',
            'token' => $req->param('token'),
            'usulan' => $this->layanan($req)->pratinjau($data['usulan']),
            'lama' => $titipan['lama'],
            'galat' => $titipan['galat'],
        ]);
    }

    public function simpanPratinjau(Request $req): Response
    {
        $token = $req->param('token');

        return $this->proses($req, self::DASAR, self::DASAR . "/pratinjau/$token", function () use ($req, $token): string {
            $pesan = 'Hari libur ini sudah disimpan sebelumnya.';
            $this->app->fileSementara()->selesaikan(self::BERKAS, $token, function (array $data) use ($req, &$pesan): array {
                $ket = $req->larik('ket');
                $dipilih = [];
                foreach (array_keys($req->larik('pilih')) as $i) {
                    $dipilih[(int) $i] = is_string($ket[$i] ?? null) ? trim(mb_scrub($ket[$i], 'UTF-8')) : '';
                }
                $h = $this->layanan($req)->simpanPilihan($data['usulan'], $dipilih);
                $pesan = "{$h['tersimpan']} hari libur ditambahkan." . ($h['dilewati'] > 0 ? " {$h['dilewati']} dilewati karena sudah terdaftar atau berada di semester arsip." : '');

                return [];
            });

            return $pesan;
        });
    }

    public function template(Request $req): Response
    {
        return Response::unduhCsv(Csv::template($this->app->akar . '/database/contoh/hari-libur.csv'), 'template-hari-libur.csv');
    }

    /** @param callable(): list<array<string, mixed>> $ambil */
    private function kePratinjau(Request $req, callable $ambil): Response
    {
        $token = '';
        $res = $this->proses($req, self::DASAR, self::DASAR, function () use ($ambil, &$token): string {
            $token = $this->app->fileSementara()->buat(self::BERKAS, ['usulan' => $ambil()]);

            return 'Belum ada yang disimpan. Periksa daftarnya, lalu tekan Simpan.';
        });

        return $token === '' ? $res : Response::alihkan(self::DASAR . "/pratinjau/$token");
    }

    private function layanan(Request $req): HariLiburService
    {
        return new HariLiburService($this->app->db, $this->app->audit($req));
    }
}

<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Formulir;
use App\Core\Halaman;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Semester;
use App\Services\Csv;
use App\Services\GuruService;
use App\Services\ImportService;
use App\Services\KelasService;
use App\Services\MapelService;
use App\Services\SiswaService;
use App\Services\ValidasiException;

final class ImportController extends Controller
{
    private const BERKAS = 'import';

    public function index(Request $req): Response
    {
        $semua = array_values(array_filter($this->app->semester->semua(), static fn (array $s): bool => $s['status'] !== 'arsip'));

        return $this->app->tampilkan('admin/import/index', [
            'judul' => 'Import CSV',
            'req' => $req,
            'form' => Formulir::dari($this->app->sesi->ambilForm(), ['jenis' => $req->teks('jenis'), 'semester' => (string) (Semester::terpilih($semua, '')['id'] ?? '')]),
            'pilihanSemester' => Semester::pilihan($semua),
            'halaman' => Halaman::ambil(
                $this->app->db,
                'i.*, u.username',
                'import_log i LEFT JOIN users u ON u.id = i.user_id',
                [],
                'i.id DESC',
                (int) $req->teks('hal'),
                10,
            ),
        ]);
    }

    public function unggah(Request $req): Response
    {
        $token = '';
        $jenis = $req->teks('jenis');
        $res = $this->proses($req, '/admin/import', '/admin/import', function () use ($req, $jenis, &$token): string {
            $berkas = $req->berkas('berkas');
            ValidasiException::bilaAda([
                'jenis' => isset(ImportService::JENIS[$jenis]) ? null : 'Pilih jenis data yang akan diimpor.',
                'berkas' => Csv::periksaBerkas($berkas),
            ]);
            \assert($berkas !== null);
            $semester = in_array($jenis, ImportService::PER_SEMESTER, true) ? (int) $req->teks('semester') : null;
            $baris = Csv::baca((string) file_get_contents($berkas->path), ImportService::JENIS[$jenis]['kolom']);
            set_time_limit(180);
            $token = $this->app->fileSementara()->buat(self::BERKAS, [
                'jenis' => $jenis,
                'semester' => $semester,
                'nama_file' => $berkas->nama,
                'hasil' => $this->layanan($req)->pratinjau($jenis, $semester, $baris),
            ]);

            return 'Berkas terbaca dan belum ada yang disimpan. Periksa pratinjaunya, lalu tekan Proses.';
        });

        return $token === '' ? $res : Response::alihkan("/admin/import/$token");
    }

    public function pratinjau(Request $req): Response
    {
        $data = $this->app->fileSementara()->baca(self::BERKAS, $req->param('token'));
        $saring = $req->teks('status');
        $tampil = in_array($saring, ['baru', 'update', 'error'], true)
            ? array_values(array_filter($data['hasil'], static fn (array $h): bool => $h['status'] === $saring))
            : $data['hasil'];

        return $this->app->tampilkan('admin/import/pratinjau', [
            'judul' => ($data['selesai'] ? 'Hasil Import ' : 'Pratinjau Import ') . ImportService::JENIS[$data['jenis']]['label'],
            'req' => $req,
            'token' => $req->param('token'),
            'import' => $data,
            'hitung' => ImportService::hitung($data['hasil']),
            'semester' => $data['semester'] === null ? null : $this->app->db->satu('SELECT * FROM semester WHERE id = ?', [$data['semester']]),
            'halaman' => Halaman::dariLarik($tampil, (int) $req->teks('hal'), 50),
        ]);
    }

    public function prosesImport(Request $req): Response
    {
        $token = $req->param('token');

        return $this->proses($req, "/admin/import/$token", "/admin/import/$token", function () use ($req, $token): string {
            set_time_limit(180);
            $this->app->fileSementara()->selesaikan(self::BERKAS, $token, fn (array $data): array => [
                'hasil' => $this->layanan($req)->proses(
                    $data['jenis'],
                    $data['semester'],
                    array_map(static fn (array $h): array => ['no' => $h['no'], 'data' => $h['data']], $data['hasil']),
                    $data['nama_file'],
                    $this->pengguna()->id,
                ),
            ]);

            return 'Import selesai.';
        });
    }

    public function gagal(Request $req): Response
    {
        $data = $this->app->fileSementara()->baca(self::BERKAS, $req->param('token'));
        $baris = [];
        foreach ($data['hasil'] as $h) {
            if ($h['status'] === 'error') {
                $baris[] = [...array_values($h['data']), $h['alasan']];
            }
        }

        return Response::unduhCsv(
            Csv::tulis([...ImportService::JENIS[$data['jenis']]['kolom'], 'alasan'], $baris),
            "import-{$data['jenis']}-gagal.csv",
        );
    }

    public function template(Request $req): Response
    {
        $jenis = $req->param('jenis');
        if (!isset(ImportService::JENIS[$jenis])) {
            throw new HttpException(404);
        }

        return Response::unduhCsv(Csv::template($this->app->akar . "/database/contoh/$jenis.csv"), "template-$jenis.csv");
    }

    private function layanan(Request $req): ImportService
    {
        $db = $this->app->db;
        $audit = $this->app->audit($req);

        return new ImportService(
            $db,
            new GuruService($db, $this->app->passwordService(), $audit),
            new SiswaService($db, $audit),
            new MapelService($db, $audit),
            new KelasService($db, $audit),
            $audit,
        );
    }
}

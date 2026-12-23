<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Formulir;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\SemesterService;

final class SemesterController extends Controller
{
    public function daftar(Request $req): Response
    {
        return $this->app->tampilkan('admin/semester/daftar', ['judul' => 'Semester', 'semester' => $this->app->semester->semua()]);
    }

    public function formTambah(Request $req): Response
    {
        return $this->formulir(null);
    }

    public function formUbah(Request $req): Response
    {
        $semester = $this->layanan($req)->ambil($req->id('id'));
        if ($semester['status'] === 'arsip') {
            throw new HttpException(403, 'Semester arsip tidak bisa diubah.');
        }

        return $this->formulir($semester);
    }

    public function tambah(Request $req): Response
    {
        return $this->proses($req, '/admin/semester', '/admin/semester/tambah', function () use ($req): string {
            $this->layanan($req)->simpan(null, $this->isi($req));

            return 'Semester ditambahkan sebagai Draft. Tekan Siapkan untuk mengisi dan mengaktifkannya.';
        });
    }

    public function ubah(Request $req): Response
    {
        $id = $req->id('id');

        return $this->proses($req, '/admin/semester', "/admin/semester/$id", function () use ($req, $id): string {
            $this->layanan($req)->simpan($id, $this->isi($req));

            return 'Semester tersimpan.';
        });
    }

    public function hapus(Request $req): Response
    {
        return $this->proses(
            $req,
            '/admin/semester',
            '/admin/semester',
            fn (): string => 'Semester ' . $this->layanan($req)->hapus($req->id('id')) . ' beserta kelas dan jadwalnya dihapus.',
        );
    }

    /** @param array<string, mixed>|null $semester */
    private function formulir(?array $semester): Response
    {
        return $this->app->tampilkan('admin/semester/formulir', [
            'judul' => $semester === null ? 'Tambah Semester' : 'Ubah Semester',
            'semester' => $semester,
            'form' => Formulir::dari($this->app->sesi->ambilForm(), $semester ?? []),
        ]);
    }

    /** @return array{tahun_ajaran: string, semester: string, tgl_mulai: string, tgl_selesai: string} */
    private function isi(Request $req): array
    {
        return [
            'tahun_ajaran' => $req->teks('tahun_ajaran'),
            'semester' => $req->teks('semester'),
            'tgl_mulai' => $req->teks('tgl_mulai'),
            'tgl_selesai' => $req->teks('tgl_selesai'),
        ];
    }

    private function layanan(Request $req): SemesterService
    {
        return new SemesterService($this->app->db, $this->app->audit($req));
    }
}

<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Formulir;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\Semester;
use App\Services\KelasService;

final class KelasController extends Controller
{
    public function daftar(Request $req): Response
    {
        $semua = $this->app->semester->semua();
        $semester = Semester::terpilih($semua, $req->teks('semester'));

        return $this->app->tampilkan('admin/kelas/daftar', [
            'judul' => 'Kelas',
            'pilihanSemester' => Semester::pilihan($semua),
            'semester' => $semester,
            'kelas' => $semester === null ? [] : (new Kelas($this->app->db))->daftar($semester['id']),
        ]);
    }

    public function formTambah(Request $req): Response
    {
        return $this->formulir(null, Semester::terpilih($this->app->semester->semua(), $req->teks('semester')));
    }

    public function formUbah(Request $req): Response
    {
        $kelas = $this->layanan($req)->ambil($req->id('id'));

        return $this->formulir($kelas, Semester::terpilih($this->app->semester->semua(), (string) $kelas['semester_id']));
    }

    public function tambah(Request $req): Response
    {
        $semester = (int) $req->teks('semester');

        return $this->proses($req, "/admin/kelas?semester=$semester", "/admin/kelas/tambah?semester=$semester", function () use ($req, $semester): string {
            $this->layanan($req)->simpan(null, $semester, $this->isi($req));

            return 'Kelas ditambahkan.';
        });
    }

    public function ubah(Request $req): Response
    {
        $id = $req->id('id');
        $semester = $this->layanan($req)->ambil($id)['semester_id'];

        return $this->proses($req, "/admin/kelas?semester=$semester", "/admin/kelas/$id", function () use ($req, $id, $semester): string {
            $this->layanan($req)->simpan($id, $semester, $this->isi($req));

            return 'Data kelas tersimpan.';
        });
    }

    public function hapus(Request $req): Response
    {
        $id = $req->id('id');
        $semester = $this->layanan($req)->ambil($id)['semester_id'];

        return $this->proses(
            $req,
            "/admin/kelas?semester=$semester",
            "/admin/kelas/$id",
            fn (): string => 'Kelas ' . $this->layanan($req)->hapus($id)['nama'] . ' dihapus.',
        );
    }

    /**
     * @param array<string, mixed>|null $kelas
     * @param array<string, mixed>|null $semester
     */
    private function formulir(?array $kelas, ?array $semester): Response
    {
        if ($semester === null) {
            $this->app->sesi->flash('peringatan', 'Buat semester lebih dulu sebelum menambahkan kelas.');

            return Response::alihkan('/admin/semester');
        }
        if ($semester['status'] === 'arsip') {
            throw new HttpException(403, 'Kelas di semester arsip tidak bisa diubah.');
        }

        return $this->app->tampilkan('admin/kelas/formulir', [
            'judul' => $kelas === null ? 'Tambah Kelas' : 'Ubah Kelas',
            'kelas' => $kelas,
            'semester' => $semester,
            'form' => Formulir::dari($this->app->sesi->ambilForm(), $kelas ?? []),
            'guru' => (new Guru($this->app->db))->pilihan($kelas['wali_kelas_id'] ?? null),
        ]);
    }

    /** @return array{nama: string, tingkat: string, wali_kelas_id: int|null} */
    private function isi(Request $req): array
    {
        return [
            'nama' => $req->teks('nama'),
            'tingkat' => $req->teks('tingkat'),
            'wali_kelas_id' => $req->teks('wali_kelas_id') === '' ? null : (int) $req->teks('wali_kelas_id'),
        ];
    }

    private function layanan(Request $req): KelasService
    {
        return new KelasService($this->app->db, $this->app->audit($req));
    }
}

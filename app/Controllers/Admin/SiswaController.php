<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Formulir;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Kelas;
use App\Models\Semester;
use App\Models\Siswa;
use App\Services\SiswaService;

final class SiswaController extends Controller
{
    public function daftar(Request $req): Response
    {
        $semua = $this->app->semester->semua();
        $semester = Semester::terpilih($semua, $req->teks('semester'));
        $filter = [
            'cari' => $req->teks('cari'),
            'kelas' => $req->teks('kelas'),
            'tanpa_nis' => $req->teks('tanpa_nis') === '1',
            // Semester arsip menampilkan semua siswanya; selain itu hanya siswa aktif.
            'status' => array_key_exists('status', $req->query()) ? $req->teks('status') : (($semester['status'] ?? '') === 'arsip' ? '' : 'aktif'),
        ];
        $kelas = $semester === null ? [] : (new Kelas($this->app->db))->pilihan($semester['id']);
        // Kelas dari semester lain diabaikan saat pilihan semester diganti.
        if ($filter['kelas'] !== 'tanpa' && !isset($kelas[(int) $filter['kelas']])) {
            $filter['kelas'] = '';
        }

        return $this->app->tampilkan('admin/siswa/daftar', [
            'judul' => 'Siswa',
            'req' => $req,
            'pilihanSemester' => Semester::pilihan($semua),
            'semester' => $semester,
            'kelas' => $kelas,
            'filter' => $filter,
            'halaman' => (new Siswa($this->app->db))->daftar($semester, $filter, (int) $req->teks('hal')),
        ]);
    }

    public function formTambah(Request $req): Response
    {
        return $this->formulir($req, null, ['status' => 'aktif', 'kelas_id' => $req->teks('kelas')]);
    }

    public function formUbah(Request $req): Response
    {
        $semester = $this->semester($req);
        $siswa = $this->layanan($req)->ambil($req->id('id'), $semester['id'] ?? null);

        return $this->formulir($req, $siswa, $siswa);
    }

    public function tambah(Request $req): Response
    {
        $s = $this->semester($req)['id'] ?? null;

        return $this->proses($req, "/admin/siswa?semester=$s", "/admin/siswa/tambah?semester=$s", function () use ($req, $s): string {
            $this->layanan($req)->simpan(null, $s, $this->isi($req));

            return 'Siswa ditambahkan.';
        });
    }

    public function ubah(Request $req): Response
    {
        $id = $req->id('id');
        $s = $this->semester($req)['id'] ?? null;

        return $this->proses($req, "/admin/siswa?semester=$s", "/admin/siswa/$id?semester=$s", function () use ($req, $id, $s): string {
            $this->layanan($req)->simpan($id, $s, $this->isi($req));

            return 'Data siswa tersimpan.';
        });
    }

    public function hapus(Request $req): Response
    {
        $id = $req->id('id');

        return $this->proses($req, '/admin/siswa', "/admin/siswa/$id", function () use ($req, $id): string {
            $hasil = $this->layanan($req)->hapus($id);

            return "{$hasil['nama']} dihapus." . ($hasil['permanen'] ? '' : ' Data kehadiran semester lamanya tetap tersimpan di arsip.');
        });
    }

    public function pulihkan(Request $req): Response
    {
        return $this->proses(
            $req,
            '/admin/siswa',
            '/admin/siswa?status=dihapus',
            fn (): string => $this->layanan($req)->pulihkan($req->id('id')) . ' dipulihkan. Pilih kelasnya lewat tombol Ubah.',
        );
    }

    /**
     * @param array<string, mixed>|null $siswa
     * @param array<string, mixed> $awal
     */
    private function formulir(Request $req, ?array $siswa, array $awal): Response
    {
        $semester = $this->semester($req);

        return $this->app->tampilkan('admin/siswa/formulir', [
            'judul' => $siswa === null ? 'Tambah Siswa' : 'Ubah Siswa',
            'siswa' => $siswa,
            'semester' => $semester,
            'form' => Formulir::dari($this->app->sesi->ambilForm(), $awal),
            'kelas' => $semester === null ? [] : (new Kelas($this->app->db))->pilihan($semester['id']),
        ]);
    }

    /** @return array<string, mixed>|null semester tempat kelas siswa diatur */
    private function semester(Request $req): ?array
    {
        $terbuka = array_values(array_filter($this->app->semester->semua(), static fn (array $s): bool => $s['status'] !== 'arsip'));
        $id = $req->teks('semester');
        if ($id !== '' && $this->app->semester->status((int) $id) === 'arsip') {
            throw new HttpException(403, 'Data siswa di semester arsip tidak bisa diubah. Pilih semester aktif atau draft.');
        }

        return Semester::terpilih($terbuka, $id);
    }

    /** @return array{nama: string, jenis_kelamin: string, nis: string, nisn: string, status: string, kelas_id: int|null, tgl_masuk: string, tgl_keluar: string} */
    private function isi(Request $req): array
    {
        return [
            'nama' => $req->teks('nama'),
            'jenis_kelamin' => $req->teks('jenis_kelamin'),
            'nis' => $req->teks('nis'),
            'nisn' => $req->teks('nisn'),
            'status' => $req->teks('status'),
            'kelas_id' => $req->teks('kelas_id') === '' ? null : (int) $req->teks('kelas_id'),
            'tgl_masuk' => $req->teks('tgl_masuk'),
            'tgl_keluar' => $req->teks('tgl_keluar'),
        ];
    }

    private function layanan(Request $req): SiswaService
    {
        return new SiswaService($this->app->db, $this->app->audit($req));
    }
}

<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Formulir;
use App\Core\Request;
use App\Core\Response;
use App\Models\Guru;
use App\Models\Mapel;
use App\Services\GuruService;

final class GuruController extends Controller
{
    public function daftar(Request $req): Response
    {
        return $this->app->tampilkan('admin/guru/daftar', [
            'judul' => 'Guru',
            'req' => $req,
            'halaman' => (new Guru($this->app->db))->daftar($req->teks('cari'), $req->teks('status'), (int) $req->teks('hal')),
        ]);
    }

    public function formTambah(Request $req): Response
    {
        return $this->formulir(null, ['status' => 'aktif']);
    }

    public function formUbah(Request $req): Response
    {
        $guru = $this->layanan($req)->ambil($req->id('id'));

        return $this->formulir($guru, $guru + ['mapel_1' => $guru['mapel'][0] ?? '', 'mapel_2' => $guru['mapel'][1] ?? '']);
    }

    public function tambah(Request $req): Response
    {
        return $this->proses($req, '/admin/guru', '/admin/guru/tambah', function () use ($req): string {
            $hasil = $this->layanan($req)->simpan(null, $this->isi($req));

            return "Guru ditambahkan. Username: {$hasil['username']}, password awal: Password Default Guru.";
        });
    }

    public function ubah(Request $req): Response
    {
        $id = $req->id('id');

        return $this->proses($req, '/admin/guru', "/admin/guru/$id", function () use ($req, $id): string {
            $hasil = $this->layanan($req)->simpan($id, $this->isi($req));
            foreach ($hasil['peringatan'] as $p) {
                $this->app->sesi->flash('peringatan', $p);
            }

            return 'Data guru tersimpan.';
        });
    }

    public function hapus(Request $req): Response
    {
        $id = $req->id('id');

        return $this->proses($req, '/admin/guru', "/admin/guru/$id", fn (): string => 'Guru ' . $this->layanan($req)->hapus($id) . ' dihapus.');
    }

    /**
     * @param array<string, mixed>|null $guru
     * @param array<string, mixed> $awal
     */
    private function formulir(?array $guru, array $awal): Response
    {
        return $this->app->tampilkan('admin/guru/formulir', [
            'judul' => $guru === null ? 'Tambah Guru' : 'Ubah Guru',
            'guru' => $guru,
            'form' => Formulir::dari($this->app->sesi->ambilForm(), $awal),
            'mapel' => (new Mapel($this->app->db))->pilihan(),
            'sandiDefaultTerisi' => (string) $this->app->pengaturan->ambil('password_default_guru') !== '',
        ]);
    }

    /** @return array{nama: string, nip: string, email: string, username: string, status: string, mapel: list<int>} */
    private function isi(Request $req): array
    {
        return [
            'nama' => $req->teks('nama'),
            'nip' => $req->teks('nip'),
            'email' => $req->teks('email'),
            'username' => mb_strtolower($req->teks('username')),
            'status' => $req->teks('status'),
            'mapel' => array_values(array_filter([(int) $req->teks('mapel_1'), (int) $req->teks('mapel_2')])),
        ];
    }

    private function layanan(Request $req): GuruService
    {
        return new GuruService($this->app->db, $this->app->passwordService(), $this->app->audit($req));
    }
}

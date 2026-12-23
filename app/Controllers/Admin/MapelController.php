<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Formulir;
use App\Core\Request;
use App\Core\Response;
use App\Models\Mapel;
use App\Services\MapelService;

final class MapelController extends Controller
{
    public function daftar(Request $req): Response
    {
        return $this->app->tampilkan('admin/mapel/daftar', [
            'judul' => 'Mata Pelajaran',
            'req' => $req,
            'halaman' => (new Mapel($this->app->db))->daftar($req->teks('cari'), (int) $req->teks('hal')),
        ]);
    }

    public function formTambah(Request $req): Response
    {
        return $this->formulir(null);
    }

    public function formUbah(Request $req): Response
    {
        return $this->formulir($this->layanan($req)->ambil($req->id('id')));
    }

    public function tambah(Request $req): Response
    {
        return $this->proses($req, '/admin/mapel', '/admin/mapel/tambah', function () use ($req): string {
            $this->layanan($req)->simpan(null, ['kode' => $req->teks('kode'), 'nama' => $req->teks('nama')]);

            return 'Mata pelajaran ditambahkan.';
        });
    }

    public function ubah(Request $req): Response
    {
        $id = $req->id('id');

        return $this->proses($req, '/admin/mapel', "/admin/mapel/$id", function () use ($req, $id): string {
            $this->layanan($req)->simpan($id, ['kode' => $req->teks('kode'), 'nama' => $req->teks('nama')]);

            return 'Mata pelajaran tersimpan.';
        });
    }

    public function hapus(Request $req): Response
    {
        $id = $req->id('id');

        return $this->proses($req, '/admin/mapel', "/admin/mapel/$id", fn (): string => $this->layanan($req)->hapus($id) . ' dihapus.');
    }

    /** @param array{id: int, kode: string, nama: string}|null $mapel */
    private function formulir(?array $mapel): Response
    {
        return $this->app->tampilkan('admin/mapel/formulir', [
            'judul' => $mapel === null ? 'Tambah Mata Pelajaran' : 'Ubah Mata Pelajaran',
            'mapel' => $mapel,
            'form' => Formulir::dari($this->app->sesi->ambilForm(), $mapel ?? []),
        ]);
    }

    private function layanan(Request $req): MapelService
    {
        return new MapelService($this->app->db, $this->app->audit($req));
    }
}

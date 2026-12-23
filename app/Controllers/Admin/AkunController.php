<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\User;
use App\Services\AkunService;

final class AkunController extends Controller
{
    private const DASAR = '/admin/akun';

    public function daftar(Request $req): Response
    {
        return $this->app->tampilkan('admin/akun/daftar', [
            'judul' => 'Manajemen Akun',
            'req' => $req,
            'halaman' => (new User($this->app->db))->daftar($req->teks('cari'), $req->teks('tipe'), $req->teks('status'), (int) $req->teks('hal')),
        ]);
    }

    public function reset(Request $req): Response
    {
        return $this->aksi($req, fn (AkunService $a, int $id): string => 'Password ' . $a->reset($id)
            . ' dikembalikan ke password default. Pengguna wajib menggantinya saat masuk.');
    }

    public function aktifkan(Request $req): Response
    {
        return $this->aksi($req, fn (AkunService $a, int $id): string => 'Akun ' . $a->aturAktif($id, true, $this->pengguna()->id) . ' diaktifkan.');
    }

    public function nonaktifkan(Request $req): Response
    {
        return $this->aksi($req, fn (AkunService $a, int $id): string => 'Akun ' . $a->aturAktif($id, false, $this->pengguna()->id) . ' dinonaktifkan.');
    }

    /** @param callable(AkunService, int): string $kerja */
    private function aksi(Request $req, callable $kerja): Response
    {
        $kembali = $this->kembali($req, self::DASAR);
        $layanan = new AkunService($this->app->db, $this->app->passwordService(), $this->app->audit($req));

        return $this->proses($req, $kembali, $kembali, static fn (): string => $kerja($layanan, $req->id('id')));
    }
}

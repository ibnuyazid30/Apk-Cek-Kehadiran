<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Aplikasi;
use App\Core\HttpException;
use App\Core\Pengguna;
use App\Core\Request;
use App\Core\Response;
use App\Services\AturanException;
use App\Services\ValidasiException;
use PDOException;

abstract class Controller
{
    public function __construct(protected readonly Aplikasi $app)
    {
    }

    /** Pengguna yang sedang login. Route-nya harus memakai middleware auth. */
    protected function pengguna(): Pengguna
    {
        return $this->app->auth->pengguna() ?? throw new HttpException(403);
    }

    /**
     * Jalankan aksi yang mengubah data, lalu redirect. Kesalahan isian kembali ke
     * formulir bersama isian lamanya; penolakan aturan tampil sebagai pesan.
     *
     * @param callable(): string $kerja mengembalikan pesan sukses
     */
    protected function proses(Request $req, string $berhasil, string $gagal, callable $kerja): Response
    {
        $sesi = $this->app->sesi;
        try {
            $sesi->flash('sukses', $kerja());

            return Response::alihkan($berhasil);
        } catch (ValidasiException $e) {
            $sesi->titipForm($e->galat, $req->isian());
            $sesi->flash('galat', 'Belum tersimpan. Periksa kolom yang ditandai merah.');
        } catch (AturanException $e) {
            $sesi->titipForm([], $req->isian());
            $sesi->flash('galat', $e->getMessage());
        } catch (PDOException $e) {
            // 1062: dua orang menyimpan nilai unik yang sama; 1451: data baru saja dipakai di tempat lain.
            if (!in_array($e->errorInfo[1] ?? 0, [1062, 1451], true)) {
                throw $e;
            }
            $sesi->titipForm([], $req->isian());
            $sesi->flash('galat', 'Data ini baru saja diubah atau dipakai di tempat lain. Muat ulang halaman, periksa isiannya, lalu coba lagi.');
        }

        return Response::alihkan($gagal);
    }

    /** Alamat kembali dari formulir, hanya bila masih di bawah $dasar. */
    protected function kembali(Request $req, string $dasar): string
    {
        $tujuan = $req->teks('kembali');

        return $tujuan === $dasar || str_starts_with($tujuan, $dasar . '?') ? $tujuan : $dasar;
    }
}

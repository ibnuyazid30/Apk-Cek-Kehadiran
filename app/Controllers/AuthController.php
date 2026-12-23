<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;

final class AuthController extends Controller
{
    public function formLogin(Request $req): Response
    {
        return $this->app->tampilkan('auth/login', ['judul' => 'Masuk', 'form' => $this->app->sesi->ambilForm()]);
    }

    public function login(Request $req): Response
    {
        $username = $req->teks('username');
        $password = $req->mentah('password');

        $galat = [];
        if ($username === '') {
            $galat['username'] = 'Username wajib diisi.';
        }
        if ($password === '') {
            $galat['password'] = 'Password wajib diisi.';
        }
        if ($galat !== []) {
            return $this->ulangi($galat, $username);
        }

        $hasil = $this->app->authService()->masuk($username, $password, $req->ip());
        if ($hasil['user'] === null) {
            return $this->ulangi(['umum' => $hasil['pesan']], $username);
        }

        $this->app->auth->masuk($hasil['user']['id'], $hasil['user']['password_hash']);

        return Response::alihkan('/');
    }

    public function logout(Request $req): Response
    {
        $this->app->auth->keluar();
        $this->app->sesi->flash('sukses', 'Anda sudah keluar.');

        return Response::alihkan('/login');
    }

    public function formGantiPassword(Request $req): Response
    {
        return $this->app->tampilkan('auth/ganti-password', [
            'judul' => 'Ganti Password',
            'form' => $this->app->sesi->ambilForm(),
        ]);
    }

    public function gantiPassword(Request $req): Response
    {
        $hasil = $this->app->passwordService()->ganti(
            $this->pengguna(),
            $req->mentah('password_lama'),
            $req->mentah('password_baru'),
            $req->mentah('konfirmasi'),
            $this->app->audit($req),
        );
        if ($hasil['hash'] === null) {
            $this->app->sesi->titipForm($hasil['galat']);

            return Response::alihkan('/ganti-password');
        }

        // Masuk ulang dengan ID sesi baru; sesi di perangkat lain otomatis berakhir.
        $this->app->auth->masuk($this->pengguna()->id, $hasil['hash']);
        $this->app->sesi->flash('sukses', 'Password berhasil diganti.');

        return Response::alihkan('/');
    }

    /** @param array<string, string> $galat */
    private function ulangi(array $galat, string $username): Response
    {
        $this->app->sesi->titipForm($galat, ['username' => $username]);

        return Response::alihkan('/login');
    }
}

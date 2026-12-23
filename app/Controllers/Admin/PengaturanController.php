<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Formulir;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\PengaturanService;

final class PengaturanController extends Controller
{
    public function formulir(Request $req): Response
    {
        $layanan = $this->app->pengaturanService($req);

        return $this->app->tampilkan('admin/pengaturan/formulir', [
            'judul' => 'Pengaturan Sekolah',
            'form' => Formulir::dari($this->app->sesi->ambilForm(), $layanan->untukFormulir()),
            'logo' => array_map(static fn (string $k): bool => $layanan->logo($k) !== null, array_combine(array_keys(PengaturanService::LOGO), array_keys(PengaturanService::LOGO))),
            'sandiTerisi' => [
                'password_default_guru' => (string) $this->app->pengaturan->ambil('password_default_guru') !== '',
                'password_default_sekretaris' => (string) $this->app->pengaturan->ambil('password_default_sekretaris') !== '',
            ],
        ]);
    }

    public function simpan(Request $req): Response
    {
        return $this->proses($req, '/admin/pengaturan', '/admin/pengaturan', function () use ($req): string {
            $layanan = $this->app->pengaturanService($req);
            $isi = array_map($req->teks(...), array_combine(array_keys($layanan->untukFormulir()), array_keys($layanan->untukFormulir())));
            $layanan->simpan(
                $isi,
                [
                    'password_default_guru' => $req->mentah('password_default_guru'),
                    'password_default_sekretaris' => $req->mentah('password_default_sekretaris'),
                ],
                ['logo_sekolah' => $req->berkas('logo_sekolah'), 'logo_pemda' => $req->berkas('logo_pemda')],
                array_values(array_filter(array_keys(PengaturanService::LOGO), static fn (string $k): bool => $req->teks("hapus_$k") === '1')),
            );

            return 'Pengaturan tersimpan.';
        });
    }

    public function logo(Request $req): Response
    {
        $logo = $this->app->pengaturanService($req)->logo($req->param('jenis')) ?? throw new HttpException(404);

        return new Response((string) file_get_contents($logo['path']), 200, ['Content-Type' => $logo['mime']]);
    }
}

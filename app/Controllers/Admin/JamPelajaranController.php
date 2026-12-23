<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Semester;
use App\Services\JamPelajaranService;

final class JamPelajaranController extends Controller
{
    public function formulir(Request $req): Response
    {
        $semua = $this->app->semester->semua();
        $semester = Semester::terpilih($semua, $req->teks('semester'));
        $titipan = $this->app->sesi->ambilForm();
        $lama = $titipan['lama'];

        return $this->app->tampilkan('admin/jam-pelajaran/formulir', [
            'judul' => 'Jam Pelajaran',
            'pilihanSemester' => Semester::pilihan($semua),
            'semester' => $semester,
            'hariSekolah' => (int) ($lama['hari_sekolah'] ?? $semester['hari_sekolah'] ?? 5),
            'jam' => match (true) {
                $semester === null => [],
                $lama !== [] => self::rapikan($lama['jam'] ?? []),
                default => $this->layanan($req)->ambil($semester['id']),
            },
            'galat' => $titipan['galat'],
        ]);
    }

    public function simpan(Request $req): Response
    {
        $id = $req->id('semester');
        $tujuan = "/admin/jam-pelajaran?semester=$id";

        return $this->proses($req, $tujuan, $tujuan, function () use ($req, $id): string {
            $this->layanan($req)->simpan($id, (int) $req->teks('hari_sekolah'), self::rapikan($req->larik('jam')));

            return 'Jam pelajaran tersimpan.';
        });
    }

    /** @return array<int, list<array{mulai: string, selesai: string}>> */
    private static function rapikan(mixed $isian): array
    {
        $hasil = array_fill(1, 6, []);
        foreach (is_array($isian) ? $isian : [] as $hari => $baris) {
            if (!isset($hasil[$hari]) || !is_array($baris)) {
                continue;
            }
            ksort($baris);
            // Satu baris lebih dari batas sudah cukup untuk memunculkan pesan kesalahannya.
            foreach (array_slice($baris, 0, JamPelajaranService::MAKS_JAM + 1) as $b) {
                $teks = static fn (string $k): string => is_array($b) && is_string($b[$k] ?? null) ? mb_substr(trim($b[$k]), 0, 5) : '';
                $hasil[$hari][] = ['mulai' => $teks('mulai'), 'selesai' => $teks('selesai')];
            }
        }

        return $hasil;
    }

    private function layanan(Request $req): JamPelajaranService
    {
        return new JamPelajaranService($this->app->db, $this->app->audit($req));
    }
}

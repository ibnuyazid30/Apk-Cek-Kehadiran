<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Waktu;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Semester;
use App\Services\JadwalService;
use App\Services\JamPelajaranService;

final class JadwalController extends Controller
{
    public function lihat(Request $req): Response
    {
        $peran = $this->pengguna()->peran;
        $semua = $this->semesterTerlihat();
        $semester = Semester::terpilih($semua, $req->teks('semester'));
        $pilihanKelas = match (true) {
            $semester === null => [],
            $peran->kelasSekretaris !== null => [$peran->kelasSekretaris['id'] => $peran->kelasSekretaris['nama']],
            default => (new Kelas($this->app->db))->pilihan($semester['id']),
        };
        $kelasId = (int) $req->teks('kelas');
        if (!isset($pilihanKelas[$kelasId])) {
            $kelasId = isset($pilihanKelas[$peran->kelasWali['id'] ?? 0]) ? $peran->kelasWali['id'] : (array_key_first($pilihanKelas) ?? 0);
        }

        return $this->app->tampilkan('jadwal/lihat', [
            'judul' => 'Jadwal Pelajaran',
            'pilihanSemester' => Semester::pilihan($semua),
            'semester' => $semester,
            'pilihanKelas' => $pilihanKelas,
            'kelasId' => $kelasId,
        ] + ($kelasId === 0 ? [] : $this->grid($req, $semester, $kelasId)));
    }

    public function simpan(Request $req): Response
    {
        $id = $req->id('kelas');
        $kelas = $this->app->db->satu('SELECT k.id, k.semester_id, s.status FROM kelas k JOIN semester s ON s.id = k.semester_id WHERE k.id = ?', [$id]);
        \assert($kelas !== null); // Sudah diperiksa middleware bukan_arsip.
        $hak = JadwalService::hak($this->pengguna(), $kelas)
            ?? throw new HttpException(403, 'Anda tidak bisa mengubah jadwal kelas ini.');
        $tujuan = "/jadwal-pelajaran?semester={$kelas['semester_id']}&kelas=$id";

        return $this->proses($req, $tujuan, $tujuan, function () use ($req, $id, $hak): string {
            $isian = array_filter(
                $req->larik('slot'),
                static fn (mixed $v, int|string $k): bool => is_string($v) && preg_match('/^[1-6]-([1-9]|10)$/D', (string) $k) === 1,
                ARRAY_FILTER_USE_BOTH,
            );
            $h = (new JadwalService($this->app->db, $this->app->audit($req)))
                ->simpan($id, (int) $req->teks('versi'), $isian, $hak === JadwalService::HAK_SENDIRI ? $this->pengguna()->guruId : null);

            return match (true) {
                $h['langsung'] + $h['nanti'] === 0 => 'Tidak ada yang berubah.',
                $h['nanti'] === 0 => 'Jadwal tersimpan dan langsung berlaku.',
                default => "Jadwal tersimpan. {$h['nanti']} perubahan berlaku mulai " . Waktu::hariTanggal((string) $h['mulai'])
                    . ($h['langsung'] > 0 ? ", {$h['langsung']} perubahan langsung berlaku." : '.'),
            };
        });
    }

    /** @return list<array<string, mixed>> */
    private function semesterTerlihat(): array
    {
        $peran = $this->pengguna()->peran;
        $status = match (true) {
            $peran->admin => ['draft', 'aktif', 'arsip'],
            $peran->guru => ['aktif', 'arsip'],
            default => ['aktif'],
        };

        return array_values(array_filter($this->app->semester->semua(), static fn (array $s): bool => in_array($s['status'], $status, true)));
    }

    /**
     * @param array<string, mixed> $semester
     * @return array<string, mixed>
     */
    private function grid(Request $req, array $semester, int $kelasId): array
    {
        $db = $this->app->db;
        $jadwal = new Jadwal($db);
        $versi = (int) $db->nilai('SELECT jadwal_versi FROM kelas WHERE id = ?', [$kelasId]);
        $hak = JadwalService::hak($this->pengguna(), ['id' => $kelasId, 'semester_id' => $semester['id'], 'status' => $semester['status']]);
        $tertutup = $semester['status'] !== 'arsip' && JadwalService::sudahTertutup($semester);
        $mulai = $semester['status'] === 'arsip' || $tertutup ? null : JadwalService::mulaiBerlaku($semester);

        // Hari ini, tetapi tidak keluar dari rentang semesternya.
        $hariIni = min(max(Waktu::sekarang()->format('Y-m-d'), $semester['tgl_mulai']), $semester['tgl_selesai']);
        $kini = $jadwal->berlaku($kelasId, $hariIni);

        // Isian lama hanya dipulihkan bila jadwalnya belum diubah orang lain sejak halaman dibuka.
        $titipan = $this->app->sesi->ambilForm();
        $cocok = ($titipan['lama']['versi'] ?? null) === (string) $versi && is_array($titipan['lama']['slot'] ?? null);

        return [
            'versi' => $versi,
            'hak' => $tertutup ? null : $hak,
            'alasanBaca' => match (true) {
                $semester['status'] === 'arsip' => 'semester ini sudah menjadi arsip.',
                $tertutup && $hak !== null => 'perubahan baru berlaku Senin depan, sedangkan semester ini sudah berakhir pada saat itu.',
                $hak === null && $this->pengguna()->peran->guru => 'hanya Admin, Wali Kelas, sekretaris kelas ini, dan guru yang sudah punya jadwal mengajar yang bisa mengubahnya.',
                default => '',
            },
            'mulai' => $mulai,
            'jam' => (new JamPelajaranService($db, $this->app->audit($req)))->ambil($semester['id']),
            'kini' => $kini,
            'target' => $mulai === null ? $kini : $jadwal->berlaku($kelasId, $mulai),
            'pasangan' => match ($tertutup ? null : $hak) {
                JadwalService::HAK_SEMUA => $jadwal->pasangan(),
                JadwalService::HAK_SENDIRI => $jadwal->pasangan((int) $this->pengguna()->guruId),
                default => [],
            },
            'guruId' => $this->pengguna()->guruId,
            'lama' => $cocok ? $titipan['lama']['slot'] : [],
            'galat' => $cocok ? $titipan['galat'] : [],
        ];
    }
}

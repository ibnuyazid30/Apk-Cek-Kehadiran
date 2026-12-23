<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Core\Database;
use Tests\DatabaseTestCase;
use Tests\Pabrik;

/** Dua orang menyimpan pada saat yang sama, memakai proses dan koneksi yang benar-benar terpisah. */
final class SimpanBersamaanTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        $this->db = self::sambungan();
        $this->buat = new Pabrik($this->db);
        self::pasangUlangSkema($this->db);
    }

    protected function tearDown(): void
    {
        self::pasangUlangSkema($this->db);
    }

    public function testGuruTidakBisaDipakaiDuaKelasSekaligus(): void
    {
        $semester = $this->buat->semester('draft', ['tgl_mulai' => '2098-01-06', 'tgl_selesai' => '2098-06-20']);
        $guru = $this->buat->guru('Budi');
        $mapel = $this->buat->mapel('MTK');
        $this->db->sisipkan('guru_mapel', ['guru_id' => $guru, 'mapel_id' => $mapel]);
        $a = $this->buat->kelas($semester, 'X-A');
        $b = $this->buat->kelas($semester, 'X-B');
        $this->db->sisipkan('jam_pelajaran', ['semester_id' => $semester, 'hari' => 1, 'jam_ke' => 1, 'jam_mulai' => '07:00', 'jam_selesai' => '07:45']);

        $kode = <<<'PHP'
            require 'vendor/autoload.php';
            $db = App\Core\Database::sambung(json_decode($argv[1], true));
            try {
                (new App\Services\JadwalService($db, new App\Services\AuditService($db)))->simpan((int) $argv[2], 1, ['1-1' => $argv[3]]);
                echo 'tersimpan';
            } catch (App\Services\ValidasiException $e) {
                echo $e->getMessage();
            }
            PHP;

        // Orang pertama sedang menyimpan kelas X-A; orang kedua menunggu gilirannya untuk X-B.
        $this->db->mulai();
        $this->db->nilai('SELECT id FROM semester WHERE id = ? FOR UPDATE', [$semester]);
        $proses = proc_open([PHP_BINARY, '-r', $kode, '--', (string) json_encode(self::konfigurasi()->ambil('db')), (string) $b, "$mapel-$guru"], [1 => ['pipe', 'w']], $pipa, self::AKAR);
        self::assertIsResource($proses);
        $this->tungguAntrean();
        $this->db->sisipkan('jadwal', ['semester_id' => $semester, 'kelas_id' => $a, 'hari' => 1, 'jam_ke' => 1, 'mapel_id' => $mapel, 'guru_id' => $guru]);
        $this->db->tetapkan();

        $keluaran = stream_get_contents($pipa[1]);
        proc_close($proses);
        self::assertStringContainsString('Budi sudah mengajar', (string) $keluaran);
        self::assertSame(1, $this->db->nilai('SELECT COUNT(*) FROM jadwal'));
    }

    private function tungguAntrean(): void
    {
        $pengamat = Database::sambung(self::konfigurasi()->ambil('db'));
        for ($i = 0; $i < 200; $i++) {
            if ($pengamat->nilai("SELECT COUNT(*) FROM information_schema.processlist WHERE info LIKE '%FROM semester%FOR UPDATE%' AND id <> CONNECTION_ID()") > 0) {
                usleep(50_000);

                return;
            }
            usleep(20_000);
        }
        self::fail('Proses kedua tidak pernah sampai menunggu kunci.');
    }
}

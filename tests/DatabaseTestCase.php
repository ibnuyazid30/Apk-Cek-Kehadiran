<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Config;
use App\Core\Database;
use App\Core\SkemaDatabase;
use App\Core\Waktu;
use PHPUnit\Framework\TestCase;

/**
 * Setiap tes berjalan di dalam transaksi yang dibatalkan setelahnya.
 * Skema dipasang ulang sekali per proses.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected const AKAR = __DIR__ . '/..';

    /** Rabu */
    protected const SEKARANG = '2026-09-16 08:00:00';

    private static ?Database $sambungan = null;

    private static ?Config $konfigurasi = null;

    protected Database $db;

    protected Pabrik $buat;

    protected function setUp(): void
    {
        Waktu::bekukan(self::SEKARANG);
        $this->db = self::sambungan();
        $this->db->mulai();
        $this->buat = new Pabrik($this->db);
    }

    protected function tearDown(): void
    {
        $this->db->batalkan();
        Waktu::bekukan(null);
    }

    protected static function konfigurasi(): Config
    {
        if (self::$konfigurasi === null) {
            $config = Config::muat(self::AKAR);
            $nama = $config->ambil('db')['nama'];
            if (!str_ends_with($nama, '_test')) {
                throw new \RuntimeException("Tes menghapus isi database, jadi namanya harus berakhiran _test. DB_NAME saat ini: '$nama'.");
            }
            self::$konfigurasi = $config;
        }

        return self::$konfigurasi;
    }

    protected static function sambungan(): Database
    {
        if (self::$sambungan === null) {
            self::$sambungan = Database::sambung(self::konfigurasi()->ambil('db'));
            self::pasangUlangSkema(self::$sambungan);
        }

        return self::$sambungan;
    }

    protected static function pasangUlangSkema(Database $db): void
    {
        $db->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($db->semua('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE()') as $b) {
            $db->pdo->exec("DROP TABLE `{$b['t']}`");
        }
        $db->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        (new SkemaDatabase($db, self::AKAR . '/database'))->pasang();
    }
}

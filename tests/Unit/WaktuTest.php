<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Waktu;
use PHPUnit\Framework\TestCase;

final class WaktuTest extends TestCase
{
    public function testFormatTanggalIndonesia(): void
    {
        self::assertSame('Rabu, 23 Desember 2026', Waktu::hariTanggal('2026-12-23'));
        self::assertSame('Minggu, 1 Agustus 2027', Waktu::hariTanggal('2027-08-01'));
        self::assertSame('5 Januari 2026', Waktu::tanggal('2026-01-05'));
    }
}

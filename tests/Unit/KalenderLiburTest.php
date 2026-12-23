<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AturanException;
use App\Services\KalenderLibur;
use PHPUnit\Framework\TestCase;

final class KalenderLiburTest extends TestCase
{
    /** Bentuk acara mengikuti kalender Google yang asli. */
    private static function acara(string $mulai, string $selesai, string $nama, string $keterangan): string
    {
        return "BEGIN:VEVENT\r\nDTSTART;VALUE=DATE:$mulai\r\nDTEND;VALUE=DATE:$selesai\r\nDTSTAMP:20261223T075602Z\r\nDESCRIPTION:$keterangan\r\nSTATUS:CONFIRMED\r\nSUMMARY:$nama\r\nEND:VEVENT\r\n";
    }

    public function testMembacaAcaraGoogle(): void
    {
        $perayaan = "Perayaan\\nUntuk menyembunyikan kalender perayaan\\, buka Setelan\r\n  Google Kalender > Hari libur di Indonesia";
        $ics = "BEGIN:VCALENDAR\r\nSUMMARY:abaikan\r\n"
            . self::acara('20261225', '20261226', 'Hari Raya Natal', 'Hari libur nasional')
            . self::acara('20260101', '20260102', 'Tahun Baru', 'Hari libur nasional')
            . self::acara('20261224', '20261225', 'Malam Natal\\, sore', $perayaan)
            . self::acara('20270310', '20270312', 'Hari Idul Fitri (belum pasti)', "Hari libur nasional\\nTanggal bersifat tentatif dan dapat beruba\r\n h.")
            . self::acara('20270310', '20270311', 'Perayaan Lain', $perayaan)
            . 'END:VCALENDAR';

        self::assertSame([
            ['keterangan' => 'Malam Natal, sore', 'tanggal' => '2026-12-24', 'nasional' => false, 'belum_pasti' => false],
            ['keterangan' => 'Hari Raya Natal', 'tanggal' => '2026-12-25', 'nasional' => true, 'belum_pasti' => false],
            ['keterangan' => 'Hari Idul Fitri (belum pasti) / Perayaan Lain', 'tanggal' => '2027-03-10', 'nasional' => true, 'belum_pasti' => true],
            ['keterangan' => 'Hari Idul Fitri (belum pasti)', 'tanggal' => '2027-03-11', 'nasional' => true, 'belum_pasti' => true],
        ], KalenderLibur::urai($ics, '2026-07-13'));
    }

    public function testGagalMengunduhMemberiPesanYangBisaDitindaklanjuti(): void
    {
        $this->expectException(AturanException::class);
        $this->expectExceptionMessage('import CSV');
        KalenderLibur::unduh('http://127.0.0.1:9/');
    }

    public function testHanyaMembukaAlamatWeb(): void
    {
        $this->expectException(AturanException::class);
        KalenderLibur::unduh('file:///etc/hostname');
    }
}

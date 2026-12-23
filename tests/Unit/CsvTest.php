<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Berkas;
use App\Services\AturanException;
use App\Services\Csv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CsvTest extends TestCase
{
    public function testPemisahBomBarisKosongDanNomorBaris(): void
    {
        $harap = [
            ['no' => 2, 'data' => ['kode' => 'MTK', 'nama' => 'Matematika']],
            ['no' => 4, 'data' => ['kode' => 'B', 'nama' => "Dua\nbaris"]],
            ['no' => 6, 'data' => ['kode' => 'C', 'nama' => '']],
        ];
        foreach ([';', ','] as $p) {
            $isi = "\xEF\xBB\xBFNama{$p}KODE{$p}lain\r\nMatematika{$p} MTK {$p}x\r\n{$p}{$p}\r\n\"Dua\r\nbaris\"{$p}B\r\n{$p}C{$p}\r\n";
            self::assertSame($harap, Csv::baca($isi, ['kode', 'nama']), "Pemisah $p");
        }
    }

    #[DataProvider('berkasSalah')]
    public function testMenolakBerkasSalah(string $isi, string $pesan): void
    {
        $this->expectException(AturanException::class);
        $this->expectExceptionMessage($pesan);
        Csv::baca($isi, ['kode', 'nama']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function berkasSalah(): iterable
    {
        yield 'kolom kurang' => ["kode;x\nA;B", 'Kolom yang belum ada: nama'];
        yield 'bukan utf-8' => ["kode;nama\nA;Caf\xE9", 'bukan CSV UTF-8'];
        yield 'hanya judul' => ["kode;nama\n\n", 'hanya berisi baris judul'];
        yield 'kosong' => ['', 'Berkas kosong'];
        yield 'terlalu banyak' => ["kode;nama\n" . str_repeat("A;B\n", 2001), 'lebih dari 2.000 baris'];
    }

    public function testDuaRibuBarisMasihDiterima(): void
    {
        self::assertCount(2000, Csv::baca("kode;nama\n" . str_repeat("A;B\n", 2000), ['kode', 'nama']));
    }

    public function testPemeriksaanBerkas(): void
    {
        self::assertNull(Csv::periksaBerkas(new Berkas('/x', 'Data.CSV', 10)));
        self::assertNotNull(Csv::periksaBerkas(null));
        self::assertStringContainsString('.csv', (string) Csv::periksaBerkas(new Berkas('/x', 'data.xlsx', 10)));
        self::assertStringContainsString('2 MB', (string) Csv::periksaBerkas(new Berkas('/x', 'data.csv', 2 * 1024 * 1024 + 1)));
    }

    public function testUnduhanDinetralkanDariRumusDanBisaDiunggahLagi(): void
    {
        $jahat = ['=1+1', '+62812', '-5', '@SUM(A1)', ' =1', "\t=1", '＝1'];
        $csv = Csv::tulis(['kode', 'nama'], array_map(static fn (string $j): array => ['A', $j], $jahat));
        self::assertStringStartsWith("\xEF\xBB\xBFkode;nama\n", $csv);
        foreach (array_slice(explode("\n", trim($csv)), 1) as $baris) {
            self::assertMatchesRegularExpression('/^A;"?\'/', $baris);
        }
        self::assertSame(['=1+1', '+62812', '-5', '@SUM(A1)'], array_slice(array_column(array_column(Csv::baca($csv, ['kode', 'nama']), 'data'), 'nama'), 0, 4));
        self::assertStringContainsString("\n-5;aman;O'Neil\n", Csv::tulis(['a', 'b', 'c'], [[-5, 'aman', "O'Neil"]]));
    }
}

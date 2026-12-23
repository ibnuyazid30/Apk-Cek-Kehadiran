<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Formulir;
use App\Core\Halaman;
use PHPUnit\Framework\TestCase;

final class FormulirTest extends TestCase
{
    public function testIsianLamaMenangDanSemuaKeluaranDiEscape(): void
    {
        $f = Formulir::dari(['galat' => ['nama' => '<b>salah</b>'], 'lama' => ['nama' => '"><script>']], ['nama' => 'Awal', 'nip' => '1']);
        $html = $f->teks('nama', '<i>Nama</i>', 'a & b');

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<b>', $html);
        self::assertStringNotContainsString('<i>', $html);
        self::assertStringContainsString('is-invalid', $html);
        self::assertStringContainsString('aria-describedby="nama-galat nama-bantuan"', $html);
        self::assertSame('1', $f->nilai('nip'));
    }

    public function testPasswordTidakPernahDiisiKembali(): void
    {
        $f = Formulir::dari(['galat' => [], 'lama' => ['sandi' => 'rahasia']]);
        self::assertStringNotContainsString('rahasia', $f->teks('sandi', 'Sandi', '', ['type' => 'password']));
    }

    public function testPilihanTerpilihDanIsianBerupaArrayDiabaikan(): void
    {
        $f = Formulir::dari(['galat' => [], 'lama' => ['a' => '2', 'b' => ['x']]]);
        self::assertStringContainsString('<option value="2" selected>', $f->pilih('a', 'A', [1 => 'satu', 2 => 'dua']));
        self::assertSame('', $f->nilai('b'));
    }

    public function testKarakterKhususLikeDinetralkan(): void
    {
        self::assertSame('%50\\%\\_a%', Halaman::mengandung('50%_a'));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\PasswordService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PasswordMudahDitebakTest extends TestCase
{
    #[DataProvider('daftar')]
    public function testMenilaiPassword(string $password, bool $mudah): void
    {
        self::assertSame($mudah, PasswordService::mudahDitebak($password, 'operator.smk'));
    }

    /** @return iterable<array{string, bool}> */
    public static function daftar(): iterable
    {
        foreach (['12345678', '87654321', 'aaaaaaaa', '12121212', 'password', 'Admin123!', 'qwertyui', 'Sekolah2026', 'operator.smk', 'operator.smk1'] as $p) {
            yield $p => [$p, true];
        }
        foreach (['kopi-hangat-7', 'Tr4ktorBiru', '20391847', 'administrasi rapi'] as $p) {
            yield $p => [$p, false];
        }
    }
}

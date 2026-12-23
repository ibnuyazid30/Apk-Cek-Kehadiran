<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\SkemaDatabase;
use PHPUnit\Framework\TestCase;

final class SkemaDatabaseTest extends TestCase
{
    public function testMemisahkanPernyataanDanBlokTrigger(): void
    {
        $sql = <<<'SQL'
            -- komentar; diabaikan
            CREATE TABLE a (
                id INT
            );

            DELIMITER $$
            CREATE TRIGGER t BEFORE INSERT ON a FOR EACH ROW
            BEGIN
                SET @x = 1;
            END$$
            DELIMITER ;
            INSERT INTO a VALUES (1);
            SQL;

        $hasil = SkemaDatabase::pisahkan($sql);

        self::assertCount(3, $hasil);
        self::assertStringStartsWith('CREATE TABLE a', $hasil[0]);
        self::assertStringEndsWith('END', $hasil[1]);
        self::assertStringContainsString('SET @x = 1;', $hasil[1]);
        self::assertSame('INSERT INTO a VALUES (1)', $hasil[2]);
    }

    public function testMenolakBerkasYangTerpotong(): void
    {
        $this->expectException(\RuntimeException::class);
        SkemaDatabase::pisahkan("CREATE TABLE a (\n id INT");
    }
}

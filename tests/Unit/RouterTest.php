<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\HttpException;
use App\Core\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    private Router $router;

    protected function setUp(): void
    {
        $this->router = new Router();
        $this->router->get('/kelas/{kelas}/siswa', [self::class, 'a']);
        $this->router->post('/kelas/{kelas}/siswa', [self::class, 'b']);
    }

    public function testMengambilParameterDanMembedakanMetode(): void
    {
        $get = $this->router->cocokkan('GET', '/kelas/12/siswa');
        self::assertSame(['kelas' => '12'], $get['param']);
        self::assertSame('a', $get['route']['handler'][1]);
        self::assertSame('b', $this->router->cocokkan('POST', '/kelas/12/siswa')['route']['handler'][1]);
    }

    #[DataProvider('yangDitolak')]
    public function testMenolakAlamatDanMetodeTakDikenal(string $metode, string $path, int $status): void
    {
        try {
            $this->router->cocokkan($metode, $path);
            self::fail('Seharusnya ditolak.');
        } catch (HttpException $e) {
            self::assertSame($status, $e->status);
        }
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function yangDitolak(): iterable
    {
        yield 'tidak ada' => ['GET', '/tidak-ada', 404];
        yield 'parameter memuat garis miring' => ['GET', '/kelas/1/2/siswa', 404];
        yield 'baris baru di akhir' => ['GET', "/kelas/1/siswa\n", 404];
        yield 'metode salah' => ['DELETE', '/kelas/1/siswa', 405];
    }
}

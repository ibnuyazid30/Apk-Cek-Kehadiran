<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;

final class Database
{
    private int $tingkat = 0;

    public function __construct(public readonly PDO $pdo)
    {
    }

    /** @param array{host: string, port: int, nama: string, user: string, password: string} $k */
    public static function sambung(array $k): self
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $k['host'], $k['port'], $k['nama']);
        $pdo = new PDO($dsn, $k['user'], $k['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        // Mode ketat: nilai yang tidak sah ditolak, bukan dipotong diam-diam.
        $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,ONLY_FULL_GROUP_BY'");
        // Setelah menunggu kunci, pemeriksaan harus melihat data yang baru saja disimpan orang lain.
        // Bawaan MySQL (REPEATABLE READ) tetap menunjukkan data dari awal transaksi.
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');

        return new self($pdo);
    }

    /** Samakan jam database dengan zona waktu aplikasi. */
    public function pakaiZonaWaktu(): void
    {
        $this->jalankan('SET time_zone = ?', [(new \DateTimeImmutable())->format('P')]);
    }

    /** @param array<int|string, mixed> $param */
    public function jalankan(string $sql, array $param = []): PDOStatement
    {
        $st = $this->pdo->prepare($sql);
        foreach ($param as $kunci => $nilai) {
            $tipe = match (true) {
                is_int($nilai), is_bool($nilai) => PDO::PARAM_INT,
                $nilai === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };
            $st->bindValue(is_int($kunci) ? $kunci + 1 : $kunci, is_bool($nilai) ? (int) $nilai : $nilai, $tipe);
        }
        $st->execute();

        return $st;
    }

    /**
     * @param array<int|string, mixed> $param
     * @return list<array<string, mixed>>
     */
    public function semua(string $sql, array $param = []): array
    {
        return $this->jalankan($sql, $param)->fetchAll();
    }

    /**
     * @param array<int|string, mixed> $param
     * @return array<string, mixed>|null
     */
    public function satu(string $sql, array $param = []): ?array
    {
        return $this->jalankan($sql, $param)->fetch() ?: null;
    }

    /** @param array<int|string, mixed> $param */
    public function nilai(string $sql, array $param = []): mixed
    {
        $hasil = $this->jalankan($sql, $param)->fetchColumn();

        return $hasil === false ? null : $hasil;
    }

    /**
     * Nama tabel dan kolom harus berasal dari kode, tidak pernah dari input pengguna.
     *
     * @param array<string, mixed> $data
     */
    public function sisipkan(string $tabel, array $data): int
    {
        $kolom = implode(', ', array_map(static fn (string $k): string => "`$k`", array_keys($data)));
        $tanda = implode(', ', array_fill(0, count($data), '?'));
        $this->jalankan("INSERT INTO `$tabel` ($kolom) VALUES ($tanda)", array_values($data));

        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function perbarui(string $tabel, int $id, array $data): void
    {
        $set = implode(', ', array_map(static fn (string $k): string => "`$k` = ?", array_keys($data)));
        $this->jalankan("UPDATE `$tabel` SET $set WHERE id = ?", [...array_values($data), $id]);
    }

    /**
     * Transaksi yang boleh bersarang (memakai savepoint).
     *
     * @template T
     * @param callable(): T $kerja
     * @return T
     */
    public function transaksi(callable $kerja): mixed
    {
        $this->mulai();
        try {
            $hasil = $kerja();
        } catch (\Throwable $e) {
            $this->batalkan();
            throw $e;
        }
        $this->tetapkan();

        return $hasil;
    }

    public function mulai(): void
    {
        $this->tingkat === 0 ? $this->pdo->beginTransaction() : $this->pdo->exec("SAVEPOINT sp{$this->tingkat}");
        $this->tingkat++;
    }

    public function tetapkan(): void
    {
        $this->tingkat--;
        $this->tingkat === 0 ? $this->pdo->commit() : $this->pdo->exec("RELEASE SAVEPOINT sp{$this->tingkat}");
    }

    public function batalkan(): void
    {
        $this->tingkat--;
        if ($this->tingkat > 0) {
            $this->pdo->exec("ROLLBACK TO SAVEPOINT sp{$this->tingkat}");
        } elseif ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}

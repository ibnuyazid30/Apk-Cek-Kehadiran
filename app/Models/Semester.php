<?php

declare(strict_types=1);

namespace App\Models;

final class Semester extends Model
{
    /** @return array<string, mixed>|null */
    public function aktif(): ?array
    {
        return $this->db->satu("SELECT * FROM semester WHERE status = 'aktif'");
    }

    public function status(int $id): ?string
    {
        return $this->db->nilai('SELECT status FROM semester WHERE id = ?', [$id]);
    }

    public function statusKelas(int $kelasId): ?string
    {
        return $this->db->nilai(
            'SELECT s.status FROM kelas k JOIN semester s ON s.id = k.semester_id WHERE k.id = ?',
            [$kelasId],
        );
    }

    /** @param array<string, mixed> $semester */
    public static function label(array $semester): string
    {
        return ucfirst($semester['semester']) . ' ' . $semester['tahun_ajaran'];
    }

    /** @return list<array<string, mixed>> terbaru lebih dulu */
    public function semua(): array
    {
        return $this->db->semua(
            'SELECT s.*, (SELECT COUNT(*) FROM kelas k WHERE k.semester_id = s.id) AS jumlah_kelas FROM semester s ORDER BY s.tgl_mulai DESC',
        );
    }

    /**
     * Semester yang sedang dilihat: sesuai pilihan, atau semester aktif, atau yang terbaru.
     *
     * @param list<array<string, mixed>> $semua
     * @return array<string, mixed>|null
     */
    public static function terpilih(array $semua, string $id): ?array
    {
        foreach ($semua as $s) {
            if ((string) $s['id'] === $id) {
                return $s;
            }
        }
        foreach ($semua as $s) {
            if ($s['status'] === 'aktif') {
                return $s;
            }
        }

        return $semua[0] ?? null;
    }

    /**
     * @param list<array<string, mixed>> $semua
     * @return array<int, string>
     */
    public static function pilihan(array $semua): array
    {
        $hasil = [];
        foreach ($semua as $s) {
            $hasil[$s['id']] = self::label($s) . ' (' . ucfirst($s['status']) . ')';
        }

        return $hasil;
    }
}

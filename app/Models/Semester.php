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
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Waktu;

final class AuditService
{
    public function __construct(
        private readonly Database $db,
        private readonly ?int $userId = null,
        private readonly ?string $ip = null,
        private readonly ?string $userAgent = null,
    ) {
    }

    /**
     * Password dan hash-nya tidak boleh dikirim ke sini.
     *
     * @param array<mixed>|null $lama
     * @param array<mixed>|null $baru
     */
    public function catat(string $aksi, string $tabel, ?int $recordId, ?array $lama = null, ?array $baru = null): void
    {
        $json = static fn (?array $d): ?string => $d === null
            ? null
            : json_encode($d, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $this->db->sisipkan('audit_log', [
            'user_id' => $this->userId,
            'aksi' => $aksi,
            'tabel' => $tabel,
            'record_id' => $recordId,
            'data_lama' => $json($lama),
            'data_baru' => $json($baru),
            'ip' => $this->ip,
            'user_agent' => $this->userAgent,
            'created_at' => Waktu::db(),
        ]);
    }
}

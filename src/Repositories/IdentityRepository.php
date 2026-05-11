<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Tenancy\TenantScopedRepository;
use PDO;

final class IdentityRepository extends TenantScopedRepository
{
    /**
     * @return array<string, mixed>|null
     */
    public function findByEmployeeIdHash(string $employeeIdHash): ?array
    {
        $stmt = $this->scopedQuery(
            'SELECT id, employee_id, employee_id_hash, email_canonical, email_hash, '
            . 'display_name, dob, status, created_at, updated_at '
            . 'FROM identities WHERE tenant_id = :tenant_id AND employee_id_hash = :h LIMIT 1',
            ['h' => $employeeIdHash],
        );

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByEmailHash(string $emailHash): ?array
    {
        $stmt = $this->scopedQuery(
            'SELECT id, employee_id, employee_id_hash, email_canonical, email_hash, '
            . 'display_name, dob, status, created_at, updated_at '
            . 'FROM identities WHERE tenant_id = :tenant_id AND email_hash = :h LIMIT 1',
            ['h' => $emailHash],
        );

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /**
     * Trigram-style fuzzy match on display_name combined with exact dob match.
     * Threshold is the minimum similarity score [0..1] returned by pg_trgm.
     *
     * @return array<string, mixed>|null
     */
    public function fuzzyMatch(string $displayName, string $dobIso, float $threshold): ?array
    {
        $stmt = $this->scopedQuery(
            'SELECT id, employee_id, email_canonical, display_name, dob, status, '
            . 'similarity(display_name, :name) AS score '
            . 'FROM identities '
            . 'WHERE tenant_id = :tenant_id '
            . '  AND dob = :dob '
            . '  AND similarity(display_name, :name) >= :threshold '
            . 'ORDER BY score DESC LIMIT 1',
            ['name' => $displayName, 'dob' => $dobIso, 'threshold' => $threshold],
        );

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): string
    {
        $allowed = [
            'id', 'employee_id', 'employee_id_hash', 'email_canonical',
            'email_hash', 'display_name', 'dob', 'status',
        ];

        $payload = array_intersect_key($data, array_flip($allowed));

        if (!isset($payload['id'])) {
            $payload['id'] = $this->newUuid();
        }

        $this->scopedInsert('identities', $payload);

        return (string) $payload['id'];
    }

    public function updateLastSeen(string $identityId): void
    {
        $this->assertOwned('identities', $identityId);

        $this->scopedQuery(
            'UPDATE identities SET updated_at = now() '
            . 'WHERE tenant_id = :tenant_id AND id = :id',
            ['id' => $identityId],
        );
    }

    private function newUuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $h = bin2hex($b);
        return sprintf('%s-%s-%s-%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4), substr($h, 16, 4), substr($h, 20, 12));
    }
}

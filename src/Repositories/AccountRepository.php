<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Tenancy\TenantScopedRepository;
use PDO;

final class AccountRepository extends TenantScopedRepository
{
    /**
     * @return array<string, mixed>|null
     */
    public function findBySourceAndExternalId(string $sourceId, string $externalId): ?array
    {
        $stmt = $this->scopedQuery(
            'SELECT id, identity_id, source_id, source_type, external_id, '
            . 'account_status, last_observed_at, created_at, updated_at '
            . 'FROM accounts '
            . 'WHERE tenant_id = :tenant_id AND source_id = :sid AND external_id = :eid '
            . 'LIMIT 1',
            ['sid' => $sourceId, 'eid' => $externalId],
        );

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /**
     * Insert if absent, update fields if present. Returns
     * ['id' => string, 'created' => bool, 'changed' => bool].
     *
     * @return array{id: string, created: bool, changed: bool}
     */
    public function upsert(
        string $sourceId,
        string $sourceType,
        string $externalId,
        ?string $identityId,
        string $accountStatus,
        string $lastObservedAt,
    ): array {
        $existing = $this->findBySourceAndExternalId($sourceId, $externalId);

        if ($existing === null) {
            $id = $this->newUuid();

            $this->scopedInsert('accounts', [
                'id' => $id,
                'identity_id' => $identityId,
                'source_id' => $sourceId,
                'source_type' => $sourceType,
                'external_id' => $externalId,
                'account_status' => $accountStatus,
                'last_observed_at' => $lastObservedAt,
            ]);

            return ['id' => $id, 'created' => true, 'changed' => true];
        }

        $changed = ((string) ($existing['account_status'] ?? '')) !== $accountStatus
            || ((string) ($existing['identity_id'] ?? '')) !== (string) ($identityId ?? '');

        $this->scopedQuery(
            'UPDATE accounts SET identity_id = :iid, account_status = :st, '
            . 'last_observed_at = :los, updated_at = now() '
            . 'WHERE tenant_id = :tenant_id AND id = :id',
            [
                'iid' => $identityId,
                'st' => $accountStatus,
                'los' => $lastObservedAt,
                'id' => (string) $existing['id'],
            ],
        );

        return ['id' => (string) $existing['id'], 'created' => false, 'changed' => $changed];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForIdentity(string $identityId): array
    {
        $stmt = $this->scopedQuery(
            'SELECT id, source_id, source_type, external_id, account_status, last_observed_at '
            . 'FROM accounts WHERE tenant_id = :tenant_id AND identity_id = :iid '
            . 'ORDER BY source_id, external_id',
            ['iid' => $identityId],
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function markObserved(string $accountId, string $observedAt): void
    {
        $this->assertOwned('accounts', $accountId);

        $this->scopedQuery(
            'UPDATE accounts SET last_observed_at = :ts, updated_at = now() '
            . 'WHERE tenant_id = :tenant_id AND id = :id',
            ['ts' => $observedAt, 'id' => $accountId],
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

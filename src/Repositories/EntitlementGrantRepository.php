<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Tenancy\TenantScopedRepository;
use PDO;

final class EntitlementGrantRepository extends TenantScopedRepository
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listForAccount(string $accountId): array
    {
        $stmt = $this->scopedQuery(
            'SELECT id, account_id, entitlement_key, observed_at, removed_at, '
            . 'created_at, updated_at '
            . 'FROM entitlement_grants '
            . 'WHERE tenant_id = :tenant_id AND account_id = :aid AND removed_at IS NULL '
            . 'ORDER BY entitlement_key',
            ['aid' => $accountId],
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Reconcile the active grants for an account against the observed list.
     * Active grants not in $observedKeys are tombstoned (removed_at set).
     * Keys present in $observedKeys but absent (or tombstoned) get inserted
     * or revived. Returns counts of added and removed grants.
     *
     * @param list<string> $observedKeys
     * @return array{added: int, removed: int}
     */
    public function replaceForAccount(string $accountId, array $observedKeys, string $observedAt): array
    {
        $this->assertOwned('accounts', $accountId);

        $observedSet = array_flip(array_unique($observedKeys));

        $existing = $this->scopedQuery(
            'SELECT entitlement_key, removed_at FROM entitlement_grants '
            . 'WHERE tenant_id = :tenant_id AND account_id = :aid',
            ['aid' => $accountId],
        )->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $existingActive = [];
        $existingTombstoned = [];

        foreach ($existing as $row) {
            $key = (string) $row['entitlement_key'];
            if ($row['removed_at'] === null) {
                $existingActive[$key] = true;
            } else {
                $existingTombstoned[$key] = true;
            }
        }

        $added = 0;
        $removed = 0;

        foreach ($observedSet as $key => $_) {
            $key = (string) $key;
            if (isset($existingActive[$key])) {
                $this->scopedQuery(
                    'UPDATE entitlement_grants SET observed_at = :ts, updated_at = now() '
                    . 'WHERE tenant_id = :tenant_id AND account_id = :aid AND entitlement_key = :k',
                    ['ts' => $observedAt, 'aid' => $accountId, 'k' => $key],
                );
                continue;
            }

            if (isset($existingTombstoned[$key])) {
                $this->scopedQuery(
                    'UPDATE entitlement_grants SET removed_at = NULL, observed_at = :ts, updated_at = now() '
                    . 'WHERE tenant_id = :tenant_id AND account_id = :aid AND entitlement_key = :k',
                    ['ts' => $observedAt, 'aid' => $accountId, 'k' => $key],
                );
                $added++;
                continue;
            }

            $this->scopedInsert('entitlement_grants', [
                'id' => $this->newUuid(),
                'account_id' => $accountId,
                'entitlement_key' => $key,
                'observed_at' => $observedAt,
            ]);
            $added++;
        }

        foreach ($existingActive as $key => $_) {
            if (!isset($observedSet[$key])) {
                $this->scopedQuery(
                    'UPDATE entitlement_grants SET removed_at = :ts, updated_at = now() '
                    . 'WHERE tenant_id = :tenant_id AND account_id = :aid AND entitlement_key = :k',
                    ['ts' => $observedAt, 'aid' => $accountId, 'k' => (string) $key],
                );
                $removed++;
            }
        }

        return ['added' => $added, 'removed' => $removed];
    }

    public function removeForAccount(string $accountId, string $removedAt): int
    {
        $this->assertOwned('accounts', $accountId);

        $stmt = $this->scopedQuery(
            'UPDATE entitlement_grants SET removed_at = :ts, updated_at = now() '
            . 'WHERE tenant_id = :tenant_id AND account_id = :aid AND removed_at IS NULL',
            ['ts' => $removedAt, 'aid' => $accountId],
        );

        return $stmt->rowCount();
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

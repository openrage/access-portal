<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Tenancy\TenantScopedRepository;
use PDO;

/**
 * Tenant-scoped read interface to the access matrix: given a set of job-code
 * ids, returns the entitlement keys those job codes confer.
 *
 * The underlying schema is owned by the access-matrix module (see Phase 6
 * tenant-scoped admin surface). This repository only reads.
 */
final class AccessMatrixRepository extends TenantScopedRepository
{
    /**
     * @param list<string> $jobCodeIds
     * @return list<string> Entitlement keys (deduplicated).
     */
    public function getEntitlementsForJobCodes(array $jobCodeIds): array
    {
        if ($jobCodeIds === []) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach (array_values($jobCodeIds) as $i => $id) {
            $key = 'jc' . $i;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }

        $stmt = $this->scopedQuery(
            'SELECT DISTINCT entitlement_key FROM access_matrix '
            . 'WHERE tenant_id = :tenant_id '
            . '  AND job_code_id IN (' . implode(', ', $placeholders) . ') '
            . 'ORDER BY entitlement_key',
            $params,
        );

        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);
        return is_array($rows) ? array_map('strval', $rows) : [];
    }
}

<?php

declare(strict_types=1);

namespace App\Org;

use App\Org\OrgAggregations\DriftSummary;
use App\Tenancy\TenantContextProvider;
use PDO;
use Psr\Log\LoggerInterface;

final class CrossTenantQueryService
{
    public function __construct(
        private readonly OrgContext $orgContext,
        private readonly TenantContextProvider $tenantContextProvider,
        private readonly PDO $pdo,
        private readonly LoggerInterface $auditLogger,
    ) {
    }

    /**
     * @return array<string, int>
     */
    public function aggregateGhostAccessCounts(): array
    {
        $this->auditOrgQuery('aggregateGhostAccessCounts');

        $out = [];

        foreach ($this->orgContext->accessibleTenantIds as $tenantId) {
            $this->withTenantSession($tenantId, function () use (&$out, $tenantId): void {
                $stmt = $this->pdo->prepare(
                    'SELECT COUNT(*) FROM reconciliation_results '
                    . 'WHERE tenant_id = :t AND finding = :ghost'
                );
                $stmt->execute(['t' => $tenantId, 'ghost' => 'ghost']);
                $out[$tenantId] = (int) $stmt->fetchColumn();
            });
        }

        return $out;
    }

    /**
     * @return array<string, DriftSummary>
     */
    public function aggregateReconciliationDrift(): array
    {
        $this->auditOrgQuery('aggregateReconciliationDrift');

        $out = [];

        foreach ($this->orgContext->accessibleTenantIds as $tenantId) {
            $this->withTenantSession($tenantId, function () use (&$out, $tenantId): void {
                $countsStmt = $this->pdo->prepare(
                    'SELECT finding, COUNT(*) AS n FROM reconciliation_results '
                    . 'WHERE tenant_id = :t '
                    . '  AND run_id = ('
                    . '      SELECT run_id FROM reconciliation_results '
                    . '      WHERE tenant_id = :t '
                    . '      ORDER BY recorded_at DESC LIMIT 1'
                    . '  ) '
                    . 'GROUP BY finding'
                );
                $countsStmt->execute(['t' => $tenantId]);

                $counts = ['ghost' => 0, 'missing' => 0, 'extra' => 0, 'orphan' => 0];
                foreach ($countsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    $finding = (string) $row['finding'];
                    if (isset($counts[$finding])) {
                        $counts[$finding] = (int) $row['n'];
                    }
                }

                $lastStmt = $this->pdo->prepare(
                    'SELECT MAX(recorded_at) FROM reconciliation_results WHERE tenant_id = :t'
                );
                $lastStmt->execute(['t' => $tenantId]);
                $lastReconciled = $lastStmt->fetchColumn();

                $out[$tenantId] = new DriftSummary(
                    tenantId: $tenantId,
                    ghostCount: $counts['ghost'],
                    missingCount: $counts['missing'],
                    extraCount: $counts['extra'],
                    orphanCount: $counts['orphan'],
                    lastReconciledAt: $lastReconciled === false || $lastReconciled === null ? null : (string) $lastReconciled,
                );
            });
        }

        return $out;
    }

    /**
     * @return array<string, int>
     */
    public function aggregateOpenAlertCounts(): array
    {
        $this->auditOrgQuery('aggregateOpenAlertCounts');

        $out = [];

        foreach ($this->orgContext->accessibleTenantIds as $tenantId) {
            $this->withTenantSession($tenantId, function () use (&$out, $tenantId): void {
                $stmt = $this->pdo->prepare(
                    'SELECT COUNT(*) FROM alerts '
                    . "WHERE tenant_id = :t AND status = 'open'"
                );
                $stmt->execute(['t' => $tenantId]);
                $out[$tenantId] = (int) $stmt->fetchColumn();
            });
        }

        return $out;
    }

    /**
     * Sets the database session's app.tenant_id (so RLS policies pin queries
     * to that tenant) and runs $work. Always restores the session to NULL on
     * exit so a leaked-context bug cannot silently widen a later query.
     */
    private function withTenantSession(string $tenantId, callable $work): void
    {
        $set = $this->pdo->prepare('SELECT set_tenant_context(:t::uuid)');
        $set->execute(['t' => $tenantId]);

        try {
            $work();
        } finally {
            $this->pdo->exec("SELECT set_config('app.tenant_id', '', true)");
        }
    }

    private function auditOrgQuery(string $event): void
    {
        $this->auditLogger->info('org.query', [
            'event' => $event,
            'org_id' => $this->orgContext->orgId,
            'user_id' => $this->orgContext->userId,
            'tenants_queried' => count($this->orgContext->accessibleTenantIds),
        ]);
    }
}

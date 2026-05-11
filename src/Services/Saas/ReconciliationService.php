<?php

declare(strict_types=1);

namespace App\Services\Saas;

use App\Logging\AuditLogger;
use App\Repositories\AccessMatrixRepository;
use App\Repositories\EntitlementGrantRepository;
use App\Repositories\IdentityRepository;
use App\Repositories\JobCodeRepository;
use App\Repositories\ReconciliationResultRepository;
use App\Tenancy\TenantContext;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class ReconciliationService
{
    public const FINDING_MISSING = 'missing';
    public const FINDING_EXTRA = 'extra';
    public const FINDING_GHOST = 'ghost';
    public const FINDING_ORPHAN = 'orphan';
    public const FINDING_OK = 'ok';

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly EntitlementGrantRepository $grants,
        private readonly AccessMatrixRepository $accessMatrix,
        private readonly JobCodeRepository $jobCodes,
        private readonly IdentityRepository $identities,
        private readonly ReconciliationResultRepository $results,
        private readonly AuditLogger $audit,
        private readonly PDO $pdo,
    ) {
    }

    public function reconcile(): ReconciliationRunSummary
    {
        $startedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $runId = $this->newUuid();

        $totalIdentities = 0;
        $missing = 0;
        $extra = 0;
        $ghost = 0;
        $orphan = 0;
        $ok = 0;

        foreach ($this->iterateIdentities() as $identity) {
            $totalIdentities++;

            $identityId = (string) $identity['id'];
            $identityStatus = (string) ($identity['status'] ?? 'unknown');
            $jobCodeIds = $this->jobCodeIdsForIdentity($identityId);

            $expected = $jobCodeIds === []
                ? []
                : $this->accessMatrix->getEntitlementsForJobCodes($jobCodeIds);
            $expectedSet = array_flip($expected);

            $actual = $this->actualEntitlementsForIdentity($identityId);
            $actualSet = array_flip($actual);

            if ($identityStatus === 'terminated' && $actual !== []) {
                foreach ($actual as $key) {
                    $this->results->record($runId, $identityId, self::FINDING_GHOST, $key);
                    $ghost++;
                }
                continue;
            }

            $missingForIdentity = array_diff_key($expectedSet, $actualSet);
            foreach (array_keys($missingForIdentity) as $key) {
                $this->results->record($runId, $identityId, self::FINDING_MISSING, (string) $key);
                $missing++;
            }

            $extraForIdentity = array_diff_key($actualSet, $expectedSet);
            foreach (array_keys($extraForIdentity) as $key) {
                $this->results->record($runId, $identityId, self::FINDING_EXTRA, (string) $key);
                $extra++;
            }

            if ($missingForIdentity === [] && $extraForIdentity === []) {
                $this->results->record($runId, $identityId, self::FINDING_OK, '');
                $ok++;
            }
        }

        foreach ($this->iterateOrphanAccounts() as $account) {
            $this->results->record(
                $runId,
                null,
                self::FINDING_ORPHAN,
                sprintf('account:%s/%s', (string) $account['source_id'], (string) $account['external_id']),
            );
            $orphan++;
        }

        $finishedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $summary = new ReconciliationRunSummary(
            runId: $runId,
            startedAt: $startedAt->format('Y-m-d\TH:i:s\Z'),
            finishedAt: $finishedAt->format('Y-m-d\TH:i:s\Z'),
            identitiesScanned: $totalIdentities,
            missing: $missing,
            extra: $extra,
            ghost: $ghost,
            orphan: $orphan,
            ok: $ok,
        );

        $this->audit->log(
            actor: 'reconciliation',
            event: 'reconciliation.completed',
            details: [
                'run_id' => $runId,
                'identities_scanned' => $totalIdentities,
                'missing' => $missing,
                'extra' => $extra,
                'ghost' => $ghost,
                'orphan' => $orphan,
                'ok' => $ok,
            ],
        );

        return $summary;
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function iterateIdentities(): iterable
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, status FROM identities WHERE tenant_id = :t ORDER BY id'
        );
        $stmt->execute(['t' => $this->tenantContext->tenantId]);

        while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            yield $row;
        }
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function iterateOrphanAccounts(): iterable
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, source_id, external_id FROM accounts '
            . 'WHERE tenant_id = :t AND identity_id IS NULL ORDER BY source_id, external_id'
        );
        $stmt->execute(['t' => $this->tenantContext->tenantId]);

        while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            yield $row;
        }
    }

    /**
     * @return list<string>
     */
    private function jobCodeIdsForIdentity(string $identityId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT job_code_id FROM identity_job_codes '
            . 'WHERE tenant_id = :t AND identity_id = :iid'
        );
        $stmt->execute(['t' => $this->tenantContext->tenantId, 'iid' => $identityId]);
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);

        return is_array($rows) ? array_map('strval', $rows) : [];
    }

    /**
     * @return list<string>
     */
    private function actualEntitlementsForIdentity(string $identityId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT DISTINCT g.entitlement_key '
            . 'FROM entitlement_grants g '
            . 'JOIN accounts a ON a.id = g.account_id AND a.tenant_id = g.tenant_id '
            . 'WHERE g.tenant_id = :t '
            . '  AND a.identity_id = :iid '
            . '  AND g.removed_at IS NULL '
            . 'ORDER BY g.entitlement_key'
        );
        $stmt->execute(['t' => $this->tenantContext->tenantId, 'iid' => $identityId]);

        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);
        return is_array($rows) ? array_map('strval', $rows) : [];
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

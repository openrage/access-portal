<?php

declare(strict_types=1);

namespace App\Connectors\Normalization;

use App\Ingress\DecryptedPayload;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantContextProvider;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Psr\Log\LoggerInterface;

final class IngressWorker
{
    private const CLAIM_BATCH = 16;

    private const MAX_ATTEMPTS = 5;

    private const VISIBILITY_TIMEOUT_SECONDS = 300;

    /**
     * @param callable(TenantContext): RecordNormalizer $normalizerFactory
     *     Returns a RecordNormalizer wired to the supplied TenantContext.
     *     The factory MUST construct fresh repositories so RLS-bound state
     *     does not leak between tenant claims.
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly TenantContextProvider $tenantContexts,
        private $normalizerFactory,
        private readonly string $workerId,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function runOnce(): int
    {
        $this->reapStuckClaims();

        $rows = $this->claim(self::CLAIM_BATCH);
        if ($rows === []) {
            return 0;
        }

        $processed = 0;

        foreach ($rows as $row) {
            $this->processRow($row);
            $processed++;
        }

        return $processed;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function claim(int $batchSize): array
    {
        $this->pdo->beginTransaction();

        try {
            $select = $this->pdo->prepare(
                'SELECT id, ack_id, tenant_id, agent_id, payload_blob, schema_version '
                . 'FROM ingress_queue '
                . "WHERE status = 'pending' "
                . 'ORDER BY agent_id, enqueued_at '
                . 'LIMIT :n FOR UPDATE SKIP LOCKED'
            );
            $select->bindValue(':n', $batchSize, PDO::PARAM_INT);
            $select->execute();
            $rows = $select->fetchAll(PDO::FETCH_ASSOC) ?: [];

            if ($rows === []) {
                $this->pdo->commit();
                return [];
            }

            $update = $this->pdo->prepare(
                "UPDATE ingress_queue SET status = 'claimed', claimed_at = now(), claimed_by = :w "
                . 'WHERE id = :id'
            );

            foreach ($rows as $row) {
                $update->execute(['w' => $this->workerId, 'id' => $row['id']]);
            }

            $this->pdo->commit();
            return $rows;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            $this->logger->error('=== INGRESS === worker.claim_failed', [
                'worker_id' => $this->workerId,
                'error' => $e->getMessage(),
            ]);
            return [];
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function processRow(array $row): void
    {
        $rowId = (int) $row['id'];
        $tenantId = (string) $row['tenant_id'];

        try {
            $context = $this->tenantContexts->forBackgroundJob($tenantId);
            $this->setSessionTenant($context);

            $payload = $this->hydratePayload($row);
            $normalizer = ($this->normalizerFactory)($context);
            $result = $normalizer->normalize($payload);

            $this->markProcessed($rowId, [
                'created' => $result->countsCreated,
                'updated' => $result->countsUpdated,
                'unchanged' => $result->countsUnchanged,
                'identity_resolution_failures' => $result->identityResolutionFailures,
            ]);
        } catch (\Throwable $e) {
            $this->logger->warning('=== INGRESS === worker.process_failed', [
                'worker_id' => $this->workerId,
                'row_id' => $rowId,
                'tenant_id' => $tenantId,
                'error' => $e->getMessage(),
            ]);

            $this->handleFailure($rowId, $tenantId, $e);
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydratePayload(array $row): DecryptedPayload
    {
        $blob = (string) $row['payload_blob'];
        $decoded = json_decode($blob, true, flags: JSON_BIGINT_AS_STRING);

        if (!is_array($decoded)) {
            throw new \RuntimeException('ingress_queue payload_blob is not valid JSON.');
        }

        $records = $decoded['records'] ?? [];
        if (!is_array($records)) {
            $records = [];
        }

        return new DecryptedPayload(
            tenantId: (string) $decoded['tenant_id'],
            agentId: (string) $decoded['agent_id'],
            runId: (string) $decoded['run_id'],
            sourceId: (string) $decoded['source_id'],
            sourceType: (string) $decoded['source_type'],
            schemaVersion: (string) $decoded['schema_version'],
            capturedAt: (string) $decoded['captured_at'],
            payloadHash: (string) $decoded['payload_hash'],
            recordCount: (int) $decoded['record_count'],
            records: $records,
            kmsKeyId: '',
        );
    }

    private function setSessionTenant(TenantContext $context): void
    {
        $stmt = $this->pdo->prepare('SELECT set_tenant_context(:t::uuid)');
        $stmt->execute(['t' => $context->tenantId]);
    }

    /**
     * @param array<string, int> $counts
     */
    private function markProcessed(int $rowId, array $counts): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE ingress_queue SET status = 'processed' WHERE id = :id"
        );
        $stmt->execute(['id' => $rowId]);

        $this->logger->info('=== INGRESS === worker.processed', [
            'worker_id' => $this->workerId,
            'row_id' => $rowId,
        ] + $counts);
    }

    private function handleFailure(int $rowId, string $tenantId, \Throwable $e): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE((SELECT count(*) FROM ingress_dead_letter '
            . 'WHERE original_row_id = :id), 0) AS prior_attempts'
        );
        $stmt->execute(['id' => $rowId]);
        $priorAttempts = (int) ($stmt->fetchColumn() ?: 0);

        if ($this->isPermanent($e) || $priorAttempts + 1 >= self::MAX_ATTEMPTS) {
            $this->parkInDlq($rowId, $tenantId, $e);
            return;
        }

        $this->pdo->prepare(
            "UPDATE ingress_queue SET status = 'pending', claimed_at = NULL, claimed_by = NULL "
            . 'WHERE id = :id'
        )->execute(['id' => $rowId]);
    }

    private function parkInDlq(int $rowId, string $tenantId, \Throwable $e): void
    {
        $blobStmt = $this->pdo->prepare(
            'SELECT payload_blob, schema_version, agent_id, ack_id FROM ingress_queue WHERE id = :id'
        );
        $blobStmt->execute(['id' => $rowId]);
        $row = $blobStmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return;
        }

        $insert = $this->pdo->prepare(
            'INSERT INTO ingress_dead_letter '
            . '(tenant_id, original_row_id, ack_id, agent_id, schema_version, payload_blob, parked_at, reason) '
            . 'VALUES (:tenant_id, :rid, :ack, :agent, :ver, :blob, now(), :reason)'
        );

        $insert->bindValue(':tenant_id', $tenantId);
        $insert->bindValue(':rid', $rowId, PDO::PARAM_INT);
        $insert->bindValue(':ack', (string) $row['ack_id']);
        $insert->bindValue(':agent', $row['agent_id'] === null ? null : (string) $row['agent_id']);
        $insert->bindValue(':ver', (string) $row['schema_version']);
        $insert->bindValue(':blob', (string) $row['payload_blob'], PDO::PARAM_LOB);
        $insert->bindValue(':reason', substr($e->getMessage(), 0, 1000));
        $insert->execute();

        $this->pdo->prepare(
            "UPDATE ingress_queue SET status = 'failed' WHERE id = :id"
        )->execute(['id' => $rowId]);

        $this->logger->error('=== INGRESS === worker.parked_dlq', [
            'worker_id' => $this->workerId,
            'row_id' => $rowId,
            'tenant_id' => $tenantId,
            'reason' => $e->getMessage(),
        ]);
    }

    private function isPermanent(\Throwable $e): bool
    {
        return $e instanceof \InvalidArgumentException
            || $e instanceof \DomainException
            || $e instanceof \JsonException;
    }

    private function reapStuckClaims(): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE ingress_queue SET status = 'pending', claimed_at = NULL, claimed_by = NULL "
            . "WHERE status = 'claimed' AND claimed_at < now() - (:to || ' seconds')::interval"
        );

        $stmt->execute(['to' => (string) self::VISIBILITY_TIMEOUT_SECONDS]);

        if ($stmt->rowCount() > 0) {
            $this->logger->warning('=== INGRESS === worker.reaped_stuck_claims', [
                'count' => $stmt->rowCount(),
                'visibility_seconds' => self::VISIBILITY_TIMEOUT_SECONDS,
            ]);
        }
    }
}

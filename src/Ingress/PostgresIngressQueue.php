<?php

declare(strict_types=1);

namespace App\Ingress;

use PDO;
use Psr\Log\LoggerInterface;

final class PostgresIngressQueue implements IngressQueue
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function enqueue(string $tenantId, DecryptedPayload $payload): string
    {
        $ackId = $this->newUuid();

        $blob = json_encode([
            'tenant_id'      => $payload->tenantId,
            'agent_id'       => $payload->agentId,
            'run_id'         => $payload->runId,
            'source_id'      => $payload->sourceId,
            'source_type'    => $payload->sourceType,
            'schema_version' => $payload->schemaVersion,
            'captured_at'    => $payload->capturedAt,
            'payload_hash'   => $payload->payloadHash,
            'record_count'   => $payload->recordCount,
            'records'        => $payload->records,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        $stmt = $this->pdo->prepare(
            'INSERT INTO ingress_queue '
            . '(ack_id, tenant_id, agent_id, payload_blob, schema_version, enqueued_at, status) '
            . "VALUES (:ack_id, :tenant_id, :agent_id, :blob, :schema_version, now(), 'pending')"
        );

        $stmt->bindValue(':ack_id', $ackId, PDO::PARAM_STR);
        $stmt->bindValue(':tenant_id', $tenantId, PDO::PARAM_STR);
        $stmt->bindValue(':agent_id', $payload->agentId, PDO::PARAM_STR);
        $stmt->bindValue(':blob', $blob, PDO::PARAM_LOB);
        $stmt->bindValue(':schema_version', $payload->schemaVersion, PDO::PARAM_STR);
        $stmt->execute();

        return $ackId;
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

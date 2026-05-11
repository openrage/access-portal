<?php

declare(strict_types=1);

namespace App\Ingress;

final class DecryptedPayload
{
    /**
     * @param list<array<string, mixed>> $records
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $agentId,
        public readonly string $runId,
        public readonly string $sourceId,
        public readonly string $sourceType,
        public readonly string $schemaVersion,
        public readonly string $capturedAt,
        public readonly string $payloadHash,
        public readonly int $recordCount,
        public readonly array $records,
        public readonly string $kmsKeyId,
    ) {
    }
}

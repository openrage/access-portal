<?php

declare(strict_types=1);

namespace Throughline\V1\Adapter\Storage;

use DateTimeImmutable;
use PDO;
use PDOException;
use Throughline\V1\Audit\BoundaryAuditRecord;
use Throughline\V1\Audit\BoundaryAuditVocabulary;
use Throughline\V1\Contract\Audit\SentinelAuditStorage;
use Throughline\V1\Contract\Storage\StorageFailed;
use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * Postgres-backed SentinelAuditStorage. Persists sentinel-tagged audit
 * records in a single flat table (no schema-per-tenant; there are no
 * tenants in this surface).
 *
 * Table name: v1_sentinel_audit. Columns:
 *   id BIGSERIAL PRIMARY KEY,
 *   record JSONB NOT NULL,
 *   appended_at TIMESTAMPTZ NOT NULL DEFAULT now()
 *
 * Insertion order is preserved by id ordering.
 *
 * Caller owns the PDO lifecycle. The constructor enforces driver name
 * 'pgsql'; on mismatch, throws StorageFailed('storage_substrate_failure').
 * Per multi-tenancy-foundation.md §4, no tenant-value whitelist is
 * needed here because no tenant value reaches SQL — the only string
 * placed in the tenant slot of a record this substrate accepts is the
 * BoundaryAuditVocabulary::NO_TENANT_CONTEXT literal, which is a
 * compile-time constant.
 *
 * Failures collapse to StorageFailed:
 *   - constructor driver mismatch → 'storage_substrate_failure'
 *   - tenant-scoped record offered → 'cross_tenant_attempt'
 *   - PDOException from substrate → 'storage_substrate_failure'
 *   - JSON serialization failure → 'storage_substrate_failure'
 *
 * PDOException MUST NOT escape this adapter.
 */
final class PostgresSentinelAuditStorage implements SentinelAuditStorage
{
    private const TABLE = 'v1_sentinel_audit';
    private const OCCURRED_AT_FORMAT = 'Y-m-d\TH:i:s.uP';

    public function __construct(
        private readonly PDO $pdo,
    ) {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'pgsql') {
            throw new StorageFailed('storage_substrate_failure');
        }
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function append(BoundaryAuditRecord $record): void
    {
        if ($record->tenant instanceof TenantScope) {
            throw new StorageFailed('cross_tenant_attempt');
        }

        $serialized = json_encode(
            $this->serialize($record),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
        if ($serialized === false) {
            throw new StorageFailed('storage_substrate_failure');
        }

        try {
            $this->ensureTable();
            $stmt = $this->pdo->prepare(
                'INSERT INTO "' . self::TABLE . '" (record) VALUES (?::jsonb)'
            );
            $stmt->execute([$serialized]);
        } catch (PDOException $e) {
            throw new StorageFailed('storage_substrate_failure');
        }
    }

    public function readAll(): array
    {
        try {
            $this->ensureTable();
            $stmt = $this->pdo->query(
                'SELECT record FROM "' . self::TABLE . '" ORDER BY id ASC'
            );
            $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            throw new StorageFailed('storage_substrate_failure');
        }

        $records = [];
        foreach ($rows as $json) {
            $decoded = json_decode((string) $json, true);
            if (!is_array($decoded)) {
                throw new StorageFailed('storage_substrate_failure');
            }
            $records[] = $this->deserialize($decoded);
        }
        return $records;
    }

    private function ensureTable(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS "' . self::TABLE . '" ('
            . 'id BIGSERIAL PRIMARY KEY, '
            . 'record JSONB NOT NULL, '
            . 'appended_at TIMESTAMPTZ NOT NULL DEFAULT now()'
            . ')'
        );
    }

    /**
     * @return array<string, string>
     */
    private function serialize(BoundaryAuditRecord $record): array
    {
        return [
            'tenant_kind'                      => 'no_tenant_sentinel',
            'tenant_value'                     => BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
            'boundary_identifier'              => $record->boundary,
            'principal_class'                  => $record->principalClass,
            'authenticated_principal_identity' => $record->authenticatedPrincipalIdentity,
            'outcome'                          => $record->outcome,
            'reason_code'                      => $record->reasonCode,
            'occurred_at'                      => $record->occurredAt->format(self::OCCURRED_AT_FORMAT),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function deserialize(array $data): BoundaryAuditRecord
    {
        if (($data['tenant_kind'] ?? null) !== 'no_tenant_sentinel'
            || ($data['tenant_value'] ?? null) !== BoundaryAuditVocabulary::NO_TENANT_CONTEXT
            || !is_string($data['boundary_identifier'] ?? null)
            || !is_string($data['principal_class'] ?? null)
            || !is_string($data['authenticated_principal_identity'] ?? null)
            || !is_string($data['outcome'] ?? null)
            || !is_string($data['reason_code'] ?? null)
            || !is_string($data['occurred_at'] ?? null)
        ) {
            throw new StorageFailed('storage_substrate_failure');
        }

        $occurredAt = DateTimeImmutable::createFromFormat(
            self::OCCURRED_AT_FORMAT,
            $data['occurred_at'],
        );
        if ($occurredAt === false) {
            throw new StorageFailed('storage_substrate_failure');
        }

        return new BoundaryAuditRecord(
            tenant: BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
            boundary: $data['boundary_identifier'],
            principalClass: $data['principal_class'],
            authenticatedPrincipalIdentity: $data['authenticated_principal_identity'],
            outcome: $data['outcome'],
            reasonCode: $data['reason_code'],
            occurredAt: $occurredAt,
        );
    }
}

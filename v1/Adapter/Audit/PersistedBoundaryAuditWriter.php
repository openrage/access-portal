<?php

declare(strict_types=1);

namespace Throughline\V1\Adapter\Audit;

use DateTimeImmutable;
use RuntimeException;
use Throughline\V1\Audit\BoundaryAuditRecord;
use Throughline\V1\Audit\BoundaryAuditWriter;
use Throughline\V1\Contract\Storage\TenantPartitionedStorage;
use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * Layered adapter: implements {@see BoundaryAuditWriter} by
 * delegating per-tenant persistence to a
 * {@see TenantPartitionedStorage}. Application-layer scoping is
 * enforced here (no sentinel records persisted); substrate-layer
 * scoping is the storage adapter's responsibility (per
 * multi-tenancy-foundation.md §4 — defense in depth).
 *
 * Rejects no-tenant-sentinel records by throwing. The in-memory
 * BoundaryAuditWriter (`InMemoryBoundaryAuditWriter`) remains the
 * correct sink for sentinel-tagged audit emissions until a separate
 * out-of-tenant audit substrate is designed in a future Strategist
 * step. The contract's "fail-closed on inability to durably record"
 * is satisfied by throwing rather than persisting into a synthetic
 * partition or a cross-tenant audit table.
 *
 * Dev/test grade: the per-record key derivation uses
 * `count($storage->keys($tenant))` on each write, which is correct
 * only for non-concurrent dev/test substrates. Persistent-substrate
 * adapters MUST replace this strategy with a monotonic counter
 * primitive provided by the substrate.
 *
 * The single readback `recordsForTenant(TenantScope)` is tenant-
 * scoped by construction — it cannot return records for any other
 * tenant. It is a harness/CI convenience and is NEVER consulted by
 * IngressVerifier, HandoffReceiver, or LandingCoordinator.
 */
final class PersistedBoundaryAuditWriter implements BoundaryAuditWriter
{
    private readonly TenantPartitionedStorage $storage;

    public function __construct(TenantPartitionedStorage $storage)
    {
        $this->storage = $storage;
    }

    public function write(BoundaryAuditRecord $record): void
    {
        $tenantSlot = $record->tenant;
        if (!($tenantSlot instanceof TenantScope)) {
            // The no-tenant-sentinel branch (a string equal to
            // BoundaryAuditVocabulary::NO_TENANT_CONTEXT) has no
            // tenant partition by construction. The contract spans
            // no more than one tenant per call; persisting these
            // records here would require either a synthetic "system"
            // partition or a cross-tenant table, both forbidden.
            throw new RuntimeException('persisted_writer_rejects_sentinel');
        }

        // Per-record key derivation. Dev/test grade — see class
        // PHPDoc; persistent adapters MUST replace this with a
        // substrate-provided monotonic counter.
        $next = count($this->storage->keys($tenantSlot)) + 1;
        $key  = sprintf('audit:%012d', $next);

        $payload = [
            'tenant_kind'                      => 'tenant_scope',
            'tenant_value'                     => $tenantSlot->value,
            'boundary_identifier'              => $record->boundary,
            'principal_class'                  => $record->principalClass,
            'authenticated_principal_identity' => $record->authenticatedPrincipalIdentity,
            'outcome'                          => $record->outcome,
            'reason_code'                      => $record->reasonCode,
            'occurred_at'                      => $record->occurredAt->format('Y-m-d\TH:i:s.uP'),
        ];

        $serialized = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($serialized === false) {
            throw new RuntimeException('audit_serialization_failed');
        }

        // Any StorageFailed from the storage propagates untouched —
        // the contract requires fail-closed on inability to durably
        // record.
        $this->storage->put($tenantSlot, $key, $serialized);
    }

    /**
     * Tenant-scoped harness/CI readback. NOT a production read path
     * — never consulted by IngressVerifier, HandoffReceiver, or
     * LandingCoordinator.
     *
     * Returns the persisted records reconstructed as plain
     * BoundaryAuditRecord instances in storage-key insertion order.
     *
     * @return list<BoundaryAuditRecord>
     */
    public function recordsForTenant(TenantScope $tenant): array
    {
        $keys    = $this->storage->keys($tenant);
        $records = [];
        foreach ($keys as $key) {
            $raw     = $this->storage->get($tenant, $key);
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)
                || ($decoded['tenant_kind'] ?? null) !== 'tenant_scope'
                || !is_string($decoded['tenant_value'] ?? null)
                || !is_string($decoded['boundary_identifier'] ?? null)
                || !is_string($decoded['principal_class'] ?? null)
                || !is_string($decoded['authenticated_principal_identity'] ?? null)
                || !is_string($decoded['outcome'] ?? null)
                || !is_string($decoded['reason_code'] ?? null)
                || !is_string($decoded['occurred_at'] ?? null)
            ) {
                throw new RuntimeException('audit_deserialization_failed');
            }

            $occurredAt = DateTimeImmutable::createFromFormat(
                'Y-m-d\TH:i:s.uP',
                $decoded['occurred_at'],
            );
            if ($occurredAt === false) {
                throw new RuntimeException('audit_deserialization_failed');
            }

            $records[] = new BoundaryAuditRecord(
                tenant: $tenant,
                boundary: $decoded['boundary_identifier'],
                principalClass: $decoded['principal_class'],
                authenticatedPrincipalIdentity: $decoded['authenticated_principal_identity'],
                outcome: $decoded['outcome'],
                reasonCode: $decoded['reason_code'],
                occurredAt: $occurredAt,
            );
        }
        return $records;
    }
}

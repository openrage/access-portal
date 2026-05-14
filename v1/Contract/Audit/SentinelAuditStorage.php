<?php

declare(strict_types=1);

namespace Throughline\V1\Contract\Audit;

use Throughline\V1\Audit\BoundaryAuditRecord;
use Throughline\V1\Contract\Storage\StorageFailed;

/**
 * Substrate contract for durable sentinel-tagged audit records.
 *
 * Sentinel records (BoundaryAuditRecord with the no-tenant sentinel
 * in its discriminated tenant slot) cannot be persisted via
 * TenantPartitionedStorage, because that contract requires a
 * TenantScope on every call. This contract is the structural answer:
 * a flat append-and-read surface that takes only the record.
 *
 * Implementations MUST persist records in insertion order and MUST
 * NOT span tenants (there are no tenants in this surface). The
 * companion writer adapter (PersistedSentinelBoundaryAuditWriter,
 * the BoundaryAuditWriter side) is responsible for ensuring only
 * sentinel-tagged records reach this contract; this contract itself
 * MUST reject tenant-scoped records as cross_tenant_attempt at the
 * substrate layer, mirroring TenantPartitionedStorage's symmetric
 * substrate-level guard for the inverse case.
 *
 * Failure shape: throw StorageFailed (the existing reason-code
 * vocabulary). No new reason codes are introduced by this contract.
 *
 * Not consumed by IngressVerifier, HandoffReceiver,
 * LandingCoordinator, or V1Pipeline. Consumed only by
 * PersistedSentinelBoundaryAuditWriter.
 */
interface SentinelAuditStorage
{
    /**
     * Append one sentinel-tagged audit record in insertion order.
     *
     * Implementations MUST reject records whose tenant slot is a
     * TenantScope instance (tenant-attributable records belong on
     * TenantPartitionedStorage via PersistedBoundaryAuditWriter, not
     * here). Throw StorageFailed('cross_tenant_attempt') on such
     * records.
     *
     * Substrate failures (broker / DB / disk) throw
     * StorageFailed('storage_substrate_failure').
     *
     * @throws StorageFailed
     */
    public function append(BoundaryAuditRecord $record): void;

    /**
     * Read every persisted sentinel record in insertion order.
     *
     * Returns an empty list if no records have been appended.
     *
     * Substrate failures throw StorageFailed('storage_substrate_failure').
     *
     * @return list<BoundaryAuditRecord>
     * @throws StorageFailed
     */
    public function readAll(): array;
}

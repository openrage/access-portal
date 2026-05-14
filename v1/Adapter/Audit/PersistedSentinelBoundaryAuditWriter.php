<?php

declare(strict_types=1);

namespace Throughline\V1\Adapter\Audit;

use Throughline\V1\Audit\BoundaryAuditRecord;
use Throughline\V1\Audit\BoundaryAuditWriter;
use Throughline\V1\Contract\Audit\SentinelAuditStorage;
use Throughline\V1\Contract\Storage\StorageFailed;
use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * Layered audit writer for sentinel-tagged records, delegating
 * persistence to a SentinelAuditStorage.
 *
 * Counterpart to PersistedBoundaryAuditWriter (which handles the
 * tenant-scoped path). The SplitBoundaryAuditWriter typically routes
 * tenant-scoped records to a PersistedBoundaryAuditWriter and
 * sentinel-tagged records to this writer.
 *
 * This writer REJECTS tenant-scoped records (BoundaryAuditRecord with
 * a TenantScope in its tenant slot) by design. Routing tenant-scoped
 * records here is structurally wrong — they belong in a tenant
 * partition. Throw StorageFailed('cross_tenant_attempt') on such
 * records, mirroring PersistedBoundaryAuditWriter's symmetric guard
 * (which rejects sentinel records there).
 *
 * StorageFailed from the substrate propagates UNTOUCHED.
 */
final class PersistedSentinelBoundaryAuditWriter implements BoundaryAuditWriter
{
    public function __construct(
        private readonly SentinelAuditStorage $storage,
    ) {
    }

    public function write(BoundaryAuditRecord $record): void
    {
        if ($record->tenant instanceof TenantScope) {
            throw new StorageFailed('cross_tenant_attempt');
        }
        $this->storage->append($record);
    }
}

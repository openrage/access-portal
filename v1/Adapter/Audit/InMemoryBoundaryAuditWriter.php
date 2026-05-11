<?php

declare(strict_types=1);

namespace Throughline\V1\Adapter\Audit;

use RuntimeException;
use Throughline\V1\Audit\BoundaryAuditRecord;
use Throughline\V1\Audit\BoundaryAuditWriter;
use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * Dev/test adapter only. NOT a SaaS-side persistent audit substrate.
 *
 * Append-only writer for {@see BoundaryAuditRecord} instances; never
 * mutates records; never skips; never short-circuits on duplicates.
 *
 * The single readback `recordsForTenant(TenantScope)` is tenant-scoped
 * by construction — it cannot return records for any other tenant,
 * and it cannot return no-tenant-sentinel records (those belong to
 * boundaries where no scope was ever resolved, and per
 * v1-foundation-scope.md §3 a tenant reviewer should never see them
 * through a tenant-scoped readback). There is no cross-tenant read
 * path on this adapter, by design.
 *
 * Per v1-foundation-scope.md §3, the v1 surface has no cross-tenant
 * query path; this adapter preserves that property at the readback.
 */
final class InMemoryBoundaryAuditWriter implements BoundaryAuditWriter
{
    /** @var list<BoundaryAuditRecord> */
    private array $records = [];

    public function write(BoundaryAuditRecord $record): void
    {
        if (!($record instanceof BoundaryAuditRecord)) {
            throw new RuntimeException('malformed_audit_record');
        }
        $this->records[] = $record;
    }

    /**
     * Tenant-scoped harness/CI readback. NOT a production read path
     * — never consulted by IngressVerifier, HandoffReceiver, or
     * LandingCoordinator.
     *
     * Filters by exact TenantScope equality on the discriminated
     * tenant slot. Records whose tenant slot is the no-tenant
     * sentinel string are NEVER included.
     *
     * @return list<BoundaryAuditRecord> matching records in insertion order
     */
    public function recordsForTenant(TenantScope $tenant): array
    {
        $matches = [];
        foreach ($this->records as $r) {
            $slot = $r->tenant;
            if ($slot instanceof TenantScope && $slot->equals($tenant)) {
                $matches[] = $r;
            }
        }
        return $matches;
    }
}

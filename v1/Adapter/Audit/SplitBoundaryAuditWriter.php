<?php

declare(strict_types=1);

namespace Throughline\V1\Adapter\Audit;

use InvalidArgumentException;
use RuntimeException;
use Throughline\V1\Audit\BoundaryAuditRecord;
use Throughline\V1\Audit\BoundaryAuditWriter;
use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * Fan-out adapter: routes {@see BoundaryAuditRecord} instances to one
 * of two {@see BoundaryAuditWriter} delegates based on the
 * discriminated tenant slot established in Step 33.
 *
 * Tenant-scoped records (slot is a TenantScope) → tenantScopedSink.
 * No-tenant-sentinel-tagged records (slot is the
 * BoundaryAuditVocabulary::NO_TENANT_CONTEXT string) → sentinelSink.
 *
 * Routing is by record SHAPE only; no field other than the tenant
 * slot is inspected (boundary identifier, outcome, reason code,
 * principal class, authenticated principal identity, and occurred-at
 * never influence routing). Exactly one delegate is called per
 * record; failures from delegates propagate untouched.
 *
 * Per the {@see BoundaryAuditWriter} contract, this adapter MUST NOT
 * enrich, MUST NOT swallow, MUST NOT log. Audit-failure remains a
 * hard failure of the calling boundary.
 *
 * Per v1-foundation-scope.md §3 and multi-tenancy-foundation.md §1,
 * this adapter has no cross-tenant resolution: it never aggregates
 * records across tenants, never compares across delegates, and never
 * returns content from the wrong sink.
 *
 * Both delegate types are the interface {@see BoundaryAuditWriter},
 * not concrete implementations — the split adapter is type-blind to
 * the substrate. Any pair of writers satisfying the contract may be
 * composed.
 */
final class SplitBoundaryAuditWriter implements BoundaryAuditWriter
{
    private readonly BoundaryAuditWriter $tenantScopedSink;
    private readonly BoundaryAuditWriter $sentinelSink;

    public function __construct(
        BoundaryAuditWriter $tenantScopedSink,
        BoundaryAuditWriter $sentinelSink,
    ) {
        if (!($tenantScopedSink instanceof BoundaryAuditWriter)
            || !($sentinelSink instanceof BoundaryAuditWriter)
        ) {
            throw new InvalidArgumentException('malformed_split_writer');
        }
        $this->tenantScopedSink = $tenantScopedSink;
        $this->sentinelSink     = $sentinelSink;
    }

    public function write(BoundaryAuditRecord $record): void
    {
        $tenantSlot = $record->tenant;
        if ($tenantSlot instanceof TenantScope) {
            $this->tenantScopedSink->write($record);
            return;
        }
        if (is_string($tenantSlot)) {
            // BoundaryAuditRecord's constructor (Step 33) guarantees
            // the string branch is exactly the no-tenant sentinel.
            // Arbitrary strings would have failed there.
            $this->sentinelSink->write($record);
            return;
        }
        // Structurally unreachable under current contracts. Present
        // as a guard against future drift on the discriminated slot.
        throw new RuntimeException('split_writer_unrecognized_tenant_shape');
    }

    /**
     * Harness/CI introspection. NEVER used by V1Pipeline or any
     * production component. Returns both delegates so behavioral
     * cases can observe each sink's recorded state through that
     * sink's own readback (where present).
     *
     * @return array{tenant_scoped_sink: BoundaryAuditWriter, sentinel_sink: BoundaryAuditWriter}
     */
    public function delegates(): array
    {
        return [
            'tenant_scoped_sink' => $this->tenantScopedSink,
            'sentinel_sink'      => $this->sentinelSink,
        ];
    }
}

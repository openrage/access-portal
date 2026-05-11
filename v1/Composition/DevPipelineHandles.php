<?php

declare(strict_types=1);

namespace Throughline\V1\Composition;

use InvalidArgumentException;
use Throughline\V1\Adapter\Audit\InMemoryBoundaryAuditWriter;
use Throughline\V1\Adapter\Audit\PersistedBoundaryAuditWriter;
use Throughline\V1\Adapter\Enrollment\PersistedEnrollmentBindingStore;
use Throughline\V1\Adapter\Landing\InMemoryEnvelopeLander;
use Throughline\V1\Adapter\Landing\PersistedEnvelopeLander;
use Throughline\V1\Pipeline\V1Pipeline;

/**
 * Opaque handle bundle returned by
 * {@see DevPipelineFactory::buildWithRecorders()}.
 *
 * Exposes ONLY the pipeline and the two harness/CI-grade readback
 * surfaces (the audit writer and the lander). Not a service locator,
 * not a DI container. Internals such as the enrollment store, the
 * integrity key holder, the binder, and the verifier are deliberately
 * NOT exposed — the smoke entrypoint inspects state only through the
 * tenant-scoped readbacks on the writer and lander.
 */
final class DevPipelineHandles
{
    public readonly V1Pipeline $pipeline;
    public readonly InMemoryBoundaryAuditWriter $auditWriter;
    public readonly InMemoryEnvelopeLander $lander;

    public function __construct(
        V1Pipeline $pipeline,
        InMemoryBoundaryAuditWriter $auditWriter,
        InMemoryEnvelopeLander $lander,
    ) {
        if (!($pipeline instanceof V1Pipeline)
            || !($auditWriter instanceof InMemoryBoundaryAuditWriter)
            || !($lander instanceof InMemoryEnvelopeLander)
        ) {
            throw new InvalidArgumentException('malformed_handles');
        }
        $this->pipeline    = $pipeline;
        $this->auditWriter = $auditWriter;
        $this->lander      = $lander;
    }
}

/**
 * Handles bundle returned by
 * {@see DevPipelineFactory::buildWithSplitAudit()}.
 *
 * Exposes the pipeline and BOTH audit sinks individually so
 * harness/CI consumers can observe tenant-scoped persistence and
 * sentinel-tagged emissions separately. The SplitBoundaryAuditWriter
 * itself is NOT exposed here — re-exposing it would create two
 * observation paths to the same state. Consumers read the sinks
 * directly through each sink's own tenant-scoped readback (or, for
 * sentinel inspection, via reflection on the in-memory sink's
 * private records array — same idiom Step 44's SP cases established).
 */
final class SplitAuditPipelineHandles
{
    public readonly V1Pipeline $pipeline;
    public readonly PersistedBoundaryAuditWriter $tenantScopedAuditWriter;
    public readonly InMemoryBoundaryAuditWriter $sentinelAuditWriter;
    public readonly InMemoryEnvelopeLander $lander;

    public function __construct(
        V1Pipeline $pipeline,
        PersistedBoundaryAuditWriter $tenantScopedAuditWriter,
        InMemoryBoundaryAuditWriter $sentinelAuditWriter,
        InMemoryEnvelopeLander $lander,
    ) {
        if (!($pipeline instanceof V1Pipeline)
            || !($tenantScopedAuditWriter instanceof PersistedBoundaryAuditWriter)
            || !($sentinelAuditWriter instanceof InMemoryBoundaryAuditWriter)
            || !($lander instanceof InMemoryEnvelopeLander)
        ) {
            throw new InvalidArgumentException('malformed_split_handles');
        }
        $this->pipeline                = $pipeline;
        $this->tenantScopedAuditWriter = $tenantScopedAuditWriter;
        $this->sentinelAuditWriter     = $sentinelAuditWriter;
        $this->lander                  = $lander;
    }
}

/**
 * Handles bundle returned by
 * {@see DevPipelineFactory::buildFullyPersisted()}.
 *
 * Exposes the pipeline plus each layered adapter and the sentinel
 * audit sink, so harness/CI consumers can observe tenant-scoped
 * readbacks on every persistence surface independently. The
 * SplitBoundaryAuditWriter itself, the three underlying
 * TenantPartitionedStorage instances, the integrity-key holder, the
 * binder, the verifier, and every boundary verifier are deliberately
 * NOT exposed — the handles are a narrow observation surface for
 * the smoke entrypoint and the harness, not a service locator.
 */
final class FullyPersistedPipelineHandles
{
    public readonly V1Pipeline $pipeline;
    public readonly PersistedBoundaryAuditWriter $tenantScopedAuditWriter;
    public readonly InMemoryBoundaryAuditWriter $sentinelAuditWriter;
    public readonly PersistedEnrollmentBindingStore $enrollmentStore;
    public readonly PersistedEnvelopeLander $lander;

    public function __construct(
        V1Pipeline $pipeline,
        PersistedBoundaryAuditWriter $tenantScopedAuditWriter,
        InMemoryBoundaryAuditWriter $sentinelAuditWriter,
        PersistedEnrollmentBindingStore $enrollmentStore,
        PersistedEnvelopeLander $lander,
    ) {
        if (!($pipeline instanceof V1Pipeline)
            || !($tenantScopedAuditWriter instanceof PersistedBoundaryAuditWriter)
            || !($sentinelAuditWriter instanceof InMemoryBoundaryAuditWriter)
            || !($enrollmentStore instanceof PersistedEnrollmentBindingStore)
            || !($lander instanceof PersistedEnvelopeLander)
        ) {
            throw new InvalidArgumentException('malformed_fully_persisted_handles');
        }
        $this->pipeline                = $pipeline;
        $this->tenantScopedAuditWriter = $tenantScopedAuditWriter;
        $this->sentinelAuditWriter     = $sentinelAuditWriter;
        $this->enrollmentStore         = $enrollmentStore;
        $this->lander                  = $lander;
    }
}

/**
 * Handles bundle returned by
 * {@see DevPipelineFactory::buildOnPostgres()}. Mirrors
 * {@see FullyPersistedPipelineHandles} but with each layered adapter
 * backed by `PostgresTenantPartitionedStorage` instead of
 * `InMemoryTenantPartitionedStorage`. The underlying PDO connections
 * and the three substrate instances are deliberately NOT exposed —
 * the handles are a narrow observation surface, not a service
 * locator.
 */
final class PostgresPipelineHandles
{
    public readonly V1Pipeline $pipeline;
    public readonly PersistedBoundaryAuditWriter $tenantScopedAuditWriter;
    public readonly InMemoryBoundaryAuditWriter $sentinelAuditWriter;
    public readonly PersistedEnrollmentBindingStore $enrollmentStore;
    public readonly PersistedEnvelopeLander $lander;

    public function __construct(
        V1Pipeline $pipeline,
        PersistedBoundaryAuditWriter $tenantScopedAuditWriter,
        InMemoryBoundaryAuditWriter $sentinelAuditWriter,
        PersistedEnrollmentBindingStore $enrollmentStore,
        PersistedEnvelopeLander $lander,
    ) {
        if (!($pipeline instanceof V1Pipeline)
            || !($tenantScopedAuditWriter instanceof PersistedBoundaryAuditWriter)
            || !($sentinelAuditWriter instanceof InMemoryBoundaryAuditWriter)
            || !($enrollmentStore instanceof PersistedEnrollmentBindingStore)
            || !($lander instanceof PersistedEnvelopeLander)
        ) {
            throw new InvalidArgumentException('malformed_postgres_handles');
        }
        $this->pipeline                = $pipeline;
        $this->tenantScopedAuditWriter = $tenantScopedAuditWriter;
        $this->sentinelAuditWriter     = $sentinelAuditWriter;
        $this->enrollmentStore         = $enrollmentStore;
        $this->lander                  = $lander;
    }
}

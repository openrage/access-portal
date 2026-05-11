<?php

declare(strict_types=1);

namespace Throughline\V1\Composition;

use Throughline\V1\Adapter\Audit\InMemoryBoundaryAuditWriter;
use Throughline\V1\Adapter\Audit\PersistedBoundaryAuditWriter;
use Throughline\V1\Adapter\Audit\SplitBoundaryAuditWriter;
use Throughline\V1\Adapter\Enrollment\InMemoryEnrollmentBindingStore;
use Throughline\V1\Adapter\Enrollment\PersistedEnrollmentBindingStore;
use Throughline\V1\Adapter\Handoff\HmacHandoffIntegrityBinder;
use Throughline\V1\Adapter\Handoff\HmacHandoffIntegrityVerifier;
use Throughline\V1\Adapter\Handoff\InMemoryIntegrityKeyHolder;
use Throughline\V1\Adapter\Landing\InMemoryEnvelopeLander;
use Throughline\V1\Adapter\Landing\PersistedEnvelopeLander;
use Throughline\V1\Adapter\Storage\InMemoryTenantPartitionedStorage;
use Throughline\V1\Adapter\Storage\PostgresTenantPartitionedStorage;
use Throughline\V1\Handoff\HandoffProducer;
use Throughline\V1\Handoff\HandoffReceiver;
use Throughline\V1\Ingress\IngressVerifier;
use Throughline\V1\Landing\LandingCoordinator;
use Throughline\V1\Pipeline\V1Pipeline;

/**
 * Dev/test composition root that builds a {@see V1Pipeline} wired to
 * the five in-memory adapters (Steps 35–38). NOT a production
 * composition. NOT consulted by any pilot code. Lives outside any
 * HTTP or transport surface.
 *
 * The factory is straight-line and exception-transparent: any
 * fail-closed throw from an adapter's constructor (e.g.
 * \InvalidArgumentException from the enrollment store or the key
 * holder) propagates untouched.
 */
final class DevPipelineFactory
{
    /**
     * @param array<int, \Throughline\V1\Contract\Enrollment\EnrollmentBinding> $bindings
     * @param array<string, string> $keysByTenant
     */
    public function build(array $bindings, array $keysByTenant): V1Pipeline
    {
        return $this->buildWithRecorders($bindings, $keysByTenant)->pipeline;
    }

    /**
     * @param array<int, \Throughline\V1\Contract\Enrollment\EnrollmentBinding> $bindings
     * @param array<string, string> $keysByTenant
     */
    public function buildWithRecorders(array $bindings, array $keysByTenant): DevPipelineHandles
    {
        $store       = new InMemoryEnrollmentBindingStore($bindings);
        $auditWriter = new InMemoryBoundaryAuditWriter();
        $keys        = new InMemoryIntegrityKeyHolder($keysByTenant);
        $binder      = new HmacHandoffIntegrityBinder($keys);
        $verifier    = new HmacHandoffIntegrityVerifier($keys);
        $lander      = new InMemoryEnvelopeLander();

        $ingressVerifier    = new IngressVerifier($store, $auditWriter);
        $handoffProducer    = new HandoffProducer($binder);
        $handoffReceiver    = new HandoffReceiver($store, $auditWriter, $verifier);
        $landingCoordinator = new LandingCoordinator($lander, $auditWriter);

        $pipeline = new V1Pipeline(
            $ingressVerifier,
            $handoffProducer,
            $handoffReceiver,
            $landingCoordinator,
        );

        return new DevPipelineHandles($pipeline, $auditWriter, $lander);
    }

    /**
     * Build a V1Pipeline wired to a SplitBoundaryAuditWriter that
     * fans tenant-scoped audit to a PersistedBoundaryAuditWriter
     * (backed by InMemoryTenantPartitionedStorage) and sentinel-tagged
     * audit to an InMemoryBoundaryAuditWriter. The same composition
     * is exercised by /v1/Verify/BehavioralChecks.php case SP6 (on a
     * rejection path) and by /v1/Composition/smoke_split.php (on the
     * happy path).
     *
     * @param array<int, \Throughline\V1\Contract\Enrollment\EnrollmentBinding> $bindings
     * @param array<string, string> $keysByTenant
     */
    public function buildWithSplitAudit(array $bindings, array $keysByTenant): SplitAuditPipelineHandles
    {
        // SplitAuditPipelineHandles is declared in the same file as
        // DevPipelineHandles; PSR-4 only autoloads the namespace-
        // matching class, so trigger the file's load explicitly.
        class_exists(DevPipelineHandles::class);

        $store                   = new InMemoryEnrollmentBindingStore($bindings);
        $storage                 = new InMemoryTenantPartitionedStorage();
        $tenantScopedAuditWriter = new PersistedBoundaryAuditWriter($storage);
        $sentinelAuditWriter     = new InMemoryBoundaryAuditWriter();
        $splitWriter             = new SplitBoundaryAuditWriter($tenantScopedAuditWriter, $sentinelAuditWriter);
        $keys                    = new InMemoryIntegrityKeyHolder($keysByTenant);
        $binder                  = new HmacHandoffIntegrityBinder($keys);
        $verifier                = new HmacHandoffIntegrityVerifier($keys);
        $lander                  = new InMemoryEnvelopeLander();

        $ingressVerifier    = new IngressVerifier($store, $splitWriter);
        $handoffProducer    = new HandoffProducer($binder);
        $handoffReceiver    = new HandoffReceiver($store, $splitWriter, $verifier);
        $landingCoordinator = new LandingCoordinator($lander, $splitWriter);

        $pipeline = new V1Pipeline(
            $ingressVerifier,
            $handoffProducer,
            $handoffReceiver,
            $landingCoordinator,
        );

        return new SplitAuditPipelineHandles(
            $pipeline,
            $tenantScopedAuditWriter,
            $sentinelAuditWriter,
            $lander,
        );
    }

    /**
     * Build a V1Pipeline wired to all three layered adapters
     * (PersistedEnrollmentBindingStore, PersistedBoundaryAuditWriter
     * via SplitBoundaryAuditWriter, PersistedEnvelopeLander), each
     * over its own InMemoryTenantPartitionedStorage instance. The
     * substrates are deliberately independent — future persistent
     * substrates may live in different databases per contract. The
     * same composition is exercised by
     * /v1/Composition/smoke_full.php.
     *
     * @param array<int, \Throughline\V1\Contract\Enrollment\EnrollmentBinding> $bindings
     * @param array<string, string> $keysByTenant
     */
    public function buildFullyPersisted(array $bindings, array $keysByTenant): FullyPersistedPipelineHandles
    {
        // FullyPersistedPipelineHandles lives in the same file as
        // DevPipelineHandles; PSR-4 only autoloads the namespace-
        // matching class, so trigger the file's load explicitly.
        class_exists(DevPipelineHandles::class);

        // Derive the authorized-tenant list for the persisted
        // enrollment store from the supplied bindings, deduplicated
        // by TenantScope::$value in first-seen order. Two bindings
        // sharing a tenant collapse to one entry — the asymmetric
        // "one Agent, one tenant" rule is enforced inside the store's
        // constructor, not here.
        $authorizedTenants = [];
        $seenTenantValues  = [];
        foreach ($bindings as $binding) {
            $value = $binding->tenant->value;
            if (!array_key_exists($value, $seenTenantValues)) {
                $seenTenantValues[$value] = true;
                $authorizedTenants[] = $binding->tenant;
            }
        }

        $enrollmentStorage       = new InMemoryTenantPartitionedStorage();
        $store                   = new PersistedEnrollmentBindingStore($enrollmentStorage, $authorizedTenants, $bindings);
        $auditStorage            = new InMemoryTenantPartitionedStorage();
        $tenantScopedAuditWriter = new PersistedBoundaryAuditWriter($auditStorage);
        $sentinelAuditWriter     = new InMemoryBoundaryAuditWriter();
        $splitWriter             = new SplitBoundaryAuditWriter($tenantScopedAuditWriter, $sentinelAuditWriter);
        $keys                    = new InMemoryIntegrityKeyHolder($keysByTenant);
        $binder                  = new HmacHandoffIntegrityBinder($keys);
        $verifier                = new HmacHandoffIntegrityVerifier($keys);
        $landingStorage          = new InMemoryTenantPartitionedStorage();
        $lander                  = new PersistedEnvelopeLander($landingStorage);

        $ingressVerifier    = new IngressVerifier($store, $splitWriter);
        $handoffProducer    = new HandoffProducer($binder);
        $handoffReceiver    = new HandoffReceiver($store, $splitWriter, $verifier);
        $landingCoordinator = new LandingCoordinator($lander, $splitWriter);

        $pipeline = new V1Pipeline(
            $ingressVerifier,
            $handoffProducer,
            $handoffReceiver,
            $landingCoordinator,
        );

        return new FullyPersistedPipelineHandles(
            $pipeline,
            $tenantScopedAuditWriter,
            $sentinelAuditWriter,
            $store,
            $lander,
        );
    }

    /**
     * Build a V1Pipeline wired to the three layered adapters
     * (PersistedEnrollmentBindingStore, PersistedBoundaryAuditWriter
     * via SplitBoundaryAuditWriter, PersistedEnvelopeLander), each
     * over its own `PostgresTenantPartitionedStorage` instance. Each
     * Postgres-backed adapter receives a SEPARATE caller-supplied
     * `\PDO` — the production-correct shape for deployments where
     * audit, enrollment, and landing may live in independent
     * databases or connection pools. Callers MAY pass the same PDO
     * three times when all three live in one Postgres database; the
     * adapters use disjoint schema namespaces (`v1_t_<tenant>`)
     * plus disjoint per-adapter key prefixes inside each tenant's
     * `kv` table, so they never collide.
     *
     * The factory does not connect to Postgres; PDO lifecycle is the
     * caller's concern. Construction failures from any adapter
     * propagate untouched.
     *
     * The same composition is exercised by
     * `/v1/Composition/smoke_postgres.php` under the
     * `V1_VERIFY_PG_DSN` env-var convention established in Step 50.
     *
     * @param array<int, \Throughline\V1\Contract\Enrollment\EnrollmentBinding> $bindings
     * @param array<string, string> $keysByTenant
     */
    public function buildOnPostgres(
        array $bindings,
        array $keysByTenant,
        \PDO $auditPdo,
        \PDO $enrollmentPdo,
        \PDO $landingPdo,
    ): PostgresPipelineHandles {
        // PostgresPipelineHandles lives in the same file as
        // DevPipelineHandles; PSR-4 only autoloads the namespace-
        // matching class, so trigger the file's load explicitly.
        class_exists(DevPipelineHandles::class);

        // Derive the authorized-tenant list for the persisted
        // enrollment store from the supplied bindings, deduplicated
        // by TenantScope::$value in first-seen order — mirrors the
        // shape used by buildFullyPersisted (Step 48).
        $authorizedTenants = [];
        $seenTenantValues  = [];
        foreach ($bindings as $binding) {
            $value = $binding->tenant->value;
            if (!array_key_exists($value, $seenTenantValues)) {
                $seenTenantValues[$value] = true;
                $authorizedTenants[] = $binding->tenant;
            }
        }

        $enrollmentStorage       = new PostgresTenantPartitionedStorage($enrollmentPdo);
        $store                   = new PersistedEnrollmentBindingStore($enrollmentStorage, $authorizedTenants, $bindings);
        $auditStorage            = new PostgresTenantPartitionedStorage($auditPdo);
        $tenantScopedAuditWriter = new PersistedBoundaryAuditWriter($auditStorage);
        $sentinelAuditWriter     = new InMemoryBoundaryAuditWriter();
        $splitWriter             = new SplitBoundaryAuditWriter($tenantScopedAuditWriter, $sentinelAuditWriter);
        $keys                    = new InMemoryIntegrityKeyHolder($keysByTenant);
        $binder                  = new HmacHandoffIntegrityBinder($keys);
        $verifier                = new HmacHandoffIntegrityVerifier($keys);
        $landingStorage          = new PostgresTenantPartitionedStorage($landingPdo);
        $lander                  = new PersistedEnvelopeLander($landingStorage);

        $ingressVerifier    = new IngressVerifier($store, $splitWriter);
        $handoffProducer    = new HandoffProducer($binder);
        $handoffReceiver    = new HandoffReceiver($store, $splitWriter, $verifier);
        $landingCoordinator = new LandingCoordinator($lander, $splitWriter);

        $pipeline = new V1Pipeline(
            $ingressVerifier,
            $handoffProducer,
            $handoffReceiver,
            $landingCoordinator,
        );

        return new PostgresPipelineHandles(
            $pipeline,
            $tenantScopedAuditWriter,
            $sentinelAuditWriter,
            $store,
            $lander,
        );
    }
}

<?php

declare(strict_types=1);

namespace Throughline\V1\Composition;

use Throughline\V1\Adapter\Audit\PersistedBoundaryAuditWriter;
use Throughline\V1\Adapter\Audit\PersistedSentinelBoundaryAuditWriter;
use Throughline\V1\Adapter\Audit\SplitBoundaryAuditWriter;
use Throughline\V1\Adapter\Enrollment\PersistedEnrollmentBindingStore;
use Throughline\V1\Adapter\Handoff\HmacHandoffIntegrityBinder;
use Throughline\V1\Adapter\Handoff\HmacHandoffIntegrityVerifier;
use Throughline\V1\Adapter\Handoff\InMemoryIntegrityKeyHolder;
use Throughline\V1\Adapter\Landing\PersistedEnvelopeLander;
use Throughline\V1\Adapter\Storage\PostgresSentinelAuditStorage;
use Throughline\V1\Adapter\Storage\PostgresTenantPartitionedStorage;
use Throughline\V1\Handoff\HandoffProducer;
use Throughline\V1\Handoff\HandoffReceiver;
use Throughline\V1\Ingress\IngressVerifier;
use Throughline\V1\Landing\LandingCoordinator;
use Throughline\V1\Pipeline\V1Pipeline;

/**
 * Production composition root. Consumes a
 * {@see ProductionPipelineConfig} and returns a wired
 * {@see V1Pipeline}.
 *
 * Mirrors the `buildOnPostgres` shape from
 * {@see DevPipelineFactory} but takes configuration explicitly and
 * exposes ONLY the pipeline — production callers do not need readback
 * handles; observation is a separate concern.
 *
 * Suitable for transport layers and job runners to compose v1 from
 * outside the harness.
 *
 * The production composition uses Postgres (schema-per-tenant) for
 * the three tenant-scoped substrates and a {@see SplitBoundaryAuditWriter}
 * that routes tenant-scoped audit to a {@see PersistedBoundaryAuditWriter}
 * (over `PostgresTenantPartitionedStorage`) and sentinel-tagged audit
 * to a {@see PersistedSentinelBoundaryAuditWriter} (over the flat-table
 * `PostgresSentinelAuditStorage` substrate, on a fourth caller-supplied
 * PDO).
 *
 * The composition root does NOT own PDO lifecycle. The caller owns
 * the PDOs in `$config`; the composition simply wires them into the
 * adapter chain.
 *
 * The composition root performs NO env reads, NO file I/O, NO global
 * lookup, NO logging, NO observation surface. Production
 * observability — tenant-scoped audit readbacks, landing readbacks,
 * metrics — is a SEPARATE concern handled outside this composition.
 *
 * The composition itself is stateless; configuration arrives at
 * `build()` time.
 */
final class ProductionComposition
{
    public function build(ProductionPipelineConfig $config): V1Pipeline
    {
        // Derive the authorized-tenant list for the persisted
        // enrollment store from the supplied bindings, deduplicated
        // by TenantScope::$value in first-seen order. Mirrors the
        // shape used by buildFullyPersisted (Step 48) and
        // buildOnPostgres (Step 52); kept inline by design for
        // symmetry with the dev factory.
        $authorizedTenants = [];
        $seenTenantValues  = [];
        foreach ($config->enrollmentBindings as $binding) {
            $value = $binding->tenant->value;
            if (!array_key_exists($value, $seenTenantValues)) {
                $seenTenantValues[$value] = true;
                $authorizedTenants[] = $binding->tenant;
            }
        }

        $enrollmentStorage       = new PostgresTenantPartitionedStorage($config->enrollmentPdo);
        $store                   = new PersistedEnrollmentBindingStore(
            $enrollmentStorage,
            $authorizedTenants,
            $config->enrollmentBindings,
        );
        $auditStorage            = new PostgresTenantPartitionedStorage($config->auditPdo);
        $tenantScopedAuditWriter = new PersistedBoundaryAuditWriter($auditStorage);
        $sentinelStorage         = new PostgresSentinelAuditStorage($config->sentinelPdo);
        $sentinelAuditWriter     = new PersistedSentinelBoundaryAuditWriter($sentinelStorage);
        $splitWriter             = new SplitBoundaryAuditWriter($tenantScopedAuditWriter, $sentinelAuditWriter);
        $keys                    = new InMemoryIntegrityKeyHolder($config->integrityKeysByTenant);
        $binder                  = new HmacHandoffIntegrityBinder($keys);
        $verifier                = new HmacHandoffIntegrityVerifier($keys);
        $landingStorage          = new PostgresTenantPartitionedStorage($config->landingPdo);
        $lander                  = new PersistedEnvelopeLander($landingStorage);

        $ingressVerifier    = new IngressVerifier($store, $splitWriter);
        $handoffProducer    = new HandoffProducer($binder);
        $handoffReceiver    = new HandoffReceiver($store, $splitWriter, $verifier);
        $landingCoordinator = new LandingCoordinator($lander, $splitWriter);

        return new V1Pipeline(
            $ingressVerifier,
            $handoffProducer,
            $handoffReceiver,
            $landingCoordinator,
        );
    }
}

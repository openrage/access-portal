<?php

declare(strict_types=1);

namespace Throughline\V1\Adapter\Landing;

use DateTimeImmutable;
use DateTimeZone;
use Throughline\V1\Contract\Sdc\Envelope;
use Throughline\V1\Contract\Tenant\TenantScope;
use Throughline\V1\Landing\EnvelopeLander;
use Throughline\V1\Landing\LandedReceipt;
use Throughline\V1\Landing\LandingRejected;
use Throughline\V1\Landing\LandingRequest;

/**
 * Dev/test adapter only. NOT a SaaS-side persistent landing substrate.
 *
 * Tenant scope is a first-class write parameter (per
 * multi-tenancy-foundation.md §4). Landings are partitioned by
 * TenantScope value at insertion; the outer map key is the tenant
 * value string, used only as a map key (the typed comparison still
 * goes through TenantScope::equals where the adapter exposes a typed
 * surface).
 *
 * The single readback `landingsForTenant(TenantScope)` is
 * tenant-scoped by construction — it cannot return landings for any
 * other tenant, and it has no cross-tenant resolution path.
 *
 * Per v1-foundation-scope.md §3, the v1 surface has no cross-tenant
 * query path; this adapter preserves that property at the readback.
 *
 * Per v1-foundation-scope.md §1, connector-agent-charter.md §3, and
 * governance-model.md, the adapter performs NO normalization, NO
 * domain-record construction, NO reconciliation, NO identity
 * reasoning, NO payload mutation. The landed content is the envelope
 * as received.
 */
final class InMemoryEnvelopeLander implements EnvelopeLander
{
    /** @var array<string, list<object{receipt: LandedReceipt, envelope: Envelope}>> */
    private array $landings = [];

    public function land(LandingRequest $request): LandedReceipt
    {
        if (!($request->tenant instanceof TenantScope)) {
            throw new LandingRejected('malformed_landing_request');
        }

        $landedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $receipt  = new LandedReceipt(
            tenant: $request->tenant,
            envelopeId: $request->envelope->envelopeId,
            landedAt: $landedAt,
        );

        $key = $request->tenant->value;
        if (!array_key_exists($key, $this->landings)) {
            $this->landings[$key] = [];
        }
        $this->landings[$key][] = new class($receipt, $request->envelope) {
            public function __construct(
                public readonly LandedReceipt $receipt,
                public readonly Envelope $envelope,
            ) {}
        };

        return $receipt;
    }

    /**
     * Tenant-scoped harness/CI readback. NOT a production read path
     * — never consulted by V1Pipeline, LandingCoordinator, or any
     * other v1 component.
     *
     * @return list<object{receipt: LandedReceipt, envelope: Envelope}>
     *         per-landing entries for the given tenant in insertion
     *         order, or an empty list.
     */
    public function landingsForTenant(TenantScope $tenant): array
    {
        $key = $tenant->value;
        return $this->landings[$key] ?? [];
    }
}

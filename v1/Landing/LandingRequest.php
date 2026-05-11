<?php

declare(strict_types=1);

namespace Throughline\V1\Landing;

use Throughline\V1\Audit\BoundaryAuditVocabulary;
use Throughline\V1\Contract\Sdc\Envelope;
use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * The unit of work crossing the v1 landing boundary.
 *
 * Carries the server-asserted tenant (taken from the upstream
 * {@see \Throughline\V1\Handoff\AcceptedHandoff}, NEVER from the
 * envelope's claim, NEVER the no-tenant sentinel), the authenticated
 * Agent identity, the principal class (Agent literal only), and the
 * Envelope.
 *
 * Per multi-tenancy-foundation.md §1 and §4, the tenant reference is
 * the FIRST-CLASS PARAMETER of landing — consumed at write by the
 * {@see EnvelopeLander} implementation as the scope into which (and
 * only into which) the envelope is persisted, never inferred from
 * envelope content.
 *
 * Construction fail-closes; on success the request is immutable. No
 * setters, no serialization, no I/O. No payload mutation, no
 * normalization, no extraction of envelope content into top-level
 * fields. Identity resolution, governance, reconciliation, and
 * writeback are all foreclosed by this contract
 * (connector-agent-charter.md §3; product-boundaries.md).
 */
final class LandingRequest
{
    /**
     * Server-asserted tenant scope — the first-class write-time
     * parameter for landing, never inferred from envelope content.
     */
    public readonly TenantScope $tenant;
    public readonly string $authenticatedPrincipalIdentity;
    public readonly string $principalClass;
    public readonly Envelope $envelope;

    public function __construct(
        TenantScope $tenant,
        string $authenticatedPrincipalIdentity,
        string $principalClass,
        Envelope $envelope,
    ) {
        // Landing without a server-asserted tenant must not exist; the
        // audit-only sentinel is forbidden here by construction. The
        // sentinel is still a `string` constant — compare via `->value`.
        if ($tenant->value === BoundaryAuditVocabulary::NO_TENANT_CONTEXT) {
            throw new LandingRejected(LandingRejected::REASON_TENANT_IS_SENTINEL);
        }

        $trimmedPrincipal = trim($authenticatedPrincipalIdentity);
        if ($trimmedPrincipal === '' || $trimmedPrincipal !== $authenticatedPrincipalIdentity) {
            throw new LandingRejected(LandingRejected::REASON_EMPTY_FIELD);
        }

        if ($principalClass !== Envelope::PRINCIPAL_CLASS_AGENT) {
            throw new LandingRejected(LandingRejected::REASON_PRINCIPAL_CLASS_NOT_AGENT);
        }

        $this->tenant                         = $tenant;
        $this->authenticatedPrincipalIdentity = $authenticatedPrincipalIdentity;
        $this->principalClass                 = $principalClass;
        $this->envelope                       = $envelope;
    }
}

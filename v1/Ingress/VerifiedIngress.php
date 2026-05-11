<?php

declare(strict_types=1);

namespace Throughline\V1\Ingress;

use Throughline\V1\Contract\Sdc\Envelope;
use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * The artifact produced by a successful v1 ingress verification.
 *
 * Carries:
 *   - the server-asserted tenant reference, taken from the resolved
 *     EnrollmentBinding (NEVER from the envelope's tenant claim);
 *   - the authenticated Agent identity established at an earlier
 *     boundary;
 *   - the Envelope itself, unaltered.
 *
 * This object is the only artifact downstream v1 boundaries (internal
 * handoff, landing — later steps) may consume to represent "tenant
 * scope is server-asserted and bound to this principal," per
 * auth-mechanisms.md §3.2 and §3.3 and security-charter.md §2.4.
 *
 * Construction fail-closes on any missing/empty/wrong-type input with
 * IngressRejected('malformed_verified_ingress'). No setters, no
 * serialization, no I/O.
 */
final class VerifiedIngress
{
    /**
     * SERVER-ASSERTED tenant scope carried forward from ingress —
     * the binding's tenant, never the envelope's claim.
     */
    public readonly TenantScope $tenant;
    public readonly string $authenticatedAgentIdentity;
    public readonly Envelope $envelope;

    public function __construct(
        TenantScope $tenant,
        string $authenticatedAgentIdentity,
        Envelope $envelope,
    ) {
        // Tenant-scope validation lives on TenantScope's constructor;
        // the type-system shape here proves it has already happened.

        $trimmedAgent = trim($authenticatedAgentIdentity);
        if ($trimmedAgent === '' || $trimmedAgent !== $authenticatedAgentIdentity) {
            throw new IngressRejected(IngressRejected::REASON_MALFORMED_VERIFIED_INGRESS);
        }

        $this->tenant                     = $tenant;
        $this->authenticatedAgentIdentity = $authenticatedAgentIdentity;
        $this->envelope                   = $envelope;
    }
}

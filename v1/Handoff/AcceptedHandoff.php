<?php

declare(strict_types=1);

namespace Throughline\V1\Handoff;

use Throughline\V1\Contract\Sdc\Envelope;
use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * The result of a successful v1 ingress→landing handoff receipt.
 *
 * Carries:
 *   - the server-asserted tenant reference, taken from the
 *     {@see \Throughline\V1\Contract\Enrollment\EnrollmentBinding}
 *     resolved at receipt (NEVER from the parcel's carried tenant
 *     value);
 *   - the authenticated Agent identity established at the upstream
 *     identity boundary;
 *   - the Envelope, unaltered.
 *
 * This object is the only artifact a future v1 landing component may
 * consume to represent "tenant scope is server-asserted, bound to
 * this principal, and re-asserted at this internal boundary," per
 * auth-mechanisms.md §3.3 and security-charter.md §2.4.
 *
 * Construction fail-closes on any missing/empty/wrong-type input with
 * HandoffRejected('malformed_accepted_handoff'). No setters, no
 * serialization, no I/O.
 */
final class AcceptedHandoff
{
    /**
     * SERVER-ASSERTED tenant scope, re-resolved at receipt by
     * HandoffReceiver — the only value LandingCoordinator may
     * consume as authority for the landing boundary.
     */
    public readonly TenantScope $tenant;
    public readonly string $authenticatedPrincipalIdentity;
    public readonly Envelope $envelope;

    public function __construct(
        TenantScope $tenant,
        string $authenticatedPrincipalIdentity,
        Envelope $envelope,
    ) {
        // Tenant-scope validation lives on TenantScope's constructor;
        // the type-system shape here proves it has already happened.

        $trimmedPrincipal = trim($authenticatedPrincipalIdentity);
        if ($trimmedPrincipal === '' || $trimmedPrincipal !== $authenticatedPrincipalIdentity) {
            throw new HandoffRejected(HandoffRejected::REASON_MALFORMED_ACCEPTED_HANDOFF);
        }

        $this->tenant                         = $tenant;
        $this->authenticatedPrincipalIdentity = $authenticatedPrincipalIdentity;
        $this->envelope                       = $envelope;
    }
}

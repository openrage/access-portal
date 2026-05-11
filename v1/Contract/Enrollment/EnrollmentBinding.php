<?php

declare(strict_types=1);

namespace Throughline\V1\Contract\Enrollment;

use Throughline\V1\Contract\Sdc\Envelope;
use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * Server-asserted binding of an authenticated Agent identity to exactly
 * one tenant — the artifact every v1 ingress consults to re-verify an
 * envelope's tenant claim against SaaS-held records, per
 * auth-charter.md §3, §4; auth-mechanisms.md §3.2; and
 * connector-agent-charter.md §6.
 *
 * This value REPRESENTS a binding the SaaS has already asserted. It
 * does not resolve a binding from any input — see
 * {@see EnrollmentBindingStore} for the resolution surface.
 *
 * The principal class accepts only the same Agent literal that
 * {@see Envelope} uses, so a later verifier can compare the bound
 * class to the envelope's class by constant identity rather than by
 * string parsing.
 *
 * Construction fail-closes; on success the artifact is immutable.
 * There are no setters, no serialization, no I/O, no tenant
 * resolution from inputs.
 */
final class EnrollmentBinding
{
    public readonly string $agentIdentity;
    /**
     * SERVER-ASSERTED tenant scope — the only tenant reference
     * downstream v1 boundaries may consume as authority.
     */
    public readonly TenantScope $tenant;
    public readonly string $principalClass;

    public function __construct(
        string $agentIdentity,
        TenantScope $tenant,
        string $principalClass,
    ) {
        $trimmedAgent = trim($agentIdentity);
        if ($trimmedAgent === '' || $trimmedAgent !== $agentIdentity) {
            throw new EnrollmentBindingNotFound(EnrollmentBindingNotFound::REASON_EMPTY_FIELD);
        }

        // Tenant-scope validation lives on TenantScope's constructor;
        // the type-system shape here proves it has already happened.

        if ($principalClass !== Envelope::PRINCIPAL_CLASS_AGENT) {
            throw new EnrollmentBindingNotFound(EnrollmentBindingNotFound::REASON_PRINCIPAL_CLASS_MISMATCH);
        }

        $this->agentIdentity  = $agentIdentity;
        $this->tenant         = $tenant;
        $this->principalClass = $principalClass;
    }
}

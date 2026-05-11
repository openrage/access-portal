<?php

declare(strict_types=1);

namespace Throughline\V1\Contract\Tenant;

/**
 * A tenant CLAIM authored by an Agent.
 *
 * This value type carries what an Agent says about which tenant an
 * observation belongs to. It is NEVER authority. Per
 * auth-charter.md §4 and auth-mechanisms.md §3.2, the SaaS
 * re-verifies the claim at ingress against an
 * {@see \Throughline\V1\Contract\Enrollment\EnrollmentBinding};
 * downstream v1 components that need authority consume
 * {@see TenantScope}, not TenantClaim.
 *
 * Carrying the claim through the type system (rather than as a bare
 * string) lets a reviewer verify by inspection that no downstream
 * code path consumes a TenantClaim as authority — the two types are
 * deliberately incomparable through this class's public surface.
 *
 * Construction fail-closes; the value is immutable. No `__toString`,
 * no `jsonSerialize`, no setter, no factory that takes any other
 * tenant-reference type. Whitespace is rejected, not trimmed — the
 * envelope's claim must be exactly what the Agent authored.
 */
final class TenantClaim
{
    public readonly string $value;

    public function __construct(string $value)
    {
        if ($value === '') {
            throw new InvalidTenantReference('empty_tenant_claim');
        }
        if (trim($value) !== $value) {
            throw new InvalidTenantReference('whitespace_tenant_claim');
        }
        $this->value = $value;
    }

    public function equals(TenantClaim $other): bool
    {
        return $this->value === $other->value;
    }
}

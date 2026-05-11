<?php

declare(strict_types=1);

namespace Throughline\V1\Contract\Tenant;

/**
 * A SERVER-ASSERTED tenant scope.
 *
 * This value type represents the tenant scope the SaaS has resolved
 * against its own enrollment records (or, in the future, against
 * other server-side authorities defined under `/v1/Contract/`). It
 * is the ONLY tenant reference downstream v1 boundaries may consume
 * as authority — per auth-mechanisms.md §3, §3.2, §3.3, and
 * multi-tenancy-foundation.md §1 and §3, server-asserted scope is
 * the authoritative answer to "this principal, in this tenant".
 *
 * TenantScope MUST NEVER be constructed from a {@see TenantClaim}'s
 * value directly. It is produced by
 * {@see \Throughline\V1\Contract\Enrollment\EnrollmentBindingStore}
 * (or another future server-side authority). This class
 * deliberately exposes no factory that accepts a TenantClaim, and
 * no cross-type equality with TenantClaim — the two types are
 * incomparable through the public surface so a reviewer can verify
 * by inspection that a TenantClaim has not been silently promoted
 * to a TenantScope at any call site.
 *
 * Construction fail-closes; the value is immutable. No `__toString`,
 * no `jsonSerialize`, no setter, no factory that takes any other
 * tenant-reference type.
 */
final class TenantScope
{
    public readonly string $value;

    public function __construct(string $value)
    {
        if ($value === '') {
            throw new InvalidTenantReference('empty_tenant_scope');
        }
        if (trim($value) !== $value) {
            throw new InvalidTenantReference('whitespace_tenant_scope');
        }
        $this->value = $value;
    }

    public function equals(TenantScope $other): bool
    {
        return $this->value === $other->value;
    }
}

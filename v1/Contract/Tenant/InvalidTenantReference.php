<?php

declare(strict_types=1);

namespace Throughline\V1\Contract\Tenant;

use RuntimeException;

/**
 * Fail-closed rejection raised by {@see TenantClaim} or
 * {@see TenantScope} construction when the input is malformed.
 *
 * Carries only a short machine-readable reason code, passed through
 * to {@see RuntimeException}'s message. Carries no payload, no
 * tenant value, no source data — by design, so a rejection cannot
 * leak the content it failed to carry safely.
 */
final class InvalidTenantReference extends RuntimeException
{
    public function __construct(string $reasonCode)
    {
        parent::__construct($reasonCode);
    }
}

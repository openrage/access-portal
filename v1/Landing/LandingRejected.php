<?php

declare(strict_types=1);

namespace Throughline\V1\Landing;

use RuntimeException;

/**
 * Fail-closed rejection raised at the v1 landing boundary — at
 * LandingRequest construction, at LandedReceipt construction, or by
 * a future EnvelopeLander implementation on storage failure,
 * tenant-scope ambiguity, cross-tenant resolution, or any attempt to
 * land into a scope other than the request's tenant.
 *
 * Carries only a short machine-readable reason code. Carries no
 * payload, no tenant value, no agent identity, no envelope content,
 * and nothing in the exception message that distinguishes which side
 * of the boundary failed beyond the code itself — fail-closed without
 * leaking, per security-charter.md §3.3, §5.
 */
final class LandingRejected extends RuntimeException
{
    public const REASON_EMPTY_FIELD                = 'empty_field';
    public const REASON_PRINCIPAL_CLASS_NOT_AGENT  = 'principal_class_not_agent';
    public const REASON_TENANT_IS_SENTINEL         = 'tenant_is_sentinel';
    public const REASON_MALFORMED_LANDED_RECEIPT   = 'malformed_landed_receipt';

    private string $reasonCode;

    public function __construct(string $reasonCode)
    {
        $this->reasonCode = $reasonCode;
        parent::__construct('V1 landing rejected at boundary.');
    }

    public function reasonCode(): string
    {
        return $this->reasonCode;
    }
}

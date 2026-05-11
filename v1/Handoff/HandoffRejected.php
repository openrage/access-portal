<?php

declare(strict_types=1);

namespace Throughline\V1\Handoff;

use RuntimeException;

/**
 * Fail-closed rejection raised at the v1 ingress→landing internal
 * handoff boundary — at parcel construction, at receiver re-assertion,
 * or at AcceptedHandoff construction.
 *
 * Carries only a short machine-readable reason code. Carries no
 * payload, no tenant value, no agent identity, no envelope content,
 * and nothing in the exception message that distinguishes which side
 * of the boundary failed beyond the code itself — fail-closed without
 * leaking, per auth-mechanisms.md §3.3 and security-charter.md §2.4,
 * §3.3.
 */
final class HandoffRejected extends RuntimeException
{
    public const REASON_MISSING_FIELD                       = 'missing_field';
    public const REASON_WRONG_TYPE                          = 'wrong_type';
    public const REASON_EMPTY_FIELD                         = 'empty_field';
    public const REASON_PRINCIPAL_CLASS_NOT_AGENT           = 'principal_class_not_agent';
    public const REASON_TENANT_IS_SENTINEL                  = 'tenant_is_sentinel';
    public const REASON_ENROLLMENT_NOT_FOUND_ON_RECEIPT     = 'enrollment_not_found_on_receipt';
    public const REASON_PRINCIPAL_CLASS_MISMATCH_ON_RECEIPT = 'principal_class_mismatch_on_receipt';
    public const REASON_TENANT_BINDING_MISMATCH_ON_RECEIPT  = 'tenant_binding_mismatch_on_receipt';
    public const REASON_MALFORMED_ACCEPTED_HANDOFF          = 'malformed_accepted_handoff';

    private string $reasonCode;

    public function __construct(string $reasonCode)
    {
        $this->reasonCode = $reasonCode;
        parent::__construct('V1 handoff rejected at boundary.');
    }

    public function reasonCode(): string
    {
        return $this->reasonCode;
    }
}

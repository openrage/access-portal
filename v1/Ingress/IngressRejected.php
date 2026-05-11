<?php

declare(strict_types=1);

namespace Throughline\V1\Ingress;

use RuntimeException;

/**
 * Fail-closed rejection raised by the v1 ingress verifier.
 *
 * Carries only a short machine-readable reason code. Carries no payload
 * content, no tenant value, no agent identifier, no envelope content,
 * and nothing in the exception message that distinguishes which side of
 * the SaaS ↔ Agent boundary failed beyond the code itself —
 * fail-closed without leaking, per auth-mechanisms.md §5 and
 * security-charter.md §3.3, §5.
 */
final class IngressRejected extends RuntimeException
{
    public const REASON_UNAUTHENTICATED_AGENT      = 'unauthenticated_agent';
    public const REASON_ENROLLMENT_NOT_FOUND       = 'enrollment_not_found';
    public const REASON_PRINCIPAL_CLASS_MISMATCH   = 'principal_class_mismatch';
    public const REASON_TENANT_BINDING_MISMATCH    = 'tenant_binding_mismatch';
    public const REASON_MALFORMED_VERIFIED_INGRESS = 'malformed_verified_ingress';

    private string $reasonCode;

    public function __construct(string $reasonCode)
    {
        $this->reasonCode = $reasonCode;
        parent::__construct('V1 ingress rejected at verifier.');
    }

    public function reasonCode(): string
    {
        return $this->reasonCode;
    }
}

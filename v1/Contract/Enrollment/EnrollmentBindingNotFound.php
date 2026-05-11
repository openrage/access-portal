<?php

declare(strict_types=1);

namespace Throughline\V1\Contract\Enrollment;

use RuntimeException;

/**
 * Fail-closed rejection raised when an EnrollmentBinding cannot be
 * established or resolved.
 *
 * Carries only a short machine-readable reason code. Carries no agent
 * identifier, no tenant value, no envelope content, and nothing in the
 * exception message that would disclose which side of the SaaS ↔ Agent
 * boundary the lookup or construction failed on — fail-closed without
 * leaking, per auth-mechanisms.md §5 and security-charter.md §3.3.
 */
final class EnrollmentBindingNotFound extends RuntimeException
{
    public const REASON_MISSING_FIELD            = 'MISSING_FIELD';
    public const REASON_WRONG_TYPE               = 'WRONG_TYPE';
    public const REASON_EMPTY_FIELD              = 'EMPTY_FIELD';
    public const REASON_PRINCIPAL_CLASS_MISMATCH = 'PRINCIPAL_CLASS_MISMATCH';
    public const REASON_NO_BINDING               = 'NO_BINDING';
    public const REASON_AMBIGUOUS_BINDING        = 'AMBIGUOUS_BINDING';
    public const REASON_SUSPENDED                = 'SUSPENDED';
    public const REASON_REVOKED                  = 'REVOKED';
    public const REASON_UNRESOLVABLE             = 'UNRESOLVABLE';

    private string $reasonCode;

    public function __construct(string $reasonCode)
    {
        $this->reasonCode = $reasonCode;
        parent::__construct('Enrollment binding not resolved.');
    }

    public function reasonCode(): string
    {
        return $this->reasonCode;
    }
}

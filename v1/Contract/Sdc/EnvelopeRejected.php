<?php

declare(strict_types=1);

namespace Throughline\V1\Contract\Sdc;

use RuntimeException;

/**
 * Fail-closed rejection raised during SDC v1 envelope construction.
 *
 * Carries only a short machine-readable reason code. Carries no field
 * values, no source data, and no payload content — by design, so that
 * a rejection cannot leak the very content the envelope failed to
 * carry safely.
 */
final class EnvelopeRejected extends RuntimeException
{
    public const REASON_MISSING_FIELD              = 'MISSING_FIELD';
    public const REASON_WRONG_TYPE                 = 'WRONG_TYPE';
    public const REASON_EMPTY_FIELD                = 'EMPTY_FIELD';
    public const REASON_UNSUPPORTED_CONTRACT_VERSION = 'UNSUPPORTED_CONTRACT_VERSION';
    public const REASON_UNSUPPORTED_PRINCIPAL_CLASS  = 'UNSUPPORTED_PRINCIPAL_CLASS';
    public const REASON_MALFORMED_ENVELOPE_ID      = 'MALFORMED_ENVELOPE_ID';
    public const REASON_MALFORMED_SOURCE_TYPE      = 'MALFORMED_SOURCE_TYPE';
    public const REASON_MALFORMED_TENANT_CLAIM     = 'MALFORMED_TENANT_CLAIM';
    public const REASON_MALFORMED_PRODUCED_AT      = 'MALFORMED_PRODUCED_AT';
    public const REASON_MALFORMED_PAYLOAD          = 'MALFORMED_PAYLOAD';

    private string $reasonCode;

    public function __construct(string $reasonCode)
    {
        $this->reasonCode = $reasonCode;
        parent::__construct('SDC v1 envelope rejected at construction.');
    }

    public function reasonCode(): string
    {
        return $this->reasonCode;
    }
}

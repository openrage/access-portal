<?php

declare(strict_types=1);

namespace App\Ingress;

use RuntimeException;
use Throwable;

final class AgentAuthenticationException extends RuntimeException
{
    public const REASON_MISSING_CERT = 'missing_cert';
    public const REASON_INVALID_CERT = 'invalid_cert';
    public const REASON_UNKNOWN_FINGERPRINT = 'unknown_fingerprint';
    public const REASON_REVOKED = 'revoked';
    public const REASON_EXPIRED = 'expired';
    public const REASON_AGENT_ID_MISMATCH = 'agent_id_mismatch';
    public const REASON_VERIFY_FAILED = 'verify_failed';

    public function __construct(
        public readonly string $reason,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}

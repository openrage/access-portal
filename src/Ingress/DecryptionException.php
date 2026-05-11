<?php

declare(strict_types=1);

namespace App\Ingress;

use RuntimeException;
use Throwable;

final class DecryptionException extends RuntimeException
{
    public const REASON_MISSING_WRAPPED_KEY = 'missing_wrapped_key';
    public const REASON_KEY_UNWRAP_FAILED = 'key_unwrap_failed';
    public const REASON_TENANT_KEY_MISMATCH = 'tenant_key_mismatch';
    public const REASON_MAC_FAILURE = 'mac_failure';
    public const REASON_TENANT_BINDING = 'tenant_binding_violation';

    public function __construct(
        public readonly string $reason,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}

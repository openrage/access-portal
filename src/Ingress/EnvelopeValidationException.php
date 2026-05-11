<?php

declare(strict_types=1);

namespace App\Ingress;

use RuntimeException;
use Throwable;

final class EnvelopeValidationException extends RuntimeException
{
    public const REASON_MALFORMED_JSON = 'malformed_json';
    public const REASON_SCHEMA_VIOLATION = 'schema_violation';
    public const REASON_UNSUPPORTED_VERSION = 'unsupported_version';
    public const REASON_PAYLOAD_HASH_MISMATCH = 'payload_hash_mismatch';
    public const REASON_RECORD_COUNT_MISMATCH = 'record_count_mismatch';

    /**
     * @param list<string> $fieldErrors
     */
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly array $fieldErrors = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}

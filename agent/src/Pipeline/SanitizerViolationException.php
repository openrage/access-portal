<?php

declare(strict_types=1);

namespace Agent\Pipeline;

use RuntimeException;

final class SanitizerViolationException extends RuntimeException
{
    public function __construct(
        public readonly string $violatingKey,
        public readonly string $reason,
    ) {
        parent::__construct(sprintf('Sanitizer violation on key "%s": %s', $violatingKey, $reason));
    }
}

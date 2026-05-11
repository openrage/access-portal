<?php

declare(strict_types=1);

namespace Agent\Sources;

use DateTimeImmutable;

final class RawRecord
{
    /**
     * @param array<string, mixed> $nativeAttributes
     */
    public function __construct(
        public readonly string $externalId,
        public readonly array $nativeAttributes,
        public readonly DateTimeImmutable $capturedAt,
    ) {
    }
}

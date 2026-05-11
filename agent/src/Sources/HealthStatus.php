<?php

declare(strict_types=1);

namespace Agent\Sources;

use DateTimeImmutable;

final class HealthStatus
{
    public const OK = 'ok';
    public const DEGRADED = 'degraded';
    public const UNREACHABLE = 'unreachable';

    public function __construct(
        public readonly string $state,
        public readonly string $message,
        public readonly DateTimeImmutable $checkedAt,
    ) {
    }
}

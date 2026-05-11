<?php

declare(strict_types=1);

namespace App\Ingress;

use DateTimeImmutable;

final class AuthenticatedAgent
{
    public function __construct(
        public readonly string $agentId,
        public readonly string $tenantId,
        public readonly DateTimeImmutable $enrolledAt,
        public readonly ?DateTimeImmutable $lastSeenAt,
        public readonly string $certFingerprint,
        public readonly string $kmsKeyId,
    ) {
    }
}

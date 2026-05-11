<?php

declare(strict_types=1);

namespace App\Ingress\Enrollment;

use DateTimeImmutable;

final class IssuedCertificate
{
    public function __construct(
        public readonly string $clientCertPem,
        public readonly string $clientKeyPem,
        public readonly string $certFingerprint,
        public readonly DateTimeImmutable $notAfter,
    ) {
    }
}

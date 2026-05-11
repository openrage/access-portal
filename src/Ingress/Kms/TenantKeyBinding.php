<?php

declare(strict_types=1);

namespace App\Ingress\Kms;

final class TenantKeyBinding
{
    public function __construct(
        public readonly string $kmsKeyId,
        public readonly string $wrappingPublicKeyPem,
    ) {
    }
}

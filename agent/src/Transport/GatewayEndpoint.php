<?php

declare(strict_types=1);

namespace Agent\Transport;

final class GatewayEndpoint
{
    public function __construct(
        public readonly string $url,
        public readonly string $clientCertPath,
        public readonly string $clientKeyPath,
        public readonly ?string $caBundlePath,
        public readonly string $tenantKeyId,
        public readonly string $tenantWrappingPublicKeyPath,
    ) {
    }
}

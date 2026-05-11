<?php

declare(strict_types=1);

namespace Agent\Vault;

final class ResolvedCredential
{
    public function __construct(
        public readonly string $username,
        public readonly string $secret,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace Agent\Transport;

use DateTimeImmutable;

final class SendReceipt
{
    public function __construct(
        public readonly string $gatewayAckId,
        public readonly DateTimeImmutable $acceptedAt,
    ) {
    }
}

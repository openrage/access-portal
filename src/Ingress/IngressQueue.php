<?php

declare(strict_types=1);

namespace App\Ingress;

interface IngressQueue
{
    /**
     * Persist a decrypted payload for asynchronous downstream processing.
     * Returns the gateway-issued ack id (becomes the message id surfaced to
     * the Agent in the 202 response).
     */
    public function enqueue(string $tenantId, DecryptedPayload $payload): string;
}

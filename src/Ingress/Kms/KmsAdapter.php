<?php

declare(strict_types=1);

namespace App\Ingress\Kms;

interface KmsAdapter
{
    /**
     * Unwrap an enrollment-time wrapped data key under the tenant's master key.
     *
     * Implementations MUST NOT log the wrapped or unwrapped key material.
     * Callers MUST zeroize the returned bytes immediately after use.
     *
     * @return string Raw 32-byte data key (binary).
     */
    public function unwrapDataKey(string $tenantId, string $wrappedKey): string;

    /**
     * Generate a new wrapped data key bound to the tenant's master key, used at
     * enrollment time. Returns the wrapped form (opaque string) suitable for
     * persisting to agent_registrations.wrapped_data_key.
     */
    public function generateWrappedDataKey(string $tenantId): WrappedDataKey;
}

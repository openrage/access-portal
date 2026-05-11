<?php

declare(strict_types=1);

namespace App\Ingress\Kms;

use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Azure Key Vault adapter (scaffold).
 *
 * Production wiring uses Azure Key Vault REST API (or microsoft/azure-sdk)
 * with the unwrapKey / wrapKey operations against an RSA-OAEP-256 key
 * stored under the tenant's vault.
 */
final class AzureKeyVaultAdapter implements KmsAdapter
{
    public function __construct(
        private readonly object $vaultClient,
        private readonly LoggerInterface $logger,
        private readonly TenantKeyBindingResolver $bindingResolver,
    ) {
    }

    public function unwrapDataKey(string $tenantId, string $wrappedKey): string
    {
        $binding = $this->bindingResolver->resolve($tenantId);

        try {
            $result = $this->vaultClient->unwrapKey(
                vaultKeyId: $binding->kmsKeyId,
                algorithm: 'RSA-OAEP-256',
                value: $wrappedKey,
            );
        } catch (\Throwable $e) {
            throw new RuntimeException('Azure Key Vault unwrap failed.', 0, $e);
        }

        $plaintext = (string) ($result->value ?? '');
        if ($plaintext === '') {
            throw new RuntimeException('Azure Key Vault returned empty plaintext.');
        }

        return $plaintext;
    }

    public function generateWrappedDataKey(string $tenantId): WrappedDataKey
    {
        $binding = $this->bindingResolver->resolve($tenantId);

        $rawDek = random_bytes(32);

        try {
            $result = $this->vaultClient->wrapKey(
                vaultKeyId: $binding->kmsKeyId,
                algorithm: 'RSA-OAEP-256',
                value: $rawDek,
            );
        } catch (\Throwable $e) {
            throw new RuntimeException('Azure Key Vault wrap failed.', 0, $e);
        } finally {
            if (function_exists('sodium_memzero')) {
                sodium_memzero($rawDek);
            }
        }

        return new WrappedDataKey(
            kmsKeyId: $binding->kmsKeyId,
            wrappedKey: (string) ($result->value ?? ''),
            wrappingPublicKeyPem: $binding->wrappingPublicKeyPem,
        );
    }
}

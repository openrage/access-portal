<?php

declare(strict_types=1);

namespace App\Ingress\Kms;

use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * AWS KMS adapter (scaffold).
 *
 * Production wiring uses aws/aws-sdk-php's KmsClient::decrypt and
 * generateDataKey. The tenant master key id is stored per-tenant in a
 * tenant_kms_bindings table populated at provisioning time.
 */
final class AwsKmsAdapter implements KmsAdapter
{
    public function __construct(
        private readonly object $kmsClient,
        private readonly LoggerInterface $logger,
        private readonly TenantKeyBindingResolver $bindingResolver,
    ) {
    }

    public function unwrapDataKey(string $tenantId, string $wrappedKey): string
    {
        $binding = $this->bindingResolver->resolve($tenantId);

        try {
            $result = $this->kmsClient->decrypt([
                'CiphertextBlob' => $wrappedKey,
                'KeyId' => $binding->kmsKeyId,
                'EncryptionContext' => ['tenant_id' => $tenantId],
            ]);
        } catch (\Throwable $e) {
            throw new RuntimeException('AWS KMS decrypt failed.', 0, $e);
        }

        $plaintext = (string) ($result['Plaintext'] ?? '');
        if ($plaintext === '') {
            throw new RuntimeException('AWS KMS returned empty plaintext.');
        }

        return $plaintext;
    }

    public function generateWrappedDataKey(string $tenantId): WrappedDataKey
    {
        $binding = $this->bindingResolver->resolve($tenantId);

        try {
            $result = $this->kmsClient->generateDataKeyWithoutPlaintext([
                'KeyId' => $binding->kmsKeyId,
                'KeySpec' => 'AES_256',
                'EncryptionContext' => ['tenant_id' => $tenantId],
            ]);
        } catch (\Throwable $e) {
            throw new RuntimeException('AWS KMS generateDataKeyWithoutPlaintext failed.', 0, $e);
        }

        return new WrappedDataKey(
            kmsKeyId: $binding->kmsKeyId,
            wrappedKey: (string) ($result['CiphertextBlob'] ?? ''),
            wrappingPublicKeyPem: $binding->wrappingPublicKeyPem,
        );
    }
}

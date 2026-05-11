<?php

declare(strict_types=1);

namespace App\Ingress\Kms;

use RuntimeException;

/**
 * !!! DEV ONLY !!!
 *
 * Local KMS substitute for non-production environments. Wraps DEKs with a
 * single AES-256-GCM master key held in process memory. MUST NOT be wired
 * up in any environment that holds real customer data.
 *
 * Selecting this adapter in production is a hardening violation; the
 * constructor refuses to instantiate when APP_ENV resolves to a value
 * other than "local" or "dev" or "test".
 */
final class LocalDevKmsAdapter implements KmsAdapter
{
    private const ALLOWED_ENVS = ['local', 'dev', 'test', 'ci'];

    public function __construct(
        private readonly string $devMasterKey,
        string $appEnv,
        private readonly TenantKeyBindingResolver $bindingResolver,
    ) {
        if (!in_array(strtolower($appEnv), self::ALLOWED_ENVS, true)) {
            throw new RuntimeException(
                'LocalDevKmsAdapter is dev-only and refuses to start in environment: ' . $appEnv
            );
        }

        if (strlen($this->devMasterKey) !== 32) {
            throw new RuntimeException('LocalDevKmsAdapter master key must be exactly 32 bytes.');
        }
    }

    public function unwrapDataKey(string $tenantId, string $wrappedKey): string
    {
        $blob = base64_decode($wrappedKey, true);
        if ($blob === false || strlen($blob) < 12 + 16 + 1) {
            throw new RuntimeException('Wrapped key blob malformed.');
        }

        $iv = substr($blob, 0, 12);
        $tag = substr($blob, 12, 16);
        $ct = substr($blob, 28);

        $aad = 'tenant:' . $tenantId;

        $plaintext = openssl_decrypt($ct, 'aes-256-gcm', $this->devMasterKey, OPENSSL_RAW_DATA, $iv, $tag, $aad);
        if ($plaintext === false) {
            throw new RuntimeException('LocalDevKmsAdapter unwrap failed (GCM verify).');
        }

        return $plaintext;
    }

    public function generateWrappedDataKey(string $tenantId): WrappedDataKey
    {
        $binding = $this->bindingResolver->resolve($tenantId);

        $dek = random_bytes(32);
        $iv = random_bytes(12);
        $tag = '';

        $aad = 'tenant:' . $tenantId;
        $ct = openssl_encrypt($dek, 'aes-256-gcm', $this->devMasterKey, OPENSSL_RAW_DATA, $iv, $tag, $aad, 16);

        if (function_exists('sodium_memzero')) {
            sodium_memzero($dek);
        }

        if ($ct === false) {
            throw new RuntimeException('LocalDevKmsAdapter wrap failed.');
        }

        return new WrappedDataKey(
            kmsKeyId: $binding->kmsKeyId,
            wrappedKey: base64_encode($iv . $tag . $ct),
            wrappingPublicKeyPem: $binding->wrappingPublicKeyPem,
        );
    }
}

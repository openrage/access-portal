<?php

declare(strict_types=1);

namespace App\Ingress\Kms;

use PDO;
use RuntimeException;

final class TenantKeyBindingResolver
{
    public function __construct(
        private readonly PDO $pdo,
    ) {
    }

    public function resolve(string $tenantId): TenantKeyBinding
    {
        $stmt = $this->pdo->prepare(
            'SELECT kms_key_id, wrapping_public_key_pem '
            . 'FROM tenant_kms_bindings WHERE tenant_id = :t LIMIT 1'
        );
        $stmt->execute(['t' => $tenantId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            throw new RuntimeException('No KMS binding for tenant ' . $tenantId);
        }

        return new TenantKeyBinding(
            kmsKeyId: (string) $row['kms_key_id'],
            wrappingPublicKeyPem: (string) $row['wrapping_public_key_pem'],
        );
    }
}

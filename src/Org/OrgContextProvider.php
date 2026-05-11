<?php

declare(strict_types=1);

namespace App\Org;

use PDO;

final class OrgContextProvider
{
    public function __construct(
        private readonly PDO $orgPdo,
    ) {
    }

    public function forUser(string $userId): ?OrgContext
    {
        if ($userId === '') {
            return null;
        }

        $stmt = $this->orgPdo->prepare(
            'SELECT g.org_id, g.role, t.tenant_id '
            . 'FROM org_user_grants g '
            . 'JOIN org_tenants t ON t.org_id = g.org_id '
            . 'WHERE g.user_id = :user_id '
            . 'ORDER BY g.org_id, t.tenant_id'
        );
        $stmt->execute(['user_id' => $userId]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if ($rows === []) {
            return null;
        }

        $orgId = (string) $rows[0]['org_id'];
        $role = (string) $rows[0]['role'];
        $tenants = [];

        foreach ($rows as $row) {
            if ((string) $row['org_id'] !== $orgId) {
                continue;
            }
            $tenants[] = (string) $row['tenant_id'];
        }

        $tenants = array_values(array_unique($tenants));

        if ($tenants === []) {
            return null;
        }

        return new OrgContext(
            orgId: $orgId,
            userId: $userId,
            accessibleTenantIds: $tenants,
            role: $role,
        );
    }
}

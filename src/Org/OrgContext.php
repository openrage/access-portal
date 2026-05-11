<?php

declare(strict_types=1);

namespace App\Org;

use InvalidArgumentException;

final class OrgContext
{
    public const ROLE_VIEWER = 'org_viewer';
    public const ROLE_ADMIN = 'org_admin';

    /**
     * @param list<string> $accessibleTenantIds
     */
    public function __construct(
        public readonly string $orgId,
        public readonly string $userId,
        public readonly array $accessibleTenantIds,
        public readonly string $role,
    ) {
        if ($accessibleTenantIds === []) {
            throw new InvalidArgumentException(
                'OrgContext requires at least one accessible tenant; refusing to construct an empty-scope context.'
            );
        }

        if ($role !== self::ROLE_VIEWER && $role !== self::ROLE_ADMIN) {
            throw new InvalidArgumentException(
                'OrgContext.role must be org_viewer or org_admin (got: ' . $role . ').'
            );
        }

        foreach ($accessibleTenantIds as $tid) {
            if (!is_string($tid) || $tid === '') {
                throw new InvalidArgumentException('OrgContext.accessibleTenantIds must contain non-empty strings.');
            }
        }
    }

    public function canSeeTenant(string $tenantId): bool
    {
        return in_array($tenantId, $this->accessibleTenantIds, true);
    }
}

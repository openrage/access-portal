<?php

declare(strict_types=1);

namespace App\Tenancy;

use RuntimeException;
use Throwable;

final class CrossTenantAccessException extends RuntimeException
{
    public function __construct(
        public readonly string $attemptedTenantId,
        public readonly ?string $actualTenantId,
        public readonly string $table,
        public readonly string $rowId,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            sprintf(
                'Cross-tenant access denied on %s row %s: attempted_tenant=%s actual_tenant=%s',
                $table,
                $rowId,
                $attemptedTenantId,
                $actualTenantId ?? 'none',
            ),
            0,
            $previous,
        );
    }
}

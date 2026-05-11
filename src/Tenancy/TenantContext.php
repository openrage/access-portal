<?php

declare(strict_types=1);

namespace App\Tenancy;

use DateTimeImmutable;
use InvalidArgumentException;

final class TenantContext
{
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';

    private const SLUG_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/';

    public function __construct(
        public readonly string $tenantId,
        public readonly string $tenantSlug,
        public readonly DateTimeImmutable $establishedAt,
    ) {
        if (preg_match(self::UUID_PATTERN, $tenantId) !== 1) {
            throw new InvalidArgumentException(
                'TenantContext.tenantId must be a UUID (got: ' . $this->redact($tenantId) . ').'
            );
        }

        if (preg_match(self::SLUG_PATTERN, $tenantSlug) !== 1) {
            throw new InvalidArgumentException(
                'TenantContext.tenantSlug must match ^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$ '
                . '(got: ' . $this->redact($tenantSlug) . ').'
            );
        }
    }

    private function redact(string $value): string
    {
        $trimmed = substr($value, 0, 64);

        return preg_replace('/[^A-Za-z0-9_\-]/', '?', $trimmed) ?? '';
    }
}

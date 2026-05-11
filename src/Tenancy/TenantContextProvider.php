<?php

declare(strict_types=1);

namespace App\Tenancy;

use Closure;
use DateTimeImmutable;
use Psr\Http\Message\ServerRequestInterface;

final class TenantContextProvider
{
    /**
     * @param Closure(string $tenantId): string $tenantSlugResolver
     *     Resolves a tenant slug for a given tenant UUID, used by background-job
     *     entry points where no HTTP request is available. Implementations MUST
     *     consult an authoritative tenant directory and MUST NOT cache across
     *     tenants in a way that could leak across job runs.
     */
    public function __construct(
        private readonly Closure $tenantSlugResolver,
    ) {
    }

    public function forRequest(ServerRequestInterface $request): TenantContext
    {
        $tenantId = $request->getAttribute('tenant_id');
        $tenantSlug = $request->getAttribute('tenant_slug');

        if (!is_string($tenantId) || $tenantId === '') {
            throw new MissingTenantContextException(
                'No tenant_id attribute on the request. The authentication middleware '
                . 'is responsible for setting it; there is no default tenant fallback.'
            );
        }

        if (!is_string($tenantSlug) || $tenantSlug === '') {
            throw new MissingTenantContextException(
                'No tenant_slug attribute on the request. The authentication middleware '
                . 'is responsible for setting it; there is no default tenant fallback.'
            );
        }

        return new TenantContext($tenantId, $tenantSlug, new DateTimeImmutable('now'));
    }

    public function forBackgroundJob(string $tenantId): TenantContext
    {
        if ($tenantId === '') {
            throw new MissingTenantContextException(
                'forBackgroundJob requires a non-empty tenant_id; there is no default tenant fallback.'
            );
        }

        $slug = ($this->tenantSlugResolver)($tenantId);

        if (!is_string($slug) || $slug === '') {
            throw new MissingTenantContextException(
                'Tenant slug resolver returned no slug for the requested tenant. '
                . 'Refusing to construct a TenantContext without a slug; there is no default tenant fallback.'
            );
        }

        return new TenantContext($tenantId, $slug, new DateTimeImmutable('now'));
    }
}

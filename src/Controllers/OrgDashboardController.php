<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Org\CrossTenantQueryService;
use App\Org\OrgContextProvider;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;

final class OrgDashboardController
{
    public function __construct(
        private readonly OrgContextProvider $orgContextProvider,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly LoggerInterface $logger,
        private readonly string $templateRoot,
        /**
         * Factory that builds a CrossTenantQueryService bound to the supplied
         * OrgContext. Wiring the query service via factory keeps tenant-loop
         * state ephemeral: each dashboard request gets a fresh service.
         *
         * @var callable(\App\Org\OrgContext): CrossTenantQueryService
         */
        private $crossTenantQueryServiceFactory,
    ) {
    }

    public function dashboard(ServerRequestInterface $request): ResponseInterface
    {
        $orgContext = $this->resolveOrgContextOrDeny($request);
        if ($orgContext instanceof ResponseInterface) {
            return $orgContext;
        }

        /** @var CrossTenantQueryService $service */
        $service = ($this->crossTenantQueryServiceFactory)($orgContext);

        $drift = $service->aggregateReconciliationDrift();
        $alerts = $service->aggregateOpenAlertCounts();
        $ghosts = $service->aggregateGhostAccessCounts();

        return $this->renderHtml('org/dashboard.php', [
            'orgContext' => $orgContext,
            'drift' => $drift,
            'alerts' => $alerts,
            'ghosts' => $ghosts,
        ]);
    }

    public function tenants(ServerRequestInterface $request): ResponseInterface
    {
        $orgContext = $this->resolveOrgContextOrDeny($request);
        if ($orgContext instanceof ResponseInterface) {
            return $orgContext;
        }

        $body = json_encode([
            'org_id' => $orgContext->orgId,
            'role' => $orgContext->role,
            'tenants' => $orgContext->accessibleTenantIds,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return $this->responseFactory->createResponse(200)
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->streamFactory->createStream($body));
    }

    public function drilldown(ServerRequestInterface $request, string $tenantId): ResponseInterface
    {
        $orgContext = $this->resolveOrgContextOrDeny($request);
        if ($orgContext instanceof ResponseInterface) {
            return $orgContext;
        }

        if (!$orgContext->canSeeTenant($tenantId)) {
            $this->logger->warning('org.drilldown.denied', [
                'org_id' => $orgContext->orgId,
                'user_id' => $orgContext->userId,
                'requested_tenant' => $tenantId,
            ]);
            return $this->forbidden('tenant_not_in_org');
        }

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $_SESSION['active_tenant_id'] = $tenantId;
        $_SESSION['active_tenant_origin'] = 'org_drilldown';
        $_SESSION['active_tenant_org_id'] = $orgContext->orgId;

        $this->logger->info('org.drilldown', [
            'org_id' => $orgContext->orgId,
            'user_id' => $orgContext->userId,
            'tenant_id' => $tenantId,
        ]);

        return $this->responseFactory->createResponse(303)
            ->withHeader('Location', '/dashboard');
    }

    private function resolveOrgContextOrDeny(ServerRequestInterface $request): \App\Org\OrgContext|ResponseInterface
    {
        $userId = (string) ($request->getAttribute('user_id') ?? '');
        if ($userId === '') {
            return $this->forbidden('missing_user');
        }

        $orgContext = $this->orgContextProvider->forUser($userId);
        if ($orgContext === null) {
            $this->logger->info('org.access.denied_no_grants', ['user_id' => $userId]);
            return $this->forbidden('no_org_grants');
        }

        return $orgContext;
    }

    private function forbidden(string $reason): ResponseInterface
    {
        $body = json_encode([
            'type' => 'urn:kcc:org:forbidden:' . $reason,
            'title' => 'Forbidden',
            'status' => 403,
        ], JSON_THROW_ON_ERROR);

        return $this->responseFactory->createResponse(403)
            ->withHeader('Content-Type', 'application/problem+json')
            ->withBody($this->streamFactory->createStream($body));
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function renderHtml(string $template, array $vars): ResponseInterface
    {
        $path = rtrim($this->templateRoot, '/') . '/' . ltrim($template, '/');

        if (!is_file($path)) {
            $this->logger->error('org.template.missing', ['path' => $path]);
            return $this->responseFactory->createResponse(500)
                ->withHeader('Content-Type', 'text/plain')
                ->withBody($this->streamFactory->createStream('Template missing.'));
        }

        ob_start();
        (static function (string $__path, array $__vars): void {
            extract($__vars, EXTR_SKIP);
            require $__path;
        })($path, $vars);

        $html = (string) ob_get_clean();

        return $this->responseFactory->createResponse(200)
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store')
            ->withBody($this->streamFactory->createStream($html));
    }
}

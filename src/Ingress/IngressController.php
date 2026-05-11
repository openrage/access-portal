<?php

declare(strict_types=1);

namespace App\Ingress;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;

final class IngressController
{
    private const LOG_PREFIX = '=== INGRESS === ';

    private const SCHEMA_VERSION_HEADER = 'X-SDC-Schema-Version';

    public function __construct(
        private readonly AgentAuthenticator $authenticator,
        private readonly EnvelopeValidator $validator,
        private readonly PayloadDecryptor $decryptor,
        private readonly IngressQueue $queue,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $requestId = $request->getHeaderLine('X-Request-Id') ?: $this->newRequestId();

        try {
            $agent = $this->authenticator->authenticate($request);
        } catch (AgentAuthenticationException $e) {
            $this->logger->warning(self::LOG_PREFIX . 'auth.rejected', [
                'request_id' => $requestId,
                'reason' => $e->reason,
            ]);

            return $this->problem(401, 'Agent authentication failed', $e->reason, $requestId);
        }

        $this->logger->info(self::LOG_PREFIX . 'auth.accepted', [
            'request_id' => $requestId,
            'tenant_id' => $agent->tenantId,
            'agent_id' => $agent->agentId,
        ]);

        $schemaVersion = $request->getHeaderLine(self::SCHEMA_VERSION_HEADER);
        if ($schemaVersion === '') {
            $this->logger->warning(self::LOG_PREFIX . 'schema_version.missing', ['request_id' => $requestId]);
            return $this->problem(400, 'Missing schema version', 'missing_schema_version_header', $requestId);
        }

        $rawJson = (string) $request->getBody();

        try {
            $validated = $this->validator->validate($rawJson, $schemaVersion);
        } catch (EnvelopeValidationException $e) {
            $status = $e->reason === EnvelopeValidationException::REASON_UNSUPPORTED_VERSION ? 410 : 422;

            $this->logger->warning(self::LOG_PREFIX . 'validate.rejected', [
                'request_id' => $requestId,
                'tenant_id' => $agent->tenantId,
                'agent_id' => $agent->agentId,
                'reason' => $e->reason,
                'errors' => $e->fieldErrors,
            ]);

            return $this->problem($status, 'Envelope validation failed', $e->reason, $requestId, $e->fieldErrors);
        }

        if ($validated->tenantId !== $agent->tenantId) {
            $this->logger->error(self::LOG_PREFIX . 'tenant_binding_violation', [
                'request_id' => $requestId,
                'envelope_tenant' => $validated->tenantId,
                'authenticated_tenant' => $agent->tenantId,
            ]);

            return $this->problem(403, 'Tenant binding violation', 'tenant_binding_violation', $requestId);
        }

        if ($validated->agentId !== $agent->agentId) {
            $this->logger->error(self::LOG_PREFIX . 'agent_binding_violation', [
                'request_id' => $requestId,
                'envelope_agent' => $validated->agentId,
                'authenticated_agent' => $agent->agentId,
            ]);

            return $this->problem(403, 'Agent binding violation', 'agent_binding_violation', $requestId);
        }

        try {
            $decrypted = $this->decryptor->decrypt($validated, $agent->tenantId);
        } catch (DecryptionException $e) {
            $this->logger->error(self::LOG_PREFIX . 'decrypt.rejected', [
                'request_id' => $requestId,
                'tenant_id' => $agent->tenantId,
                'agent_id' => $agent->agentId,
                'reason' => $e->reason,
            ]);

            return $this->problem(422, 'Payload decryption failed', $e->reason, $requestId);
        }

        try {
            $ackId = $this->queue->enqueue($agent->tenantId, $decrypted);
        } catch (\Throwable $e) {
            $this->logger->error(self::LOG_PREFIX . 'enqueue.failed', [
                'request_id' => $requestId,
                'tenant_id' => $agent->tenantId,
                'agent_id' => $agent->agentId,
                'error' => $e->getMessage(),
            ]);

            return $this->problem(503, 'Ingress queue unavailable', 'enqueue_failed', $requestId);
        }

        $acceptedAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');

        $this->logger->info(self::LOG_PREFIX . 'envelope.accepted', [
            'request_id' => $requestId,
            'tenant_id' => $agent->tenantId,
            'agent_id' => $agent->agentId,
            'run_id' => $decrypted->runId,
            'source_id' => $decrypted->sourceId,
            'record_count' => $decrypted->recordCount,
            'schema_version' => $decrypted->schemaVersion,
            'ack_id' => $ackId,
        ]);

        $body = json_encode([
            'ack_id' => $ackId,
            'gateway_ack_id' => $ackId,
            'accepted_at' => $acceptedAt,
            'schema_version_used' => $decrypted->schemaVersion,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return $this->responseFactory->createResponse(202)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('X-Request-Id', $requestId)
            ->withBody($this->streamFactory->createStream($body));
    }

    /**
     * @param list<string> $errors
     */
    private function problem(int $status, string $title, string $type, string $requestId, array $errors = []): ResponseInterface
    {
        $body = [
            'type' => 'urn:kcc:ingress:' . $type,
            'title' => $title,
            'status' => $status,
            'request_id' => $requestId,
        ];

        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return $this->responseFactory->createResponse($status)
            ->withHeader('Content-Type', 'application/problem+json')
            ->withHeader('X-Request-Id', $requestId)
            ->withBody($this->streamFactory->createStream(json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)));
    }

    private function newRequestId(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $h = bin2hex($b);
        return sprintf('%s-%s-%s-%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4), substr($h, 16, 4), substr($h, 20, 12));
    }
}

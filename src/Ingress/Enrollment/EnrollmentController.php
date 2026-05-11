<?php

declare(strict_types=1);

namespace App\Ingress\Enrollment;

use App\Ingress\Kms\KmsAdapter;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;

final class EnrollmentController
{
    private const LOG_PREFIX = '=== INGRESS === ';

    public function __construct(
        private readonly PDO $pdo,
        private readonly CertificateAuthorityInterface $ca,
        private readonly KmsAdapter $kms,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $requestId = $request->getHeaderLine('X-Request-Id') ?: $this->newUuid();

        $body = json_decode((string) $request->getBody(), true);
        if (!is_array($body) || !isset($body['token']) || !is_string($body['token']) || $body['token'] === '') {
            return $this->problem(400, 'Missing or malformed enrollment token', 'missing_token', $requestId);
        }

        $tokenHash = hash('sha256', $body['token']);

        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare(
                'SELECT id, tenant_id, expires_at, consumed_at '
                . 'FROM enrollment_tokens WHERE token_hash = :h FOR UPDATE'
            );
            $stmt->execute(['h' => $tokenHash]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($row === false) {
                $this->pdo->rollBack();
                return $this->problem(401, 'Enrollment token not recognized', 'token_unknown', $requestId);
            }

            if ($row['consumed_at'] !== null) {
                $this->pdo->rollBack();
                $this->logger->warning(self::LOG_PREFIX . 'enroll.token_replay', [
                    'request_id' => $requestId,
                    'token_id' => $row['id'],
                ]);
                return $this->problem(409, 'Enrollment token already consumed', 'token_consumed', $requestId);
            }

            $expiresAt = new DateTimeImmutable((string) $row['expires_at']);
            if ($expiresAt < new DateTimeImmutable('now', new DateTimeZone('UTC'))) {
                $this->pdo->rollBack();
                return $this->problem(410, 'Enrollment token expired', 'token_expired', $requestId);
            }

            $tenantId = (string) $row['tenant_id'];
            $agentId = $this->newUuid();

            $issued = $this->ca->issueClientCertificate($tenantId, $agentId);
            $wrapped = $this->kms->generateWrappedDataKey($tenantId);

            $this->pdo->prepare(
                'INSERT INTO agent_registrations '
                . '(id, tenant_id, agent_id, cert_fingerprint, wrapped_data_key, kms_key_id, status, enrolled_at) '
                . "VALUES (gen_random_uuid(), :tenant_id, :agent_id, :fpr, :wdk, :kid, 'active', now())"
            )->execute([
                'tenant_id' => $tenantId,
                'agent_id' => $agentId,
                'fpr' => $issued->certFingerprint,
                'wdk' => $wrapped->wrappedKey,
                'kid' => $wrapped->kmsKeyId,
            ]);

            $this->pdo->prepare(
                'UPDATE enrollment_tokens SET consumed_at = now(), consumed_by_agent_id = :aid '
                . 'WHERE id = :id AND consumed_at IS NULL'
            )->execute(['aid' => $agentId, 'id' => $row['id']]);

            $this->pdo->prepare(
                'INSERT INTO audit_log (occurred_at, tenant_id, actor, event, details) '
                . "VALUES (now(), :tenant_id, 'ingress.enrollment', 'agent.enrolled', :details)"
            )->execute([
                'tenant_id' => $tenantId,
                'details' => json_encode([
                    'agent_id' => $agentId,
                    'cert_fingerprint' => $issued->certFingerprint,
                    'kms_key_id' => $wrapped->kmsKeyId,
                    'request_id' => $requestId,
                ], JSON_THROW_ON_ERROR),
            ]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            $this->logger->error(self::LOG_PREFIX . 'enroll.failed', [
                'request_id' => $requestId,
                'error' => $e->getMessage(),
            ]);
            return $this->problem(500, 'Enrollment processing failed', 'enroll_failed', $requestId);
        }

        $this->logger->info(self::LOG_PREFIX . 'enroll.success', [
            'request_id' => $requestId,
            'tenant_id' => $tenantId,
            'agent_id' => $agentId,
            'cert_fingerprint' => $issued->certFingerprint,
        ]);

        $payload = [
            'tenant_id' => $tenantId,
            'agent_id' => $agentId,
            'client_cert_pem' => $issued->clientCertPem,
            'client_key_pem' => $issued->clientKeyPem,
            'tenant_key_id' => $wrapped->kmsKeyId,
            'tenant_wrapping_public_key_pem' => $wrapped->wrappingPublicKeyPem,
            'cert_not_after' => $issued->notAfter->format('Y-m-d\TH:i:s\Z'),
        ];

        return $this->responseFactory->createResponse(201)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('X-Request-Id', $requestId)
            ->withBody($this->streamFactory->createStream(
                json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)
            ));
    }

    private function problem(int $status, string $title, string $type, string $requestId): ResponseInterface
    {
        $body = [
            'type' => 'urn:kcc:ingress:enroll:' . $type,
            'title' => $title,
            'status' => $status,
            'request_id' => $requestId,
        ];

        return $this->responseFactory->createResponse($status)
            ->withHeader('Content-Type', 'application/problem+json')
            ->withHeader('X-Request-Id', $requestId)
            ->withBody($this->streamFactory->createStream(json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)));
    }

    private function newUuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $h = bin2hex($b);
        return sprintf('%s-%s-%s-%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4), substr($h, 16, 4), substr($h, 20, 12));
    }
}

<?php

declare(strict_types=1);

namespace App\Ingress;

use DateTimeImmutable;
use PDO;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

final class AgentAuthenticator
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly LoggerInterface $logger,
        private readonly string $certHeaderName = 'X-SSL-Client-Cert',
        private readonly string $verifyHeaderName = 'X-SSL-Client-Verify',
        private readonly ?string $agentIdHeaderName = 'X-KCC-Agent-Id',
    ) {
    }

    public function authenticate(ServerRequestInterface $request): AuthenticatedAgent
    {
        $verify = $this->firstHeader($request, $this->verifyHeaderName);
        if ($verify === null || strtoupper($verify) !== 'SUCCESS') {
            throw new AgentAuthenticationException(
                AgentAuthenticationException::REASON_VERIFY_FAILED,
                sprintf('mTLS verify header missing or not SUCCESS (got: %s).', $verify ?? 'null'),
            );
        }

        $certPem = $this->firstHeader($request, $this->certHeaderName);
        if ($certPem === null || $certPem === '') {
            throw new AgentAuthenticationException(
                AgentAuthenticationException::REASON_MISSING_CERT,
                'No client certificate present on request.',
            );
        }

        $certPem = $this->normalizePem($certPem);
        $der = $this->pemToDer($certPem);
        if ($der === null) {
            throw new AgentAuthenticationException(
                AgentAuthenticationException::REASON_INVALID_CERT,
                'Client certificate could not be parsed as PEM.',
            );
        }

        $fingerprint = strtolower(hash('sha256', $der));

        $stmt = $this->pdo->prepare(
            'SELECT agent_id, tenant_id, status, enrolled_at, last_seen_at, kms_key_id '
            . 'FROM agent_registrations WHERE cert_fingerprint = :fpr LIMIT 1'
        );
        $stmt->execute(['fpr' => $fingerprint]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            throw new AgentAuthenticationException(
                AgentAuthenticationException::REASON_UNKNOWN_FINGERPRINT,
                'No agent registration matches presented certificate.',
            );
        }

        $status = (string) ($row['status'] ?? '');
        if ($status === 'revoked') {
            throw new AgentAuthenticationException(
                AgentAuthenticationException::REASON_REVOKED,
                sprintf('Agent %s is revoked.', (string) $row['agent_id']),
            );
        }

        if ($status === 'expired') {
            throw new AgentAuthenticationException(
                AgentAuthenticationException::REASON_EXPIRED,
                sprintf('Agent %s registration is expired.', (string) $row['agent_id']),
            );
        }

        if ($status !== 'active') {
            throw new AgentAuthenticationException(
                AgentAuthenticationException::REASON_VERIFY_FAILED,
                sprintf('Agent %s status is %s; not accepted.', (string) $row['agent_id'], $status),
            );
        }

        if ($this->agentIdHeaderName !== null) {
            $claimedAgentId = $this->firstHeader($request, $this->agentIdHeaderName);
            if ($claimedAgentId !== null && $claimedAgentId !== '' && $claimedAgentId !== (string) $row['agent_id']) {
                throw new AgentAuthenticationException(
                    AgentAuthenticationException::REASON_AGENT_ID_MISMATCH,
                    'Header-claimed agent_id does not match certificate-bound agent_id.',
                );
            }
        }

        $this->markLastSeen($fingerprint);

        return new AuthenticatedAgent(
            agentId: (string) $row['agent_id'],
            tenantId: (string) $row['tenant_id'],
            enrolledAt: new DateTimeImmutable((string) $row['enrolled_at']),
            lastSeenAt: !empty($row['last_seen_at']) ? new DateTimeImmutable((string) $row['last_seen_at']) : null,
            certFingerprint: $fingerprint,
            kmsKeyId: (string) ($row['kms_key_id'] ?? ''),
        );
    }

    private function markLastSeen(string $fingerprint): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE agent_registrations SET last_seen_at = now() WHERE cert_fingerprint = :fpr'
            );
            $stmt->execute(['fpr' => $fingerprint]);
        } catch (\Throwable $e) {
            $this->logger->warning('=== INGRESS === last_seen_update_failed', ['error' => $e->getMessage()]);
        }
    }

    private function firstHeader(ServerRequestInterface $request, string $name): ?string
    {
        $values = $request->getHeader($name);
        return $values === [] ? null : $values[0];
    }

    private function normalizePem(string $value): string
    {
        if (str_contains($value, '%') && !str_contains($value, '-----BEGIN')) {
            $decoded = urldecode($value);
            if (str_contains($decoded, '-----BEGIN')) {
                return $decoded;
            }
        }

        return $value;
    }

    private function pemToDer(string $pem): ?string
    {
        if (preg_match('/-----BEGIN CERTIFICATE-----(.*?)-----END CERTIFICATE-----/s', $pem, $m) !== 1) {
            return null;
        }

        $der = base64_decode(preg_replace('/\s+/', '', $m[1]) ?? '', true);
        return $der === false ? null : $der;
    }
}

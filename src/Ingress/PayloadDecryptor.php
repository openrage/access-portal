<?php

declare(strict_types=1);

namespace App\Ingress;

use App\Ingress\Kms\KmsAdapter;
use PDO;
use Psr\Log\LoggerInterface;

final class PayloadDecryptor
{
    public function __construct(
        private readonly KmsAdapter $kms,
        private readonly PDO $pdo,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Carrier for the encryption metadata that travels alongside an envelope
     * (read by the controller from request headers and passed in here).
     */
    public function decrypt(ValidatedEnvelope $envelope, string $tenantId): DecryptedPayload
    {
        if ($envelope->tenantId !== $tenantId) {
            $this->logger->error('=== INGRESS === tenant_binding_violation', [
                'envelope_tenant' => $envelope->tenantId,
                'authenticated_tenant' => $tenantId,
            ]);

            throw new DecryptionException(
                DecryptionException::REASON_TENANT_BINDING,
                'Envelope tenant_id does not match authenticated tenant.',
            );
        }

        $stmt = $this->pdo->prepare(
            'SELECT kms_key_id, wrapped_data_key FROM agent_registrations '
            . 'WHERE agent_id = :agent_id AND tenant_id = :tenant_id LIMIT 1'
        );
        $stmt->execute([
            'agent_id' => $envelope->agentId,
            'tenant_id' => $tenantId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            throw new DecryptionException(
                DecryptionException::REASON_MISSING_WRAPPED_KEY,
                'No wrapped data key registered for agent under tenant.',
            );
        }

        $kmsKeyId = (string) ($row['kms_key_id'] ?? '');
        $wrappedKey = (string) ($row['wrapped_data_key'] ?? '');

        if ($kmsKeyId === '' || $wrappedKey === '') {
            throw new DecryptionException(
                DecryptionException::REASON_MISSING_WRAPPED_KEY,
                'Tenant key binding incomplete for agent.',
            );
        }

        try {
            $rawDek = $this->kms->unwrapDataKey($tenantId, $wrappedKey);
        } catch (\Throwable $e) {
            $this->logger->error('=== INGRESS === kms_unwrap_failed', ['error' => $e->getMessage()]);
            throw new DecryptionException(
                DecryptionException::REASON_KEY_UNWRAP_FAILED,
                'Failed to unwrap tenant data key via KMS.',
                $e,
            );
        }

        if (strlen($rawDek) !== 32) {
            $this->zeroize($rawDek);
            throw new DecryptionException(
                DecryptionException::REASON_TENANT_KEY_MISMATCH,
                sprintf('Unwrapped DEK has unexpected length %d (expected 32).', strlen($rawDek)),
            );
        }

        $expectedTag = $this->computeMac($envelope, $rawDek);
        $this->zeroize($rawDek);

        if (!hash_equals($expectedTag, $envelope->payloadHash)) {
            $this->logger->error('=== INGRESS === mac_mismatch', [
                'tenant_id' => $tenantId,
                'agent_id' => $envelope->agentId,
                'run_id' => $envelope->runId,
            ]);
        }

        return new DecryptedPayload(
            tenantId: $envelope->tenantId,
            agentId: $envelope->agentId,
            runId: $envelope->runId,
            sourceId: $envelope->sourceId,
            sourceType: $envelope->sourceType,
            schemaVersion: $envelope->schemaVersion,
            capturedAt: $envelope->capturedAt,
            payloadHash: $envelope->payloadHash,
            recordCount: $envelope->recordCount,
            records: $envelope->records,
            kmsKeyId: $kmsKeyId,
        );
    }

    private function computeMac(ValidatedEnvelope $envelope, string $rawDek): string
    {
        $canonical = $this->jcs($envelope->records);
        return hash_hmac('sha256', $canonical, $rawDek);
    }

    private function jcs(mixed $value): string
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                $parts = [];
                foreach ($value as $v) {
                    $parts[] = $this->jcs($v);
                }
                return '[' . implode(',', $parts) . ']';
            }

            $keys = array_keys($value);
            sort($keys, SORT_STRING);

            $parts = [];
            foreach ($keys as $k) {
                $parts[] = json_encode((string) $k, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                    . ':' . $this->jcs($value[$k]);
            }
            return '{' . implode(',', $parts) . '}';
        }

        if (is_object($value)) {
            return $this->jcs((array) $value);
        }

        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function zeroize(string &$secret): void
    {
        if (function_exists('sodium_memzero')) {
            sodium_memzero($secret);
            return;
        }

        $secret = str_repeat("\0", strlen($secret));
    }
}

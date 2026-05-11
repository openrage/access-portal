<?php

declare(strict_types=1);

namespace Agent\Transport;

use Agent\Pipeline\Envelope;
use DateTimeImmutable;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class EncryptedTransport
{
    private const MAX_ATTEMPTS = 5;

    private const BASE_BACKOFF_MS = 500;

    public function __construct(
        private readonly ClientInterface $httpClient,
        private readonly DeadLetterQueue $dlq,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function send(Envelope $envelope, GatewayEndpoint $endpoint): SendReceipt
    {
        $sealed = $this->seal($envelope, $endpoint);

        $attempt = 0;
        $lastError = null;

        while ($attempt < self::MAX_ATTEMPTS) {
            $attempt++;

            try {
                $response = $this->httpClient->request('POST', $endpoint->url, [
                    'headers' => [
                        'Content-Type' => 'application/vnd.kcc.sdc-envelope+json',
                        'X-SDC-Schema-Version' => $envelope->schemaVersion,
                        'X-SDC-Tenant-Key-Id' => $endpoint->tenantKeyId,
                    ],
                    'body' => json_encode($sealed, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                    'cert' => [$endpoint->clientCertPath, ''],
                    'ssl_key' => $endpoint->clientKeyPath,
                    'verify' => $endpoint->caBundlePath ?? true,
                    'http_errors' => true,
                    'connect_timeout' => 10,
                    'timeout' => 90,
                ]);

                $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
                $ackId = is_array($body) && isset($body['ack_id']) ? (string) $body['ack_id'] : '';

                if ($ackId === '') {
                    throw new RuntimeException('Gateway response missing ack_id.');
                }

                return new SendReceipt(
                    gatewayAckId: $ackId,
                    acceptedAt: new DateTimeImmutable('now'),
                );
            } catch (RequestException $e) {
                $status = $e->getResponse()?->getStatusCode();

                if ($status !== null && $status >= 400 && $status < 500 && $status !== 408 && $status !== 429) {
                    $this->logger->error('transport.permanent_rejection', [
                        'status' => $status,
                        'attempt' => $attempt,
                        'run_id' => $envelope->runId,
                    ]);

                    $this->dlq->park($envelope, sprintf('HTTP %d: %s', $status, $e->getMessage()));
                    throw new RuntimeException('Envelope permanently rejected by gateway; parked in DLQ.', 0, $e);
                }

                $lastError = $e;
            } catch (ConnectException $e) {
                $lastError = $e;
            } catch (\Throwable $e) {
                $lastError = $e;
            }

            if ($attempt < self::MAX_ATTEMPTS) {
                $sleepMs = self::BASE_BACKOFF_MS * (2 ** ($attempt - 1));
                $jitter = random_int(0, (int) ($sleepMs / 2));
                usleep(($sleepMs + $jitter) * 1000);
            }
        }

        $this->logger->error('transport.transient_exhausted', [
            'attempts' => $attempt,
            'run_id' => $envelope->runId,
            'error' => $lastError?->getMessage(),
        ]);

        $this->dlq->park($envelope, 'Transient errors exhausted: ' . ($lastError?->getMessage() ?? 'unknown'));
        throw new RuntimeException('Envelope send failed after retries; parked in DLQ.', 0, $lastError);
    }

    /**
     * Hybrid envelope encryption.
     *
     *  1. Generate ephemeral 32-byte data key (DEK).
     *  2. Encrypt the canonicalized envelope JSON with AES-256-GCM(DEK).
     *  3. Wrap the DEK with the tenant public key (RSA-OAEP-SHA256) loaded
     *     from the path established at enrollment. The Agent never holds
     *     the corresponding private key; the SaaS KMS unwraps using
     *     tenant_key_id.
     *
     * @return array<string, string>
     */
    private function seal(Envelope $envelope, GatewayEndpoint $endpoint): array
    {
        $plaintext = json_encode($envelope->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        $dek = random_bytes(32);
        $iv = random_bytes(12);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $plaintext,
            'aes-256-gcm',
            $dek,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            additional_data: $endpoint->tenantKeyId,
            tag_length: 16,
        );

        if ($ciphertext === false) {
            throw new RuntimeException('AES-256-GCM encryption failed: ' . openssl_error_string());
        }

        $wrappingKeyPem = @file_get_contents($endpoint->tenantWrappingPublicKeyPath);
        if ($wrappingKeyPem === false) {
            throw new RuntimeException('Failed to read tenant wrapping public key from ' . $endpoint->tenantWrappingPublicKeyPath);
        }

        $publicKey = openssl_pkey_get_public($wrappingKeyPem);
        if ($publicKey === false) {
            throw new RuntimeException('Invalid tenant wrapping public key.');
        }

        $wrappedDek = '';
        $ok = openssl_public_encrypt($dek, $wrappedDek, $publicKey, OPENSSL_PKCS1_OAEP_PADDING);
        sodium_memzero($dek);

        if (!$ok) {
            throw new RuntimeException('Failed to wrap DEK with tenant public key.');
        }

        return [
            'tenant_key_id' => $endpoint->tenantKeyId,
            'wrapped_dek'   => base64_encode($wrappedDek),
            'iv'            => base64_encode($iv),
            'tag'           => base64_encode($tag),
            'ciphertext'    => base64_encode($ciphertext),
        ];
    }
}

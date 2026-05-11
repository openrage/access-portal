<?php

declare(strict_types=1);

namespace Agent\Pipeline;

use DateTimeImmutable;
use DateTimeZone;
use JsonSchema\Validator;
use RuntimeException;

final class Envelope
{
    public const SCHEMA_VERSION = '1.0.0';

    public const SCHEMA_PATH = __DIR__ . '/../../schemas/connector-contract/v1/envelope.schema.json';

    /**
     * @param list<array<string, mixed>> $records Wire-format records (each from SdcRecord::toArray()).
     */
    private function __construct(
        public readonly string $tenantId,
        public readonly string $agentId,
        public readonly string $runId,
        public readonly string $sourceId,
        public readonly string $sourceType,
        public readonly string $schemaVersion,
        public readonly string $capturedAt,
        public readonly string $payloadHash,
        public readonly int $recordCount,
        public readonly array $records,
    ) {
    }

    /**
     * @param list<SdcRecord> $records
     */
    public static function build(
        string $tenantId,
        string $agentId,
        string $runId,
        string $sourceId,
        string $sourceType,
        array $records,
    ): self {
        $wireRecords = array_map(static fn (SdcRecord $r): array => $r->toArray(), $records);

        $payloadHash = self::canonicalSha256($wireRecords);
        $capturedAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');

        $envelope = new self(
            tenantId: $tenantId,
            agentId: $agentId,
            runId: $runId,
            sourceId: $sourceId,
            sourceType: $sourceType,
            schemaVersion: self::SCHEMA_VERSION,
            capturedAt: $capturedAt,
            payloadHash: $payloadHash,
            recordCount: count($wireRecords),
            records: $wireRecords,
        );

        $envelope->validateAgainstSchema();

        return $envelope;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'tenant_id'      => $this->tenantId,
            'agent_id'       => $this->agentId,
            'run_id'         => $this->runId,
            'source_id'      => $this->sourceId,
            'source_type'    => $this->sourceType,
            'schema_version' => $this->schemaVersion,
            'captured_at'    => $this->capturedAt,
            'payload_hash'   => $this->payloadHash,
            'record_count'   => $this->recordCount,
            'records'        => $this->records,
        ];
    }

    /**
     * @param list<array<string, mixed>> $records
     */
    private static function canonicalSha256(array $records): string
    {
        $canonical = self::jcs($records);
        return hash('sha256', $canonical);
    }

    /**
     * RFC 8785 JSON Canonicalization Scheme (subset sufficient for SDC payloads):
     * sorted object keys, no insignificant whitespace, UTF-8.
     */
    private static function jcs(mixed $value): string
    {
        if (is_array($value)) {
            $isList = array_is_list($value);

            if ($isList) {
                $parts = [];
                foreach ($value as $v) {
                    $parts[] = self::jcs($v);
                }
                return '[' . implode(',', $parts) . ']';
            }

            $keys = array_keys($value);
            sort($keys, SORT_STRING);

            $parts = [];
            foreach ($keys as $k) {
                $parts[] = json_encode((string) $k, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                    . ':' . self::jcs($value[$k]);
            }
            return '{' . implode(',', $parts) . '}';
        }

        if (is_object($value)) {
            return self::jcs((array) $value);
        }

        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function validateAgainstSchema(): void
    {
        $schemaPath = self::SCHEMA_PATH;

        if (!is_file($schemaPath)) {
            throw new RuntimeException(
                'Envelope schema not found at ' . $schemaPath
                . '. The Agent must ship a copy of schemas/connector-contract/v1/.'
            );
        }

        $payload = json_decode(json_encode($this->toArray(), JSON_THROW_ON_ERROR), false, flags: JSON_THROW_ON_ERROR);

        $validator = new Validator();
        $validator->validate(
            $payload,
            (object) ['$ref' => 'file://' . realpath($schemaPath)],
        );

        if (!$validator->isValid()) {
            $errors = array_map(
                static fn (array $e): string => sprintf('[%s] %s', $e['property'] ?? '', $e['message'] ?? ''),
                $validator->getErrors(),
            );

            throw new RuntimeException('Envelope failed schema validation: ' . implode('; ', $errors));
        }
    }
}

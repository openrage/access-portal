<?php

declare(strict_types=1);

namespace App\Ingress;

use JsonSchema\Validator;

final class EnvelopeValidator
{
    public const CURRENT_MAJOR = 1;

    public function __construct(
        private readonly string $schemaRoot,
    ) {
    }

    public function validate(string $rawJson, string $schemaVersion): ValidatedEnvelope
    {
        $major = $this->parseMajor($schemaVersion);

        if ($major !== self::CURRENT_MAJOR && $major !== self::CURRENT_MAJOR - 1) {
            throw new EnvelopeValidationException(
                EnvelopeValidationException::REASON_UNSUPPORTED_VERSION,
                sprintf('Schema version %s is outside the accepted range (current=%d, current-1=%d).',
                    $schemaVersion, self::CURRENT_MAJOR, self::CURRENT_MAJOR - 1),
            );
        }

        $schemaPath = sprintf('%s/v%d/envelope.schema.json', rtrim($this->schemaRoot, '/'), $major);
        if (!is_file($schemaPath)) {
            throw new EnvelopeValidationException(
                EnvelopeValidationException::REASON_UNSUPPORTED_VERSION,
                'Schema file not found for version ' . $schemaVersion,
            );
        }

        $decoded = json_decode($rawJson, true, flags: JSON_BIGINT_AS_STRING);
        if (!is_array($decoded)) {
            throw new EnvelopeValidationException(
                EnvelopeValidationException::REASON_MALFORMED_JSON,
                'Envelope body is not valid JSON object.',
            );
        }

        $payload = json_decode($rawJson, false);

        $validator = new Validator();
        $validator->validate($payload, (object) ['$ref' => 'file://' . realpath($schemaPath)]);

        if (!$validator->isValid()) {
            $fieldErrors = array_map(
                static fn (array $e): string => sprintf('[%s] %s', (string) ($e['property'] ?? ''), (string) ($e['message'] ?? '')),
                $validator->getErrors(),
            );

            throw new EnvelopeValidationException(
                EnvelopeValidationException::REASON_SCHEMA_VIOLATION,
                'Envelope failed schema validation.',
                $fieldErrors,
            );
        }

        $envelopeSchemaVersion = (string) $decoded['schema_version'];
        if ($envelopeSchemaVersion !== $schemaVersion) {
            throw new EnvelopeValidationException(
                EnvelopeValidationException::REASON_UNSUPPORTED_VERSION,
                sprintf('Header schema_version %s does not match envelope.schema_version %s.',
                    $schemaVersion, $envelopeSchemaVersion),
            );
        }

        $records = $decoded['records'];

        if (count($records) !== (int) $decoded['record_count']) {
            throw new EnvelopeValidationException(
                EnvelopeValidationException::REASON_RECORD_COUNT_MISMATCH,
                sprintf('record_count=%d does not match records.length=%d',
                    (int) $decoded['record_count'], count($records)),
            );
        }

        $recomputed = $this->canonicalSha256($records);
        if (!hash_equals(strtolower((string) $decoded['payload_hash']), $recomputed)) {
            throw new EnvelopeValidationException(
                EnvelopeValidationException::REASON_PAYLOAD_HASH_MISMATCH,
                'Recomputed payload_hash does not match envelope.payload_hash.',
            );
        }

        return new ValidatedEnvelope(
            tenantId: (string) $decoded['tenant_id'],
            agentId: (string) $decoded['agent_id'],
            runId: (string) $decoded['run_id'],
            sourceId: (string) $decoded['source_id'],
            sourceType: (string) $decoded['source_type'],
            schemaVersion: $envelopeSchemaVersion,
            capturedAt: (string) $decoded['captured_at'],
            payloadHash: strtolower((string) $decoded['payload_hash']),
            recordCount: (int) $decoded['record_count'],
            records: $records,
        );
    }

    private function parseMajor(string $version): int
    {
        if (preg_match('/^(\d+)\.(\d+)\.(\d+)$/', $version, $m) !== 1) {
            throw new EnvelopeValidationException(
                EnvelopeValidationException::REASON_UNSUPPORTED_VERSION,
                'Malformed schema_version: ' . $version,
            );
        }

        return (int) $m[1];
    }

    /**
     * @param list<array<string, mixed>> $records
     */
    private function canonicalSha256(array $records): string
    {
        return hash('sha256', $this->jcs($records));
    }

    private function jcs(mixed $value): string
    {
        if (is_array($value)) {
            $isList = array_is_list($value);

            if ($isList) {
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
}

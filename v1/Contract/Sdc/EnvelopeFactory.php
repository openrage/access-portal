<?php

declare(strict_types=1);

namespace Throughline\V1\Contract\Sdc;

use Throughline\V1\Contract\Tenant\TenantClaim;
use Throughline\V1\Contract\Tenant\InvalidTenantReference;

/**
 * Sole entry point for constructing an Envelope from a raw Agent-supplied
 * array. Fail-closed at every defect; tenant value is a CLAIM, re-verified
 * at ingress by IngressVerifier (never authority here).
 */
final class EnvelopeFactory
{
    private const REQUIRED_KEYS = [
        'contract_version',
        'envelope_id',
        'tenant_claim',
        'principal_class',
        'source_type',
        'produced_at',
        'observation_payload',
    ];

    private const EXPECTED_TYPES = [
        'contract_version'    => 'string',
        'envelope_id'         => 'string',
        'tenant_claim'        => 'string',
        'principal_class'     => 'string',
        'source_type'         => 'string',
        'produced_at'         => 'string',
        'observation_payload' => 'array',
    ];

    public static function create(array $raw): Envelope
    {
        // Missing-key check.
        foreach (self::REQUIRED_KEYS as $key) {
            if (!array_key_exists($key, $raw)) {
                throw new EnvelopeRejected('missing_required_field');
            }
        }

        // Unexpected-key check.
        foreach (array_keys($raw) as $key) {
            if (!in_array($key, self::REQUIRED_KEYS, true)) {
                throw new EnvelopeRejected('unexpected_field');
            }
        }

        // Type check: per-key expected type.
        foreach (self::REQUIRED_KEYS as $key) {
            $expected = self::EXPECTED_TYPES[$key];
            $ok = $expected === 'string' ? is_string($raw[$key]) : is_array($raw[$key]);
            if (!$ok) {
                throw new EnvelopeRejected('wrong_type');
            }
        }

        // Empty check, skipping tenant_claim (validated by TenantClaim)
        // and observation_payload (Envelope's constructor validates shape).
        foreach (self::REQUIRED_KEYS as $key) {
            if ($key === 'tenant_claim' || $key === 'observation_payload') {
                continue;
            }
            if ($raw[$key] === '') {
                throw new EnvelopeRejected('empty_field');
            }
        }

        // TenantClaim wrap.
        try {
            $tenantClaim = new TenantClaim($raw['tenant_claim']);
        } catch (InvalidTenantReference $e) {
            throw new EnvelopeRejected('invalid_tenant_claim');
        }

        // WRAP-DATETIME for $raw['produced_at'] → $producedAt.
        try {
            $producedAt = new \DateTimeImmutable($raw['produced_at']);
        } catch (\Exception $e) {
            throw new EnvelopeRejected('invalid_produced_at');
        }

        // Construct.
        return new Envelope(
            contractVersion:    $raw['contract_version'],
            envelopeId:         $raw['envelope_id'],
            tenantClaim:        $tenantClaim,
            principalClass:     $raw['principal_class'],
            sourceType:         $raw['source_type'],
            producedAt:         $producedAt,
            observationPayload: $raw['observation_payload'],
        );
    }
}

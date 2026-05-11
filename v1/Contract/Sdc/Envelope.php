<?php

declare(strict_types=1);

namespace Throughline\V1\Contract\Sdc;

use DateTimeImmutable;
use Throughline\V1\Contract\Tenant\TenantClaim;

/**
 * SDC v1 envelope — the only shape that crosses the SaaS ↔ Agent boundary.
 *
 * Pure data contract. No transport, no storage, no auth, no audit, no
 * serialization. Construction is the only behavior; construction either
 * succeeds with a fully-validated, immutable envelope or fails closed
 * with EnvelopeRejected.
 *
 * Tenant is a CLAIM carried by the envelope, never authority. Scope is
 * resolved at ingress against the SaaS-side enrollment binding and
 * re-verified per envelope; this class neither honors nor interprets
 * the claim as scope.
 */
final class Envelope
{
    public const CONTRACT_VERSION_V1 = 'sdc/v1';
    public const PRINCIPAL_CLASS_AGENT = 'agent';

    public readonly string $contractVersion;
    public readonly string $envelopeId;
    /**
     * Agent-authored tenant CLAIM — never authority. Resolved at
     * ingress against the SaaS-side enrollment binding; downstream
     * components consume the binding's TenantScope, not this claim.
     */
    public readonly TenantClaim $tenantClaim;
    public readonly string $principalClass;
    public readonly string $sourceType;
    public readonly DateTimeImmutable $producedAt;
    /** @var array<string, mixed> Sanitized observation payload (denylist-then-allowlist applied upstream). */
    public readonly array $observationPayload;

    /**
     * @param array<string, mixed> $observationPayload
     */
    public function __construct(
        string $contractVersion,
        string $envelopeId,
        TenantClaim $tenantClaim,
        string $principalClass,
        string $sourceType,
        DateTimeImmutable $producedAt,
        array $observationPayload,
    ) {
        if ($contractVersion !== self::CONTRACT_VERSION_V1) {
            throw new EnvelopeRejected(EnvelopeRejected::REASON_UNSUPPORTED_CONTRACT_VERSION);
        }

        if ($principalClass !== self::PRINCIPAL_CLASS_AGENT) {
            throw new EnvelopeRejected(EnvelopeRejected::REASON_UNSUPPORTED_PRINCIPAL_CLASS);
        }

        $trimmedId = trim($envelopeId);
        if ($trimmedId === '' || $trimmedId !== $envelopeId || strlen($envelopeId) > 128) {
            throw new EnvelopeRejected(EnvelopeRejected::REASON_MALFORMED_ENVELOPE_ID);
        }

        // Tenant-claim validation lives on TenantClaim's constructor;
        // the type-system shape here proves it has already happened.

        $trimmedSource = trim($sourceType);
        if ($trimmedSource === '' || $trimmedSource !== $sourceType || strlen($sourceType) > 64) {
            throw new EnvelopeRejected(EnvelopeRejected::REASON_MALFORMED_SOURCE_TYPE);
        }

        if ($observationPayload === []) {
            throw new EnvelopeRejected(EnvelopeRejected::REASON_MALFORMED_PAYLOAD);
        }
        foreach (array_keys($observationPayload) as $key) {
            if (!is_string($key) || $key === '') {
                throw new EnvelopeRejected(EnvelopeRejected::REASON_MALFORMED_PAYLOAD);
            }
        }

        $this->contractVersion    = $contractVersion;
        $this->envelopeId         = $envelopeId;
        $this->tenantClaim        = $tenantClaim;
        $this->principalClass     = $principalClass;
        $this->sourceType         = $sourceType;
        $this->producedAt         = $producedAt;
        $this->observationPayload = $observationPayload;
    }
}

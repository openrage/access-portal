<?php

declare(strict_types=1);

namespace Throughline\V1\Landing;

use DateTimeImmutable;
use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * The result of a successful v1 landing operation.
 *
 * Carries:
 *   - the server-asserted tenant the envelope was landed within. By
 *     contract this value MUST equal the {@see LandingRequest::$tenant}
 *     the lander received; the equality is enforced by the
 *     implementation (this constructor does not see the request).
 *     The receipt's tenant is a PROPERTY of the receipt for
 *     tenant-local reconstruction; it is NEVER authority for
 *     downstream code — downstream callers re-assert tenant context
 *     against SaaS-held records per auth-mechanisms.md §3.3.
 *   - the envelope id of the landed envelope. This is the only
 *     envelope-derived field permitted on the receipt, so a
 *     tenant-local reviewer can reconstruct which observation landed
 *     without the receipt carrying observation content.
 *   - the moment the envelope was landed.
 *
 * Construction fail-closes on missing/empty/wrong-type values with
 * LandingRejected('malformed_landed_receipt'). No setters, no
 * serialization, no I/O. No payload content, no source data, no
 * cross-tenant reference, no normalization metadata, no governance
 * fields.
 */
final class LandedReceipt
{
    /**
     * Server-asserted tenant the envelope was landed within — a
     * property of the receipt, not authority for downstream consumers.
     */
    public readonly TenantScope $tenant;
    public readonly string $envelopeId;
    public readonly DateTimeImmutable $landedAt;

    public function __construct(
        TenantScope $tenant,
        string $envelopeId,
        DateTimeImmutable $landedAt,
    ) {
        $trimmedEnvelopeId = trim($envelopeId);
        if ($trimmedEnvelopeId === '' || $trimmedEnvelopeId !== $envelopeId) {
            throw new LandingRejected(LandingRejected::REASON_MALFORMED_LANDED_RECEIPT);
        }

        $this->tenant     = $tenant;
        $this->envelopeId = $envelopeId;
        $this->landedAt   = $landedAt;
    }
}

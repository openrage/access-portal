<?php

declare(strict_types=1);

namespace Throughline\V1\Handoff;

use Throughline\V1\Audit\BoundaryAuditVocabulary;
use Throughline\V1\Contract\Sdc\Envelope;
use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * The unit of work crossing the v1 ingress→landing internal boundary.
 *
 * Carries the server-asserted tenant (taken from the upstream
 * {@see \Throughline\V1\Ingress\VerifiedIngress}, NEVER from the
 * envelope's claim, NEVER the no-tenant sentinel), the authenticated
 * Agent identity, the principal class (Agent literal only), the
 * Envelope, and an opaque integrity binding value.
 *
 * The integrity binding is computed by a producer over the parcel's
 * (tenant, principal identity, envelope-id) triple. Its algorithm,
 * its substrate, and its verification are OUT OF SCOPE for this
 * step: the field is accepted as a non-empty string and stored
 * unaltered. The receiver in this step does NOT interpret it; a
 * producer/consumer pair will be added when transport is introduced.
 *
 * Per auth-mechanisms.md §3.3, the parcel's tenant is server-asserted
 * upstream but is treated as a CLAIM at the receiver — re-asserted
 * against current SaaS-held records by {@see HandoffReceiver}, not
 * inherited.
 *
 * Construction fail-closes; on success the parcel is immutable. No
 * setters, no serialization, no I/O, no derivation between fields.
 */
final class HandoffParcel
{
    /**
     * SERVER-ASSERTED tenant scope carried across the v1
     * internal-handoff boundary — re-resolved against SaaS-held
     * records at the receiver (HandoffReceiver) before any
     * downstream consumer sees it as authority.
     */
    public readonly TenantScope $tenant;
    public readonly string $authenticatedPrincipalIdentity;
    public readonly string $principalClass;
    public readonly Envelope $envelope;
    public readonly string $integrityBinding;

    public function __construct(
        TenantScope $tenant,
        string $authenticatedPrincipalIdentity,
        string $principalClass,
        Envelope $envelope,
        string $integrityBinding,
    ) {
        // Tenant-scope validation lives on TenantScope's constructor;
        // the type-system shape here proves it has already happened.

        // A handoff without a server-asserted tenant must not exist;
        // the audit-only sentinel is forbidden here by construction.
        // Sentinel is still a `string` constant — bridge via `->value`.
        if ($tenant->value === BoundaryAuditVocabulary::NO_TENANT_CONTEXT) {
            throw new HandoffRejected(HandoffRejected::REASON_TENANT_IS_SENTINEL);
        }

        $trimmedPrincipal = trim($authenticatedPrincipalIdentity);
        if ($trimmedPrincipal === '' || $trimmedPrincipal !== $authenticatedPrincipalIdentity) {
            throw new HandoffRejected(HandoffRejected::REASON_EMPTY_FIELD);
        }

        if ($principalClass !== Envelope::PRINCIPAL_CLASS_AGENT) {
            throw new HandoffRejected(HandoffRejected::REASON_PRINCIPAL_CLASS_NOT_AGENT);
        }

        $trimmedIntegrity = trim($integrityBinding);
        if ($trimmedIntegrity === '' || $trimmedIntegrity !== $integrityBinding) {
            throw new HandoffRejected(HandoffRejected::REASON_EMPTY_FIELD);
        }

        $this->tenant                         = $tenant;
        $this->authenticatedPrincipalIdentity = $authenticatedPrincipalIdentity;
        $this->principalClass                 = $principalClass;
        $this->envelope                       = $envelope;
        $this->integrityBinding               = $integrityBinding;
    }
}

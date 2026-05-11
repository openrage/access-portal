<?php

declare(strict_types=1);

namespace Throughline\V1\Audit;

use DateTimeImmutable;
use InvalidArgumentException;
use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * One tenant-local audit record produced at a v1 boundary.
 *
 * Carries the minimum fields a reviewer working inside one tenant
 * alone needs to reconstruct, after the fact, who acted, in what
 * class, against which binding, with what outcome — per
 * v1-foundation-scope.md §3, auth-mechanisms.md §6 and §8,
 * security-charter.md §6, and multi-tenancy-foundation.md §1.
 *
 * Carries no envelope payload, no source data, no cross-tenant
 * reference, no free-form message field, and no operator metadata.
 * Records are tenant-local by construction.
 *
 * Construction fail-closes on missing, empty, wrong-type, or
 * out-of-set values. The record is immutable; there are no setters,
 * no serialization, no I/O.
 */
final class BoundaryAuditRecord
{
    /**
     * Either a server-asserted TenantScope, OR the BoundaryAuditVocabulary
     * no-tenant sentinel for boundaries where no scope was ever resolved
     * (unauthenticated_agent, enrollment_not_found, enrollment_not_found_on_receipt).
     *
     * No other string value is accepted. Consumers MUST type-switch —
     * there is no implicit conversion.
     */
    public readonly TenantScope|string $tenant;
    public readonly string $boundary;
    public readonly string $principalClass;
    public readonly string $authenticatedPrincipalIdentity;
    public readonly string $outcome;
    public readonly string $reasonCode;
    public readonly DateTimeImmutable $occurredAt;

    public function __construct(
        TenantScope|string $tenant,
        string $boundary,
        string $principalClass,
        string $authenticatedPrincipalIdentity,
        string $outcome,
        string $reasonCode,
        DateTimeImmutable $occurredAt,
    ) {
        // Discriminated tenant slot, in order:
        //   1. TenantScope instance → accept (TenantScope's own
        //      constructor has already enforced non-empty/non-padded).
        //   2. string → must be EXACTLY the no-tenant sentinel; any
        //      other string, including empty/whitespace/non-sentinel
        //      literal, is rejected.
        //   3. anything else → rejected. (PHP's union type already
        //      excludes most "anything else" at call time; this branch
        //      defends against future widening only.)
        if (!($tenant instanceof TenantScope)) {
            if (!is_string($tenant) || $tenant !== BoundaryAuditVocabulary::NO_TENANT_CONTEXT) {
                throw new InvalidArgumentException('malformed_audit_record');
            }
        }

        if ($boundary !== BoundaryAuditVocabulary::BOUNDARY_AGENT_AUTHENTICATION
            && $boundary !== BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE
            && $boundary !== BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF
            && $boundary !== BoundaryAuditVocabulary::BOUNDARY_LANDING
        ) {
            throw new InvalidArgumentException('malformed_audit_record');
        }

        if ($principalClass !== BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT) {
            throw new InvalidArgumentException('malformed_audit_record');
        }

        $trimmedPrincipal = trim($authenticatedPrincipalIdentity);
        if ($trimmedPrincipal === '' || $trimmedPrincipal !== $authenticatedPrincipalIdentity) {
            throw new InvalidArgumentException('malformed_audit_record');
        }

        if ($outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED
            && $outcome !== BoundaryAuditVocabulary::OUTCOME_REJECTED
        ) {
            throw new InvalidArgumentException('malformed_audit_record');
        }

        $trimmedReason = trim($reasonCode);
        if ($trimmedReason === '' || $trimmedReason !== $reasonCode) {
            throw new InvalidArgumentException('malformed_audit_record');
        }

        if ($outcome === BoundaryAuditVocabulary::OUTCOME_ACCEPTED
            && $reasonCode !== BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE
        ) {
            throw new InvalidArgumentException('malformed_audit_record');
        }

        if ($outcome === BoundaryAuditVocabulary::OUTCOME_REJECTED
            && $reasonCode === BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE
        ) {
            throw new InvalidArgumentException('malformed_audit_record');
        }

        $this->tenant                         = $tenant;
        $this->boundary                       = $boundary;
        $this->principalClass                 = $principalClass;
        $this->authenticatedPrincipalIdentity = $authenticatedPrincipalIdentity;
        $this->outcome                        = $outcome;
        $this->reasonCode                     = $reasonCode;
        $this->occurredAt                     = $occurredAt;
    }
}

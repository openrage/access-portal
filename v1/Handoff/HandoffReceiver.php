<?php

declare(strict_types=1);

namespace Throughline\V1\Handoff;

use DateTimeImmutable;
use Throwable;
use Throughline\V1\Audit\BoundaryAuditRecord;
use Throughline\V1\Audit\BoundaryAuditVocabulary;
use Throughline\V1\Audit\BoundaryAuditWriter;
use Throughline\V1\Contract\Enrollment\EnrollmentBindingNotFound;
use Throughline\V1\Contract\Enrollment\EnrollmentBindingStore;
use Throughline\V1\Contract\Sdc\Envelope;

/**
 * Pure-logic receiver for v1 ingress→landing handoff parcels with
 * tenant-local audit emission.
 *
 * Re-asserts at the receiver — per auth-mechanisms.md §3.3 and
 * security-charter.md §2.4 — that:
 *
 *   0. the parcel's opaque integrity binding is valid over its
 *      (tenant, authenticated principal identity, envelope id)
 *      tuple, verified via the injected
 *      {@see HandoffIntegrityVerifier} under the same regime
 *      {@see HandoffIntegrityBinder} used to produce it. Integrity
 *      verification is a STRICT PREFIX of the existing check
 *      sequence: without it, every other check below would operate
 *      on an untrusted parcel (security-charter.md §3.2, §4, §5);
 *   1. an EnrollmentBinding exists for the parcel's authenticated
 *      principal identity, resolved against SaaS-held records via
 *      the injected store;
 *   2. the bound principal class and the parcel's principal class
 *      are each the Agent literal and identical to each other —
 *      class-class confusion is malformed by construction
 *      (auth-mechanisms.md §4);
 *   3. the parcel's tenant matches the binding's server-asserted
 *      tenant by exact identity. The parcel's tenant is a CLAIM at
 *      the receiver — even though it was server-asserted upstream,
 *      re-assertion against current SaaS-held records is normative,
 *      not redundant (auth-mechanisms.md §3.3, multi-tenancy-foundation.md
 *      §3, §4).
 *
 * On success returns an {@see AcceptedHandoff} whose tenant value is
 * the BINDING's tenant resolved at receipt, not the parcel's carried
 * value.
 *
 * Every call emits exactly one {@see BoundaryAuditRecord} via the
 * injected {@see BoundaryAuditWriter}, mirroring the IngressVerifier
 * pattern — per v1-foundation-scope.md §3, auth-mechanisms.md §6 and
 * §8, and security-charter.md §6:
 *
 *   - Rejection paths emit BEFORE throwing HandoffRejected. The audit
 *     record's reason code is the same code being thrown; its tenant
 *     is the binding's server-asserted tenant where the binding has
 *     been resolved, the parcel's carried tenant on the integrity
 *     rejection path (the only check that runs before enrollment is
 *     resolved), or {@see BoundaryAuditVocabulary::NO_TENANT_CONTEXT}
 *     on the enrollment_not_found_on_receipt path. The parcel's
 *     carried tenant is NEVER used as the audit tenant once
 *     enrollment has been resolved.
 *   - The accepted path emits AFTER all checks pass and BEFORE
 *     returning, with outcome = accepted and reason code = the
 *     clean-acceptance constant.
 *
 * The writer is contractually fail-closed. This receiver does NOT
 * catch a write failure — an audit failure is a boundary failure and
 * MUST propagate. There is no swallow, no retry, no downgrade.
 *
 * The parcel's {@see HandoffParcel::$integrityBinding} field is now
 * verified at receipt via the injected verifier; the binder/verifier
 * regime is symmetric.
 *
 * Pure logic beyond audit emission. No transport, no queue, no
 * logging, no retry, no fallback store, no catch-all, no defaulting,
 * no alternate code path for any principal class other than Agent.
 */
final class HandoffReceiver
{
    private readonly EnrollmentBindingStore $bindingStore;
    private readonly BoundaryAuditWriter $auditWriter;
    private readonly HandoffIntegrityVerifier $integrityVerifier;

    public function __construct(
        EnrollmentBindingStore $bindingStore,
        BoundaryAuditWriter $auditWriter,
        HandoffIntegrityVerifier $integrityVerifier,
    ) {
        $this->bindingStore      = $bindingStore;
        $this->auditWriter       = $auditWriter;
        $this->integrityVerifier = $integrityVerifier;
    }

    public function receive(HandoffParcel $parcel): AcceptedHandoff
    {
        $occurredAt = new DateTimeImmutable();

        // 0. Re-assert the parcel's opaque integrity binding BEFORE
        //    any other check. Without this, every downstream check
        //    would operate on an untrusted parcel. The catch is
        //    narrow — scoped to the single verifier call — and only
        //    \Throwable from the verifier is caught; nothing else.
        try {
            $this->integrityVerifier->verify(
                $parcel->tenant->value,
                $parcel->authenticatedPrincipalIdentity,
                $parcel->envelope->envelopeId,
                $parcel->integrityBinding,
            );
        } catch (Throwable) {
            // The parcel's carried tenant is used here because
            // enrollment has not yet been re-resolved at this point.
            // It is acceptable ONLY on this path because the
            // integrity verifier just rejected the parcel itself, so
            // no further processing occurs. HandoffParcel
            // construction already forbids the sentinel, so
            // $parcel->tenant is a real tenant identifier.
            $this->auditWriter->write(new BoundaryAuditRecord(
                $parcel->tenant,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                $parcel->authenticatedPrincipalIdentity,
                BoundaryAuditVocabulary::OUTCOME_REJECTED,
                'integrity_binding_invalid',
                $occurredAt,
            ));
            throw new HandoffRejected('integrity_binding_invalid');
        }

        // 1. Re-resolve the server-asserted binding for the carried
        //    principal identity. Only EnrollmentBindingNotFound is
        //    caught; nothing else.
        try {
            $binding = $this->bindingStore->resolveForAgent(
                $parcel->authenticatedPrincipalIdentity,
            );
        } catch (EnrollmentBindingNotFound) {
            $this->auditWriter->write(new BoundaryAuditRecord(
                BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                $parcel->authenticatedPrincipalIdentity,
                BoundaryAuditVocabulary::OUTCOME_REJECTED,
                HandoffRejected::REASON_ENROLLMENT_NOT_FOUND_ON_RECEIPT,
                $occurredAt,
            ));
            throw new HandoffRejected(
                HandoffRejected::REASON_ENROLLMENT_NOT_FOUND_ON_RECEIPT,
            );
        }

        // 2. Principal-class re-verification by constant identity.
        //    Both sides must be the Agent literal AND identical to
        //    each other. No cross-accept; no string parsing.
        if ($binding->principalClass !== Envelope::PRINCIPAL_CLASS_AGENT
            || $parcel->principalClass !== Envelope::PRINCIPAL_CLASS_AGENT
            || $binding->principalClass !== $parcel->principalClass
        ) {
            $this->auditWriter->write(new BoundaryAuditRecord(
                $binding->tenant,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                $parcel->authenticatedPrincipalIdentity,
                BoundaryAuditVocabulary::OUTCOME_REJECTED,
                HandoffRejected::REASON_PRINCIPAL_CLASS_MISMATCH_ON_RECEIPT,
                $occurredAt,
            ));
            throw new HandoffRejected(
                HandoffRejected::REASON_PRINCIPAL_CLASS_MISMATCH_ON_RECEIPT,
            );
        }

        // 3. Tenant re-assertion. The parcel's tenant is a CLAIM at
        //    the receiver, not scope; only the binding's tenant is
        //    authority — including in audit, where the record lands
        //    in the binding's tenant, not the parcel's carried one.
        //    Both sides are TenantScope after Step 31 — the type-clean
        //    form is TenantScope::equals(TenantScope).
        if (!$parcel->tenant->equals($binding->tenant)) {
            $this->auditWriter->write(new BoundaryAuditRecord(
                $binding->tenant,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                $parcel->authenticatedPrincipalIdentity,
                BoundaryAuditVocabulary::OUTCOME_REJECTED,
                HandoffRejected::REASON_TENANT_BINDING_MISMATCH_ON_RECEIPT,
                $occurredAt,
            ));
            throw new HandoffRejected(
                HandoffRejected::REASON_TENANT_BINDING_MISMATCH_ON_RECEIPT,
            );
        }

        // 4. Accepted — server-asserted tenant comes from the binding
        //    at receipt, not from the parcel. After Step 31,
        //    AcceptedHandoff takes a TenantScope; pass the instance
        //    directly. After Step 33, BoundaryAuditRecord's tenant slot
        //    is a discriminated TenantScope|string union, so the
        //    binding's TenantScope flows through the audit emission
        //    directly too.
        $accepted = new AcceptedHandoff(
            $binding->tenant,
            $parcel->authenticatedPrincipalIdentity,
            $parcel->envelope,
        );

        $this->auditWriter->write(new BoundaryAuditRecord(
            $binding->tenant,
            BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
            BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
            $parcel->authenticatedPrincipalIdentity,
            BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
            BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
            $occurredAt,
        ));

        return $accepted;
    }
}

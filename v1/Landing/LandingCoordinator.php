<?php

declare(strict_types=1);

namespace Throughline\V1\Landing;

use DateTimeImmutable;
use Throughline\V1\Audit\BoundaryAuditRecord;
use Throughline\V1\Audit\BoundaryAuditVocabulary;
use Throughline\V1\Audit\BoundaryAuditWriter;
use Throughline\V1\Contract\Sdc\Envelope;
use Throughline\V1\Handoff\AcceptedHandoff;

/**
 * Pure-logic coordinator for the v1 landing boundary with
 * tenant-local audit emission.
 *
 * Given an {@see AcceptedHandoff}, re-asserts principal class and
 * tenant scope at the landing receiver — per multi-tenancy-foundation.md
 * §1 ("scope flows in, not out; re-asserted at the receiver") and
 * auth-mechanisms.md §3.3 and security-charter.md §2.4 —
 * constructs a {@see LandingRequest}, invokes the injected
 * {@see EnvelopeLander}, verifies the returned {@see LandedReceipt}'s
 * tenant matches the request's tenant by exact identity, and emits
 * exactly one {@see BoundaryAuditRecord} per call (accepted or
 * rejected), mirroring the {@see \Throughline\V1\Ingress\IngressVerifier}
 * and {@see \Throughline\V1\Handoff\HandoffReceiver} patterns
 * (v1-foundation-scope.md §3; auth-mechanisms.md §6 and §8;
 * security-charter.md §6).
 *
 * The handoff's tenant and principal class are CLAIMS at landing,
 * even though they were server-asserted upstream; re-assertion here
 * is normative, not redundant. The principal class is read from the
 * envelope carried by the handoff — the same Agent-literal constant
 * space used by every other v1 boundary.
 *
 * On {@see LandingRejected} from anywhere in the pipeline
 * (re-assertion, LandingRequest construction, the lander, or the
 * receipt-tenant cross-check), the rejection is audited FIRST against
 * the landing boundary identifier, then re-thrown unchanged. The
 * writer is contractually fail-closed; this coordinator does NOT
 * catch a write failure — an audit failure is a boundary failure and
 * MUST propagate. Only LandingRejected is caught for audit emission.
 *
 * Pure logic beyond audit emission. No transport, no logging, no
 * retry, no fallback lander, no catch-all, no alternate code path
 * for any principal class other than Agent.
 */
final class LandingCoordinator
{
    private readonly EnvelopeLander $lander;
    private readonly BoundaryAuditWriter $auditWriter;

    public function __construct(
        EnvelopeLander $lander,
        BoundaryAuditWriter $auditWriter,
    ) {
        $this->lander      = $lander;
        $this->auditWriter = $auditWriter;
    }

    public function coordinate(AcceptedHandoff $handoff): LandedReceipt
    {
        $occurredAt = new DateTimeImmutable();

        try {
            // 1. Re-assert principal class. AcceptedHandoff carries
            //    the principal class on the envelope; the upstream
            //    boundary already verified it, but re-assertion at
            //    the receiver is normative
            //    (multi-tenancy-foundation.md §1).
            if ($handoff->envelope->principalClass !== Envelope::PRINCIPAL_CLASS_AGENT) {
                throw new LandingRejected('principal_class_mismatch_at_landing');
            }

            // 1b. Re-assert that a server-asserted tenant is present.
            //     The audit-only sentinel is forbidden at landing —
            //     a landing without server-asserted tenant scope must
            //     not exist. After Step 31, $handoff->tenant is a
            //     TenantScope; the sentinel is still a `string`
            //     constant — bridge via `->value`.
            if ($handoff->tenant->value === BoundaryAuditVocabulary::NO_TENANT_CONTEXT) {
                throw new LandingRejected('no_tenant_context_at_landing');
            }

            // 2. Construct the LandingRequest. Any LandingRejected
            //    from its constructor propagates into this try block
            //    and is audited in the catch. After Step 32,
            //    LandingRequest::$tenant is a TenantScope — pass the
            //    handoff's TenantScope through directly.
            $request = new LandingRequest(
                $handoff->tenant,
                $handoff->authenticatedPrincipalIdentity,
                $handoff->envelope->principalClass,
                $handoff->envelope,
            );

            // 3. Invoke the lander. The contract is fail-closed; only
            //    LandingRejected is caught (in the surrounding catch).
            $receipt = $this->lander->land($request);

            // 4. Verify the receipt's tenant equals the request's
            //    tenant by value. Both sides are TenantScope after
            //    Step 32 — the type-clean form is
            //    TenantScope::equals(TenantScope). Guards against an
            //    implementation that quietly lands into a different
            //    scope and reports anything other than the requested
            //    tenant on the receipt.
            if (!$receipt->tenant->equals($request->tenant)) {
                throw new LandingRejected('receipt_tenant_mismatch');
            }

            // Accepted — audit before returning. Tenant on the audit
            // record is the receipt's tenant (== the request's tenant
            // by the check above). After Step 33, BoundaryAuditRecord's
            // tenant slot is a discriminated TenantScope|string union,
            // so the receipt's TenantScope flows through directly.
            $this->auditWriter->write(new BoundaryAuditRecord(
                $receipt->tenant,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
                BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                $handoff->authenticatedPrincipalIdentity,
                BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                $occurredAt,
            ));

            return $receipt;
        } catch (LandingRejected $rejection) {
            // Audit the rejection BEFORE re-throwing. Tenant on the
            // audit record is the handoff's tenant, except where the
            // handoff's tenant equals the no-tenant sentinel (covers
            // the 'no_tenant_context_at_landing' path) — in that case
            // the sentinel itself stands in, preserving tenant-local-
            // by-construction for the record. The sentinel is still
            // a `string` constant (compared via `->value`), and after
            // Step 33 BoundaryAuditRecord's tenant slot is a
            // discriminated TenantScope|string union — so the
            // sentinel-string branch and the handoff's TenantScope
            // both flow through directly.
            $auditTenant = $handoff->tenant->value === BoundaryAuditVocabulary::NO_TENANT_CONTEXT
                ? BoundaryAuditVocabulary::NO_TENANT_CONTEXT
                : $handoff->tenant;

            $this->auditWriter->write(new BoundaryAuditRecord(
                $auditTenant,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
                BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                $handoff->authenticatedPrincipalIdentity,
                BoundaryAuditVocabulary::OUTCOME_REJECTED,
                $rejection->reasonCode(),
                $occurredAt,
            ));

            throw $rejection;
        }
    }
}

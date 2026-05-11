<?php

declare(strict_types=1);

namespace Throughline\V1\Ingress;

use DateTimeImmutable;
use Throughline\V1\Audit\BoundaryAuditRecord;
use Throughline\V1\Audit\BoundaryAuditVocabulary;
use Throughline\V1\Audit\BoundaryAuditWriter;
use Throughline\V1\Contract\Enrollment\EnrollmentBindingNotFound;
use Throughline\V1\Contract\Enrollment\EnrollmentBindingStore;
use Throughline\V1\Contract\Sdc\Envelope;

/**
 * Pure-logic v1 ingress verifier with tenant-local audit emission.
 *
 * Given an already-authenticated Agent identity and an
 * already-constructed Envelope, re-verifies at every envelope — per
 * connector-agent-charter.md §6, auth-mechanisms.md §3.2 and §4, and
 * security-charter.md §3.3 — that:
 *
 *   1. an Agent identity is present (the caller asserts it was
 *      established at an earlier identity boundary; this verifier
 *      refuses to proceed without one);
 *   2. an EnrollmentBinding exists for that identity, resolved against
 *      SaaS-held records via the injected store;
 *   3. the bound principal class and the envelope's principal class
 *      are each the Agent literal and identical to each other —
 *      class-class confusion is malformed by construction
 *      (auth-mechanisms.md §4); operator-class and
 *      internal-service-class are not different acceptance paths, they
 *      are malformed inputs at this boundary;
 *   4. the envelope's tenant CLAIM matches the binding's
 *      server-asserted tenant by exact identity comparison — the
 *      claim is never authority (auth-charter.md §4).
 *
 * On success, returns a VerifiedIngress whose tenant value is the
 * BINDING's tenant, not the envelope's claim.
 *
 * Every call emits exactly one {@see BoundaryAuditRecord} via the
 * injected {@see BoundaryAuditWriter} — per v1-foundation-scope.md §3,
 * auth-mechanisms.md §6 and §8, and security-charter.md §6:
 *
 *   - Rejection paths emit BEFORE throwing IngressRejected. The audit
 *     record's reason code is the same code being thrown; its tenant
 *     is the binding's server-asserted tenant where the binding has
 *     been resolved, or {@see BoundaryAuditVocabulary::NO_TENANT_CONTEXT}
 *     on the pre-resolution paths (unauthenticated_agent,
 *     enrollment_not_found). The envelope's tenant claim is NEVER
 *     used as the audit tenant.
 *   - The accepted path emits AFTER all checks pass and BEFORE
 *     returning, with outcome = accepted and reason code = the
 *     clean-acceptance constant.
 *
 * The writer is contractually fail-closed. This verifier does NOT
 * catch a write failure — an audit failure is a boundary failure and
 * MUST propagate. There is no swallow, no retry, no downgrade.
 *
 * Pure logic beyond audit emission. No transport, no HTTP, no
 * storage, no crypto, no logging, no fallback store, no catch-all,
 * no defaulting, no alternate code path for any principal class
 * other than Agent.
 */
final class IngressVerifier
{
    private readonly EnrollmentBindingStore $bindingStore;
    private readonly BoundaryAuditWriter $auditWriter;

    public function __construct(
        EnrollmentBindingStore $bindingStore,
        BoundaryAuditWriter $auditWriter,
    ) {
        $this->bindingStore = $bindingStore;
        $this->auditWriter  = $auditWriter;
    }

    public function verify(
        string $authenticatedAgentIdentity,
        Envelope $envelope,
    ): VerifiedIngress {
        $occurredAt = new DateTimeImmutable();

        // 1. Authentication must already have occurred upstream.
        if (trim($authenticatedAgentIdentity) === '') {
            // No server-asserted tenant AND no authenticated identity
            // exist yet. The sentinel stands in for both fields so the
            // record remains tenant-local-by-construction and satisfies
            // BoundaryAuditRecord's non-empty-identity invariant.
            $this->auditWriter->write(new BoundaryAuditRecord(
                BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                BoundaryAuditVocabulary::OUTCOME_REJECTED,
                IngressRejected::REASON_UNAUTHENTICATED_AGENT,
                $occurredAt,
            ));
            throw new IngressRejected(IngressRejected::REASON_UNAUTHENTICATED_AGENT);
        }

        // 2. Resolve the server-asserted binding. Only
        //    EnrollmentBindingNotFound is caught; nothing else.
        try {
            $binding = $this->bindingStore->resolveForAgent($authenticatedAgentIdentity);
        } catch (EnrollmentBindingNotFound) {
            $this->auditWriter->write(new BoundaryAuditRecord(
                BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                $authenticatedAgentIdentity,
                BoundaryAuditVocabulary::OUTCOME_REJECTED,
                IngressRejected::REASON_ENROLLMENT_NOT_FOUND,
                $occurredAt,
            ));
            throw new IngressRejected(IngressRejected::REASON_ENROLLMENT_NOT_FOUND);
        }

        // 3. Principal-class re-verification by constant identity. Both
        //    sides must be the Agent literal AND identical to each
        //    other. No cross-accept; no string parsing.
        if ($binding->principalClass !== Envelope::PRINCIPAL_CLASS_AGENT
            || $envelope->principalClass !== Envelope::PRINCIPAL_CLASS_AGENT
            || $binding->principalClass !== $envelope->principalClass
        ) {
            $this->auditWriter->write(new BoundaryAuditRecord(
                $binding->tenant,
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                $authenticatedAgentIdentity,
                BoundaryAuditVocabulary::OUTCOME_REJECTED,
                IngressRejected::REASON_PRINCIPAL_CLASS_MISMATCH,
                $occurredAt,
            ));
            throw new IngressRejected(IngressRejected::REASON_PRINCIPAL_CLASS_MISMATCH);
        }

        // 4. Tenant claim must match the binding's server-asserted
        //    tenant by exact identity. The envelope's claim is never
        //    honored as authority — including in audit, where the
        //    record lands in the binding's tenant, not the claimed one.
        //
        //    Type-clean comparison after Step 26: envelope-side
        //    TenantClaim and binding-side TenantScope are deliberately
        //    incomparable through their public surfaces, so the
        //    comparison crosses via `->value` on both sides. Routing
        //    through `->value` is the explicit boundary between the
        //    two tenant-reference kinds.
        if ($envelope->tenantClaim->value !== $binding->tenant->value) {
            $this->auditWriter->write(new BoundaryAuditRecord(
                $binding->tenant,
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                $authenticatedAgentIdentity,
                BoundaryAuditVocabulary::OUTCOME_REJECTED,
                IngressRejected::REASON_TENANT_BINDING_MISMATCH,
                $occurredAt,
            ));
            throw new IngressRejected(IngressRejected::REASON_TENANT_BINDING_MISMATCH);
        }

        // 5. Accepted — server-asserted tenant comes from the binding.
        //    After Step 27, VerifiedIngress::$tenant is a TenantScope,
        //    so the binding's TenantScope is passed through as-is. After
        //    Step 33, BoundaryAuditRecord's tenant slot is a
        //    discriminated TenantScope|string union, so the binding's
        //    TenantScope flows through the audit emission directly too.
        $verified = new VerifiedIngress(
            $binding->tenant,
            $authenticatedAgentIdentity,
            $envelope,
        );

        $this->auditWriter->write(new BoundaryAuditRecord(
            $binding->tenant,
            BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
            BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
            $authenticatedAgentIdentity,
            BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
            BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
            $occurredAt,
        ));

        return $verified;
    }
}

<?php

declare(strict_types=1);

namespace Throughline\V1\Handoff;

use Throwable;
use Throughline\V1\Audit\BoundaryAuditVocabulary;
use Throughline\V1\Contract\Sdc\Envelope;
use Throughline\V1\Ingress\VerifiedIngress;

/**
 * Pure-logic producer that converts a {@see VerifiedIngress} into a
 * {@see HandoffParcel} for the v1 internal ingress→landing handoff.
 *
 * Re-asserts principal class and tenant-context presence at
 * production — per multi-tenancy-foundation.md §1 ("scope flows in,
 * not out; re-asserted at the receiver") and auth-mechanisms.md
 * §3.3 — then consults the injected {@see HandoffIntegrityBinder}
 * for the opaque integrity-binding value carried on the parcel.
 *
 * The parcel's tenant comes from {@see VerifiedIngress::$tenant}
 * only — the server-asserted tenant the ingress verifier resolved
 * against SaaS-held records. The producer NEVER reads the envelope's
 * tenant claim; envelope content is not authority at this boundary
 * (auth-charter.md §4; v1-foundation-scope.md §3 "no client-asserted
 * scope honored").
 *
 * The producer emits no audit. The receiver already audits the
 * handoff boundary; producing a parcel from an already-audited
 * VerifiedIngress is the same boundary's outbound side, not a new
 * boundary.
 *
 * Pure logic only. No transport, no queue, no serialization, no
 * logging, no retry, no fallback binder, no alternate code path for
 * any principal class other than Agent. No I/O beyond the single
 * binder call.
 */
final class HandoffProducer
{
    private readonly HandoffIntegrityBinder $binder;

    public function __construct(HandoffIntegrityBinder $binder)
    {
        $this->binder = $binder;
    }

    public function produce(VerifiedIngress $verified): HandoffParcel
    {
        // 1. Re-assert principal class against the Agent literal.
        //    VerifiedIngress is already audit-verified upstream, but
        //    re-assertion at the producer is normative
        //    (multi-tenancy-foundation.md §1). Read from the
        //    envelope's principalClass — the same server-asserted
        //    value the upstream verifier pinned to the Agent literal.
        if ($verified->envelope->principalClass !== Envelope::PRINCIPAL_CLASS_AGENT) {
            throw new HandoffRejected('principal_class_mismatch_at_production');
        }

        // 2. Re-assert that a server-asserted tenant is present. A
        //    VerifiedIngress without one must not exist; the
        //    audit-only sentinel is forbidden here by construction.
        //
        //    After Step 27, $verified->tenant is a TenantScope.
        //    BoundaryAuditVocabulary::NO_TENANT_CONTEXT is still a
        //    string constant — compare via `->value`. No TenantScope
        //    sentinel exists; the audit-only sentinel remains a bare
        //    string until BoundaryAuditRecord and BoundaryAuditVocabulary
        //    migrate.
        if ($verified->tenant->value === BoundaryAuditVocabulary::NO_TENANT_CONTEXT) {
            throw new HandoffRejected('no_tenant_context_at_production');
        }

        // 3. Compute the opaque integrity binding over (tenant,
        //    authenticated principal identity, envelope id). The
        //    catch is narrow — scoped to the single binder call —
        //    and any throw is re-thrown as a binding failure with no
        //    side-leakage of which side of the tuple failed. The
        //    HandoffIntegrityBinder contract still takes a string
        //    tenant (Step 12); bridge via `->value`.
        try {
            $integrityBinding = $this->binder->bind(
                $verified->tenant->value,
                $verified->authenticatedAgentIdentity,
                $verified->envelope->envelopeId,
            );
        } catch (Throwable) {
            throw new HandoffRejected('integrity_binding_failed');
        }

        // 4. Construct the parcel. Tenant comes from VerifiedIngress
        //    (server-asserted), NEVER from the envelope's claim. The
        //    Agent-literal principal class is sourced from the same
        //    constant space every other v1 boundary uses, not
        //    re-derived from the envelope. Any HandoffRejected from
        //    the parcel constructor propagates unchanged. After
        //    Step 31, HandoffParcel takes a TenantScope tenant —
        //    pass the TenantScope instance directly, no `->value`.
        return new HandoffParcel(
            $verified->tenant,
            $verified->authenticatedAgentIdentity,
            Envelope::PRINCIPAL_CLASS_AGENT,
            $verified->envelope,
            $integrityBinding,
        );
    }
}

<?php

declare(strict_types=1);

namespace Throughline\V1\Audit;

use Throughline\V1\Contract\Sdc\Envelope;

/**
 * Closed-set vocabulary for v1 boundary audit records.
 *
 * Every v1 audit call site MUST source its boundary identifier,
 * outcome value, clean-acceptance reason, and Agent principal-class
 * literal from these constants. A later verifier compares them by
 * constant identity, never by string parsing at the call site.
 *
 * No method surface, no severity, no category, no source-system names,
 * no operator roles, no free-form fields. Adding a new boundary, a
 * new outcome value, or a new clean-acceptance reason is a deliberate
 * change to this vocabulary, not a convenience at a call site.
 */
final class BoundaryAuditVocabulary
{
    /**
     * The v1 boundaries that produce audit records today, per
     * v1-foundation-scope.md §1:
     *   - Agent authentication outcome.
     *   - Envelope acceptance/rejection at ingress.
     *   - Internal-handoff acceptance/rejection.
     *   - Landing acceptance/rejection.
     *
     * Acceptance vs rejection is carried by the OUTCOME_* constants
     * below, not by splitting the boundary identifier. A reviewer
     * filters by boundary identifier to locate all records at a given
     * v1 boundary; the outcome dimension is orthogonal.
     */
    public const BOUNDARY_AGENT_AUTHENTICATION = 'agent_authentication';
    public const BOUNDARY_INGRESS_ENVELOPE     = 'ingress_envelope';
    public const BOUNDARY_INTERNAL_HANDOFF     = 'internal_handoff';
    public const BOUNDARY_LANDING              = 'landing';

    /** Outcome values — exactly two, by design. */
    public const OUTCOME_ACCEPTED = 'accepted';
    public const OUTCOME_REJECTED = 'rejected';

    /**
     * Reason code for clean acceptance — the only reason value
     * permitted on an accepted record. Rejected records carry the
     * rejection's machine-readable reason code instead.
     */
    public const REASON_CLEAN_ACCEPTANCE = 'clean_acceptance';

    /**
     * The Agent principal-class literal. Defined here against
     * {@see Envelope::PRINCIPAL_CLASS_AGENT} so a verifier can compare
     * a record's principal class to the envelope's principal class by
     * constant identity, not by string parsing.
     */
    public const PRINCIPAL_CLASS_AGENT = Envelope::PRINCIPAL_CLASS_AGENT;

    /**
     * Tenant-reference sentinel for audit records emitted at a v1
     * boundary BEFORE any server-asserted tenant context exists — the
     * `unauthenticated_agent` and `enrollment_not_found` rejection
     * paths at ingress, where authentication or enrollment resolution
     * itself has failed and no SaaS-held binding has supplied a tenant.
     *
     * This is the ONLY tenant value permitted on a pre-resolution
     * rejection record, and it MUST NOT be used as a real tenant
     * identifier anywhere in v1: by construction, real tenant
     * identifiers must not collide with this literal. It is consumed
     * as a sentinel, not as scope; it does not name a tenant whose
     * scope can be bound, written to, or read from.
     */
    public const NO_TENANT_CONTEXT = 'no_tenant_context';

    private function __construct()
    {
    }
}

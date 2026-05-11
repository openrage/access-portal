<?php

declare(strict_types=1);

namespace Throughline\V1\Handoff;

/**
 * Producer-side surface for computing the opaque integrity binding
 * value carried on {@see HandoffParcel}.
 *
 * Implementations are deferred — the exact algorithm, the key
 * custody substrate, and the verifier that will eventually consume
 * the binding are OUT OF SCOPE for this step. This interface is the
 * narrow contract by which {@see HandoffProducer} obtains an opaque
 * binding value over the (tenant, authenticated principal identity,
 * envelope id) tuple, per auth-mechanisms.md §3.3 and
 * security-charter.md §2.4, §3.2, §4.
 *
 * There is no verify method, no rotate method, and no introspection
 * method on this surface — the producer binds; the future consumer
 * that verifies is a separate concern added when transport is
 * introduced.
 */
interface HandoffIntegrityBinder
{
    /**
     * Compute the opaque integrity binding value for one handoff.
     *
     * Implementations MUST:
     *   - return a short non-empty opaque string computed over
     *     ($tenant, $authenticatedPrincipalIdentity, $envelopeId);
     *   - be deterministic for a given input tuple within the
     *     lifetime of a single binding regime;
     *   - throw on inability to compute (key unavailable, malformed
     *     input, etc.). Callers MUST NOT silently proceed when the
     *     binding cannot be produced.
     *
     * Implementations MUST NOT:
     *   - incorporate cross-tenant material — per security-charter.md
     *     §4, no single cryptographic artifact may grant authority
     *     over more than one tenant's content;
     *   - incorporate envelope payload content — the binding is over
     *     identity and scope, not over observation content;
     *   - return an empty string, a default value, or a sentinel;
     *   - leak which side of the tuple caused a failure through the
     *     thrown exception's class, message, or trace.
     *
     * @throws \Throwable on inability to compute. The specific
     *         exception type is left to the implementation; callers
     *         MUST treat any throw as a binding failure.
     */
    public function bind(
        string $tenant,
        string $authenticatedPrincipalIdentity,
        string $envelopeId,
    ): string;
}

<?php

declare(strict_types=1);

namespace Throughline\V1\Handoff;

/**
 * Receiver-side surface for verifying the opaque integrity binding
 * value carried on {@see HandoffParcel}.
 *
 * Implementations are deferred — the exact algorithm, key custody
 * substrate, and binding regime are OUT OF SCOPE for this step. This
 * interface is the narrow contract by which {@see HandoffReceiver}
 * re-asserts that the binding on the parcel is a valid binding under
 * the same regime that {@see HandoffIntegrityBinder} produced it,
 * per auth-mechanisms.md §3.3 and security-charter.md §2.4, §3.2,
 * and §4.
 *
 * The binder and verifier are a symmetric pair — production and
 * receipt of the same regime. There is no rotate method, no
 * introspection method, and no bind method on this surface.
 */
interface HandoffIntegrityVerifier
{
    /**
     * Re-assert that $integrityBindingValue is a valid binding over
     * the (tenant, authenticated principal identity, envelope id)
     * tuple under the same binding regime that
     * {@see HandoffIntegrityBinder::bind()} used to produce it.
     *
     * Returns void on success. Void-or-throw removes "forgot to
     * check the return value" as a failure mode.
     *
     * Implementations MUST:
     *   - throw on any failure — invalid binding, malformed binding
     *     value, key unavailable, regime mismatch, or any input
     *     that does not pass verification;
     *   - treat an empty $integrityBindingValue as invalid and
     *     throw, NOT accept on absence of material.
     *
     * Implementations MUST NOT:
     *   - return a boolean;
     *   - incorporate envelope payload content in verification —
     *     the binding is over identity and scope, not over
     *     observation content;
     *   - consult cross-tenant material — per security-charter.md
     *     §4, no single cryptographic artifact may grant authority
     *     over more than one tenant's content;
     *   - leak which side of the tuple caused a failure through the
     *     thrown exception's class, message, or trace.
     *
     * @throws \Throwable on any verification failure. The specific
     *         exception type is left to the implementation; callers
     *         MUST treat any throw as a verification failure.
     */
    public function verify(
        string $tenant,
        string $authenticatedPrincipalIdentity,
        string $envelopeId,
        string $integrityBindingValue,
    ): void;
}

<?php

declare(strict_types=1);

namespace Throughline\V1\Contract\Enrollment;

/**
 * Server-side resolution surface for {@see EnrollmentBinding}.
 *
 * This interface is the contract by which the v1 ingress boundary will
 * consult SaaS-held enrollment records to determine the one tenant an
 * authenticated Agent identity is bound to — per auth-charter.md §3,
 * §4; auth-mechanisms.md §3.2; and connector-agent-charter.md §6.
 *
 * The store is a query surface only. There is no list, search, write,
 * enumerate, suspend, or revoke method here. Those lifecycle paths
 * belong outside the v1 contract surface and are deferred.
 *
 * Implementations are deferred to a later step. Nothing in v1 wires,
 * registers, autoloads, or invokes this interface yet.
 */
interface EnrollmentBindingStore
{
    /**
     * Resolve the server-asserted binding for the given authenticated
     * Agent identity.
     *
     * The argument is the identity already established by the SaaS at
     * the ingress identity boundary. It is NEVER an envelope-supplied
     * claim, header value, cookie, queue payload, or client hint.
     *
     * Implementations MUST throw {@see EnrollmentBindingNotFound} if
     * no binding exists for the identity, if the binding is ambiguous,
     * if the binding is suspended or revoked, or if it cannot be
     * resolved against SaaS-held records for any other reason.
     *
     * Implementations MUST NEVER:
     *   - return null,
     *   - return a default or placeholder binding,
     *   - return a binding for a different agent identity,
     *   - return a binding whose tenant was inferred from anything
     *     other than SaaS-held enrollment records,
     *   - return a cross-tenant binding.
     *
     * @throws EnrollmentBindingNotFound when no unambiguous, current,
     *         server-asserted binding can be returned.
     */
    public function resolveForAgent(string $agentIdentity): EnrollmentBinding;
}

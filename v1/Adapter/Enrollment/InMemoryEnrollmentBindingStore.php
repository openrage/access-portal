<?php

declare(strict_types=1);

namespace Throughline\V1\Adapter\Enrollment;

use InvalidArgumentException;
use Throughline\V1\Contract\Enrollment\EnrollmentBinding;
use Throughline\V1\Contract\Enrollment\EnrollmentBindingNotFound;
use Throughline\V1\Contract\Enrollment\EnrollmentBindingStore;

/**
 * Dev/test adapter only. NOT a SaaS-side persistent store.
 *
 * Resolves an authenticated Agent identity to its server-asserted
 * {@see EnrollmentBinding}. Tenant scope on the returned binding is
 * the only authority downstream consumers honor (per
 * auth-mechanisms.md §3.2).
 *
 * "One Agent, one tenant" is ASYMMETRIC (connector-agent-charter.md
 * §6): the constraint is on the Agent side. One Agent identity must
 * not bind to two tenants — enforced at construction here by the
 * duplicate-agent-identity check. Two different Agent identities MAY
 * bind to the same tenant; that case is structurally permitted and
 * not rejected.
 *
 * Fail-closed on missing, empty, or duplicate inputs. Throws
 * {@see EnrollmentBindingNotFound} on any inability to resolve. Never
 * returns null, defaults, or alternates. The constructor is the only
 * mutation surface; the store is read-only at runtime.
 *
 * Contract-narrow: the EnrollmentBindingStore interface exposes one
 * method (`resolveForAgent`); this adapter exposes nothing else. No
 * list, no search, no count, no enumerate, no export.
 */
final class InMemoryEnrollmentBindingStore implements EnrollmentBindingStore
{
    /** @var array<string, EnrollmentBinding> */
    private readonly array $bindings;

    /**
     * @param list<EnrollmentBinding> $bindings
     */
    public function __construct(array $bindings)
    {
        $map = [];
        foreach ($bindings as $binding) {
            if (!($binding instanceof EnrollmentBinding)) {
                throw new InvalidArgumentException('invalid_binding_element');
            }
            if (array_key_exists($binding->agentIdentity, $map)) {
                throw new InvalidArgumentException('duplicate_agent_identity');
            }
            $map[$binding->agentIdentity] = $binding;
        }
        $this->bindings = $map;
    }

    public function resolveForAgent(string $agentIdentity): EnrollmentBinding
    {
        if ($agentIdentity === '') {
            throw new EnrollmentBindingNotFound('empty_agent_identity');
        }
        if (!array_key_exists($agentIdentity, $this->bindings)) {
            throw new EnrollmentBindingNotFound('no_binding_for_agent');
        }
        return $this->bindings[$agentIdentity];
    }
}

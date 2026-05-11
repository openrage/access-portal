<?php

declare(strict_types=1);

namespace Throughline\V1\Adapter\Enrollment;

use InvalidArgumentException;
use RuntimeException;
use Throughline\V1\Contract\Enrollment\EnrollmentBinding;
use Throughline\V1\Contract\Enrollment\EnrollmentBindingNotFound;
use Throughline\V1\Contract\Enrollment\EnrollmentBindingStore;
use Throughline\V1\Contract\Storage\StorageFailed;
use Throughline\V1\Contract\Storage\TenantPartitionedStorage;
use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * Layered adapter: implements {@see EnrollmentBindingStore} by
 * delegating per-tenant storage to a
 * {@see TenantPartitionedStorage}. Each authorized tenant has its
 * own enrollment partition; agent-identity → tenant resolution is
 * performed by point-lookup against each authorized tenant's
 * partition in declared order. There is no cross-tenant query path
 * — each substrate call is scoped to exactly one tenant by the
 * storage contract.
 *
 * Per multi-tenancy-foundation.md §4 (defense in depth):
 *   - application-layer scoping is the authorized-tenant list (a
 *     binding's tenant must be in the list at construction; runtime
 *     resolution iterates the list);
 *   - substrate-layer scoping is the storage adapter's responsibility
 *     (per-tenant partition shape).
 *
 * Per connector-agent-charter.md §6: one Agent → one tenant.
 * Construction-time uniqueness on agent identity guarantees
 * first-hit-wins is correct at runtime; the rule is asymmetric, so
 * multiple Agents may share one tenant.
 *
 * Seeding happens once at construction via `storage->put` for each
 * binding. Bindings cannot be added, mutated, or removed after
 * construction; the adapter is read-only at runtime.
 */
final class PersistedEnrollmentBindingStore implements EnrollmentBindingStore
{
    private readonly TenantPartitionedStorage $storage;

    /** @var list<TenantScope> */
    private readonly array $authorizedTenants;

    /**
     * @param TenantPartitionedStorage $storage
     * @param list<TenantScope>        $authorizedTenants frozen at construction
     * @param list<EnrollmentBinding>  $bindings          seeded into the storage at construction
     */
    public function __construct(
        TenantPartitionedStorage $storage,
        array $authorizedTenants,
        array $bindings,
    ) {
        // 1. Validate the authorized-tenant list: every element a
        //    TenantScope; no duplicates by value.
        $seenTenantValues = [];
        foreach ($authorizedTenants as $candidate) {
            if (!($candidate instanceof TenantScope)) {
                throw new InvalidArgumentException('invalid_authorized_tenants');
            }
            if (array_key_exists($candidate->value, $seenTenantValues)) {
                throw new InvalidArgumentException('duplicate_authorized_tenant');
            }
            $seenTenantValues[$candidate->value] = true;
        }

        // 2. Validate the bindings list: every element an
        //    EnrollmentBinding; no duplicate agent identity.
        $seenAgentIdentities = [];
        foreach ($bindings as $binding) {
            if (!($binding instanceof EnrollmentBinding)) {
                throw new InvalidArgumentException('invalid_binding_element');
            }
            if (array_key_exists($binding->agentIdentity, $seenAgentIdentities)) {
                throw new InvalidArgumentException('duplicate_agent_identity');
            }
            $seenAgentIdentities[$binding->agentIdentity] = true;

            // 3. The binding's tenant MUST be in the authorized list.
            if (!array_key_exists($binding->tenant->value, $seenTenantValues)) {
                throw new InvalidArgumentException('binding_tenant_not_authorized');
            }
        }

        // 4. Seed each binding into its tenant's partition. Any
        //    StorageFailed from the storage propagates untouched.
        foreach ($bindings as $binding) {
            $key     = 'enrollment:' . $binding->agentIdentity;
            $payload = [
                'agent_identity' => $binding->agentIdentity,
                'tenant_value'   => $binding->tenant->value,
                'principal_class' => $binding->principalClass,
            ];
            $serialized = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($serialized === false) {
                throw new RuntimeException('enrollment_serialization_failed');
            }
            $storage->put($binding->tenant, $key, $serialized);
        }

        $this->storage           = $storage;
        $this->authorizedTenants = array_values($authorizedTenants);
    }

    public function resolveForAgent(string $agentIdentity): EnrollmentBinding
    {
        if ($agentIdentity === '') {
            throw new EnrollmentBindingNotFound('empty_agent_identity');
        }

        $key = 'enrollment:' . $agentIdentity;

        foreach ($this->authorizedTenants as $candidate) {
            try {
                $raw = $this->storage->get($candidate, $key);
            } catch (StorageFailed $e) {
                // Only 'missing_key' means "not in this tenant; try
                // the next one." Every other StorageFailed reason
                // code (substrate failure, cross-tenant attempt,
                // empty_key) is a hard failure and propagates.
                if ($e->getMessage() === 'missing_key') {
                    continue;
                }
                throw $e;
            }

            $decoded = json_decode($raw, true);
            if (!is_array($decoded)
                || !is_string($decoded['agent_identity'] ?? null)
                || !is_string($decoded['tenant_value'] ?? null)
                || !is_string($decoded['principal_class'] ?? null)
            ) {
                throw new RuntimeException('enrollment_deserialization_failed');
            }

            // Reconstruct via the real constructor. The tenant slot
            // uses the AUTHORIZED $candidate TenantScope instance —
            // not a fresh TenantScope built from the JSON
            // `tenant_value` — preserving the application-layer
            // authority on which TenantScope is in scope here.
            return new EnrollmentBinding(
                $decoded['agent_identity'],
                $candidate,
                $decoded['principal_class'],
            );
        }

        throw new EnrollmentBindingNotFound('no_binding_for_agent');
    }
}

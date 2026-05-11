<?php

declare(strict_types=1);

namespace Throughline\V1\Contract\Storage;

use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * Contract for any persistent substrate that holds tenant-scoped v1
 * content.
 *
 * Every operation takes a {@see TenantScope} as a required parameter
 * and operates ONLY within that scope. There is no method on this
 * contract that resolves, returns, or iterates across more than one
 * tenant — the cross-tenant case is unrepresentable in the type
 * system here, by design.
 *
 * Per multi-tenancy-foundation.md §1: scope flows in, not out. The
 * {@see TenantScope} parameter is the precondition for the read or
 * write; no method on this contract infers scope from the value it
 * would return.
 *
 * Per multi-tenancy-foundation.md §4: defense in depth — application-
 * layer scoping above this interface AND substrate-layer scoping
 * below it. This interface is the application-layer half;
 * implementations MUST enforce the substrate-layer half (row-level
 * security predicate, schema-per-tenant, database-per-tenant,
 * per-tenant bucket — mechanism is the adapter's choice, but the
 * property is normative).
 *
 * Not consumed by IngressVerifier, HandoffReceiver, LandingCoordinator,
 * or V1Pipeline. Consumed by future persistent adapters of the five
 * deferred contracts (e.g., a persistent BoundaryAuditWriter would
 * consume TenantPartitionedStorage internally). The four boundary
 * verifiers continue to consume the deferred-contract interfaces
 * only.
 *
 * All failures throw {@see StorageFailed}.
 */
interface TenantPartitionedStorage
{
    /**
     * Append-or-replace under $tenant only.
     *
     * $key is an opaque ASCII string; this contract attaches no
     * namespacing logic. $value is opaque bytes-as-string; this
     * contract attaches no schema, no parsing, and no validation
     * beyond non-empty key and non-empty value.
     *
     * The {@see TenantScope} parameter is the ONLY authority on
     * partition; no header, no environment variable, no session, no
     * row content, and no caller-supplied hint may override it.
     *
     * Implementations MUST:
     *   - persist the entry INSIDE the scope of $tenant and NOWHERE
     *     ELSE; the cross-tenant case MUST be unreachable at the
     *     substrate layer, not merely filtered;
     *   - throw {@see StorageFailed} on substrate failure
     *     (`'storage_substrate_failure'`) or empty key/value
     *     (`'empty_key'` / `'empty_value'`);
     *   - throw {@see StorageFailed('cross_tenant_attempt')} if the
     *     substrate-layer guard detects any attempt to route the
     *     write to a tenant other than $tenant.
     *
     * Implementations MUST NOT:
     *   - touch any other tenant's data, even transiently;
     *   - silently succeed on a degraded write;
     *   - log $tenant->value, $key, or $value.
     *
     * @throws StorageFailed
     */
    public function put(TenantScope $tenant, string $key, string $value): void;

    /**
     * Read the value under $tenant for the given key.
     *
     * The {@see TenantScope} parameter is the ONLY authority on
     * partition. The lookup MUST be unreachable to any other tenant's
     * row, even if the underlying substrate physically co-locates
     * them.
     *
     * Implementations MUST:
     *   - return the value if and only if it exists under $tenant;
     *   - throw {@see StorageFailed('missing_key')} when no value is
     *     present under $tenant for $key;
     *   - throw {@see StorageFailed('storage_substrate_failure')} on
     *     substrate failure;
     *   - throw {@see StorageFailed('empty_key')} on empty $key;
     *   - throw {@see StorageFailed('cross_tenant_attempt')} if the
     *     substrate-layer guard detects a routing anomaly.
     *
     * Implementations MUST NOT:
     *   - cross-fetch from any other tenant;
     *   - fall back to a "default" tenant on miss;
     *   - log $tenant->value, $key, or the returned value.
     *
     * @throws StorageFailed
     */
    public function get(TenantScope $tenant, string $key): string;

    /**
     * Return the list of keys present under $tenant only.
     *
     * The {@see TenantScope} parameter is the ONLY authority on
     * partition. This method MUST NOT be implemented as "scan
     * everything and filter"; implementations MUST use a
     * substrate-level partition or predicate that makes the
     * cross-tenant case unreachable.
     *
     * Implementations MUST:
     *   - return keys present under $tenant in any deterministic
     *     order (insertion order, sorted order — the contract does
     *     not pin one, but the order MUST NOT leak information about
     *     other tenants);
     *   - throw {@see StorageFailed('storage_substrate_failure')} on
     *     substrate failure;
     *   - throw {@see StorageFailed('cross_tenant_attempt')} if the
     *     substrate-layer guard detects a routing anomaly.
     *
     * Implementations MUST NOT:
     *   - include keys from any other tenant;
     *   - include keys whose tenant cannot be resolved against
     *     $tenant by exact identity;
     *   - log $tenant->value or the returned key list.
     *
     * @return list<string>
     * @throws StorageFailed
     */
    public function keys(TenantScope $tenant): array;
}

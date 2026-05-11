# v1 Contract — Tenant-Partitioned Storage

This directory holds the **tenant-partitioned-storage contract** that every persistent v1 adapter MUST either implement (`TenantPartitionedStorage`) or consume (a persistent adapter of one of the five deferred contracts that sits ON TOP OF a `TenantPartitionedStorage` implementation).

## Mechanism-free

The contract is mechanism-free. No SQL, no filesystem layout, no key-value protocol, no KMS interface, no database driver, and no caching strategy is named here. Implementations pick their substrate — Postgres with row-level security, schema-per-tenant, database-per-tenant, object storage with per-tenant buckets, anything else — as long as the contract's properties hold.

## Scope-flows-in, never out

Every operation takes a `TenantScope` as its first parameter; no method spans more than one tenant; no method returns content from a tenant it was not asked about. There is no enumeration surface, no cross-tenant resolution, no "default tenant" fallback, no `delete`/`truncate`/`tenants`/`count`/`migrate`/`export`/`import`/`scan`/`findByPrefix` method. The cross-tenant case is unrepresentable in the type system here, by design — the same structural move that `TenantClaim` / `TenantScope` made for tenant references.

## Defense in depth

Per `multi-tenancy-foundation.md` §4, tenant scoping is enforced at TWO layers:

- **Application layer (this interface).** Every call requires a `TenantScope`; the cross-tenant case is unrepresentable.
- **Substrate layer (the adapter).** Implementations MUST enforce scoping at the substrate — row-level security predicate, separate connections, separate schemas, separate databases, per-tenant buckets — the adapter chooses the mechanism, but the property is normative. "Scan everything and filter" is forbidden; the cross-tenant case MUST be unreachable, not merely filtered.

## Failure vocabulary

The contract reserves a small fixed reason-code vocabulary on `StorageFailed`:

- `storage_substrate_failure` — substrate-level write or read failure.
- `missing_key` — `get` called on a key not present under the given tenant.
- `cross_tenant_attempt` — detected at the substrate-layer (defense-in-depth guard).
- `empty_key` — `$key` empty string.
- `empty_value` — `$value` empty string on `put`.

Adapters SHOULD reuse these and SHOULD NOT broaden the vocabulary unless a new failure mode is structurally distinct.

## Status

No persistent adapter exists yet. The next Strategist-authorized step picks the first substrate — most likely a Postgres-backed adapter — and lives under `/v1/Adapter/Storage/`. This contract is NOT consumed by `IngressVerifier`, `HandoffReceiver`, `LandingCoordinator`, or `V1Pipeline`; it is consumed by persistent adapters of the five deferred contracts.

# v1 Contract — Tenant-Partitioned Storage

This directory holds the **tenant-partitioned-storage contract** that every persistent v1 adapter MUST either implement (`TenantPartitionedStorage`) or consume (a layered adapter that delegates to a `TenantPartitionedStorage` for substrate-layer scoping while owning its own application-layer scoping).

## Inventory

- `TenantPartitionedStorage.php` — the three-method contract: `put(TenantScope, string $key, string $value): void`, `get(TenantScope, string $key): string`, `keys(TenantScope): array`. Every method takes a `TenantScope` as its required first parameter; no method spans more than one tenant.
- `StorageFailed.php` — `final class StorageFailed extends \RuntimeException`. Single one-arg constructor; the reason code is the entire exception message. The reserved reason-code vocabulary is listed below.

## Type discipline

`TenantPartitionedStorage` has three methods, EVERY one taking `TenantScope` as the FIRST parameter. The contract structurally prohibits cross-tenant queries: no method takes more than one `TenantScope`; no method spans tenants; no method exposes an enumeration surface (`tenants()`, `findByPrefix()`, `scan()`, etc.). The cross-tenant case is unrepresentable in the type system here, by design — the same structural move that `TenantClaim` / `TenantScope` made for tenant references.

## Mechanism-free

The contract is mechanism-free. No SQL, no filesystem layout, no key-value protocol, no KMS interface, no database driver, and no caching strategy is named here. Implementations pick their substrate — schema-per-tenant, database-per-tenant, object storage with per-tenant buckets, row-level security, anything else — as long as the contract's properties hold. Two substrates ship on this branch: `InMemoryTenantPartitionedStorage` (dev/test reference) and `PostgresTenantPartitionedStorage` (production-track; schema-per-tenant `v1_t_<tenant_value>` discipline with the `^[a-z0-9_-]{1,64}$` whitelist).

## Charter contracts

**Defense in depth** (per `multi-tenancy-foundation.md` §4): tenant scoping is enforced at TWO layers.

- **Application layer (this interface).** Every call requires a `TenantScope`; the cross-tenant case is unrepresentable.
- **Substrate layer (the adapter).** Implementations MUST enforce scoping at the substrate — row-level security predicate, separate connections, separate schemas, separate databases, per-tenant buckets — the adapter chooses the mechanism, but the property is normative. "Scan everything and filter" is forbidden; the cross-tenant case MUST be unreachable, not merely filtered. Substrate adapters MUST whitelist the tenant value against `^[a-z0-9_-]{1,64}$` (per the Step 49 / Step 50 substrate-layer guard) and throw `StorageFailed('cross_tenant_attempt')` on rejection.

**Reserved failure vocabulary.** The contract reserves a fixed reason-code set on `StorageFailed`:

- `'storage_substrate_failure'` — substrate-level write or read failure.
- `'missing_key'` — `get` called on a key not present under the given tenant.
- `'cross_tenant_attempt'` — detected at the substrate-layer (defense-in-depth guard).
- `'empty_key'` — `$key` empty string.
- `'empty_value'` — `$value` empty string on `put`.

Substrate adapters MUST reuse these codes; new failure modes require a Strategist-authorized contract change.

## Where this contract is consumed

- **Substrate adapters** (implementations): `/v1/Adapter/Storage/InMemoryTenantPartitionedStorage.php`, `/v1/Adapter/Storage/PostgresTenantPartitionedStorage.php`.
- **Layered adapters** (consumers): `PersistedBoundaryAuditWriter`, `PersistedEnrollmentBindingStore`, `PersistedEnvelopeLander` — each delegates to a `TenantPartitionedStorage` instance for substrate-layer scoping.
- **Composition roots**: `DevPipelineFactory` (build variants `buildFullyPersisted` and `buildOnPostgres`) and `ProductionComposition` (wires three caller-supplied PDOs through three independent `PostgresTenantPartitionedStorage` instances).

NOT consumed by `IngressVerifier`, `HandoffReceiver`, `LandingCoordinator`, or `V1Pipeline`. The four boundary verifiers continue to consume the deferred-contract interfaces directly; layered adapters mediate substrate access.

## Manifest discipline

Every .php file in this directory is listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by `StructuralChecks::checkI_manifestVsDisk`. Adding a contract file requires adding its path to the manifest; removing one requires removing the path. Drift in either direction surfaces immediately as a Check I failure.

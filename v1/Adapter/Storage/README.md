# v1 Adapters — Tenant-Partitioned Storage

This directory holds **adapter implementations** of the `TenantPartitionedStorage` contract defined in `/v1/Contract/Storage/`. Adapters realize the contract over a concrete substrate; they do not modify the contract.

## Current adapters

- **`InMemoryTenantPartitionedStorage`** — the first adapter. **Dev/test reference implementation, NOT a production substrate.** Backed by per-tenant sub-maps in PHP arrays; cross-tenant reads/writes are structurally impossible because no method on the class accepts more than one `TenantScope` and no method enumerates partitions. Fail-closed via `StorageFailed` on empty inputs, missing keys, and substrate failure (the in-memory substrate has no failure mode beyond the input checks).
- **`PostgresTenantPartitionedStorage`** — the production-track persistent adapter. Backed by PostgreSQL via PDO. Substrate-layer tenant scoping uses **schema-per-tenant**: each tenant lives in its own Postgres schema named `v1_t_<tenant_value>`, each schema contains exactly one fixed-shape `kv (k, v, ord)` table. Insertion order is preserved via the `ord` column; replace-under-same-key keeps the original position. The tenant-value whitelist (`^[a-z0-9_-]{1,64}$`) is the substrate-layer defense-in-depth guard.

## Deferred

Persistent and database-backed adapters (Postgres with row-level security, schema-per-tenant, database-per-tenant, object storage with per-tenant buckets, etc.) are **deferred** and MUST NOT be added here until a Strategist step explicitly authorizes one. Each new adapter is its own surgical step; existing adapters are not modified to add features.

## Adapter charter

Adapters in this directory MUST:

- expose **only** the three `TenantPartitionedStorage` interface methods (`put`, `get`, `keys`) as the runtime surface. No diagnostic, enumeration, cross-tenant, `delete`, `truncate`, `count`, or `dump` method.
- be **structurally incapable** of cross-tenant reads — enforcement at construction OR partition shape OR substrate predicate, NEVER by careful coding. "Scan everything and filter" is forbidden.
- NEVER log the tenant value, the key, or the content (per the contract's PHPDoc on each method).
- fail-closed on inability to durably record. MUST NOT swallow substrate failures.
- reuse the reserved `StorageFailed` reason-code vocabulary (`storage_substrate_failure`, `missing_key`, `cross_tenant_attempt`, `empty_key`, `empty_value`); SHOULD NOT broaden it unless a new failure mode is structurally distinct.

## Layering

Layered v1 adapters — a persistent `BoundaryAuditWriter`, `EnrollmentBindingStore`, `EnvelopeLander`, etc. — will, in subsequent Strategist-authorized steps, DELEGATE to a `TenantPartitionedStorage` implementation rather than embed their own substrate logic. The four boundary verifiers (`IngressVerifier`, `HandoffReceiver`, `LandingCoordinator`, `V1Pipeline`) continue to consume the deferred-contract interfaces directly; they NEVER consume `TenantPartitionedStorage`.

## Production-track substrate

`PostgresTenantPartitionedStorage` is the production-track `TenantPartitionedStorage` implementation, backed by PostgreSQL via PDO. Substrate-layer tenant scoping uses **schema-per-tenant** (`v1_t_<tenant>` with a `kv` table per schema) — the Postgres-native realization of the substrate-layer half of multi-tenancy-foundation §4 defense in depth.

The tenant-value whitelist `^[a-z0-9_-]{1,64}$` and `StorageFailed('cross_tenant_attempt')` are the substrate's shared discipline — not Postgres-specific; any future substrate adopts the same constraint at construction.

The three layered adapters (`PersistedBoundaryAuditWriter`, `PersistedEnrollmentBindingStore`, `PersistedEnvelopeLander`) work UNCHANGED on top of this substrate. The adapter does not own PDO lifecycle: the caller passes an open Postgres PDO; the adapter sets `ATTR_ERRMODE = ERRMODE_EXCEPTION` and uses fully-qualified `"schema"."table"` references on every query, so production wiring can leave `search_path` at its default.

Row-level security and other Postgres-specific isolation enhancements remain deferred; they compose with schema-per-tenant rather than replacing it.

The harness's PG block (PG1–PG12) runs only when `V1_VERIFY_PG_DSN` is set, and refuses to run if the DSN names a system database (`postgres`, `template0`, `template1`). Each PG case generates a one-shot run-id, uses tenant names suffixed with that run-id, and drops the schemas it created in a `finally` block — schemas MUST NOT leak across runs.

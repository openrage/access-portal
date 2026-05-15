# v1 Adapters — Storage Substrates

This directory holds **adapter implementations** of the storage substrate contracts. Two contracts are realized here: `TenantPartitionedStorage` (defined in `/v1/Contract/Storage/`) and `SentinelAuditStorage` (defined in `/v1/Contract/Audit/`). Adapters realize their contract over a concrete substrate; they do not modify the contract.

## Inventory

Three substrates are on disk — two implementing `TenantPartitionedStorage`, one implementing `SentinelAuditStorage`:

- **`InMemoryTenantPartitionedStorage`** — direct adapter. **Dev/test reference implementation, NOT a production substrate.** Backed by per-tenant sub-maps in PHP arrays; cross-tenant reads/writes are structurally impossible because no method on the class accepts more than one `TenantScope` and no method enumerates partitions. Fail-closed via `StorageFailed` on empty inputs, missing keys, and substrate failure (the in-memory substrate has no failure mode beyond the input checks).
- **`PostgresTenantPartitionedStorage`** — production-track persistent adapter. Backed by PostgreSQL via PDO. Substrate-layer tenant scoping uses **schema-per-tenant**: each tenant lives in its own Postgres schema named `v1_t_<tenant_value>`; each schema contains exactly one fixed-shape `kv (k, v, ord)` table. Insertion order is preserved via the `ord` column; replace-under-same-key keeps the original position. The tenant-value whitelist (`^[a-z0-9_-]{1,64}$`) is the substrate-layer defense-in-depth guard.
- **`PostgresSentinelAuditStorage`** — production-track persistent adapter implementing `SentinelAuditStorage` (defined in `/v1/Contract/Audit/`). Backed by PostgreSQL via PDO. Substrate-layer shape is a **single flat `v1_sentinel_audit` table** (no schema-per-tenant) — the deliberate distinction from `TenantPartitionedStorage`'s schema-per-tenant design, because the sentinel surface holds records that carry no tenant by construction (the no-tenant-sentinel slot of `BoundaryAuditRecord`, grounded in v1-foundation-scope.md §3). Per `multi-tenancy-foundation.md §4` defense in depth, no tenant-value whitelist is needed: no tenant value reaches SQL — the only string in the tenant slot is `BoundaryAuditVocabulary::NO_TENANT_CONTEXT`, a compile-time constant. A tenant-scoped record offered to this substrate (i.e., `$record->tenant instanceof TenantScope`) is rejected via `StorageFailed('cross_tenant_attempt')`. Insertion order is preserved by the Postgres `SERIAL` id assigned at append (INVARIANTS.md §13). PDO failures, JSON serialization failures, and constructor driver mismatches all collapse to `StorageFailed('storage_substrate_failure')`; `PDOException` never escapes this adapter. Wired via `PersistedSentinelBoundaryAuditWriter` under `SplitBoundaryAuditWriter` in `ProductionComposition::build` (INVARIANTS.md §7; Step 99 graduated the sentinel substrate to production-shipped).

The two `TenantPartitionedStorage` substrates and the one `SentinelAuditStorage` substrate share this directory but **NOT** the interface: tenant-partitioned storage scopes every operation to a single `TenantScope` (substrate-layer half of multi-tenancy defense in depth); sentinel-flat storage holds records that carry no tenant by construction (the no-tenant-sentinel slot of `BoundaryAuditRecord`). The two contracts are STRUCTURALLY DIFFERENT — neither extends nor substitutes for the other — and adapters here implement exactly one of them.

A SQLite-backed dev-environment-persistent substrate was named in prior step plans but is **absent on this branch**. If and when the Strategist authorizes its restoration, the manifest and this README update together.

## Adapter charter

Adapters in this directory MUST:

- expose **only** the three `TenantPartitionedStorage` interface methods (`put`, `get`, `keys`) as the runtime surface. No diagnostic, enumeration, cross-tenant, `delete`, `truncate`, `count`, or `dump` method.
- be **structurally incapable** of cross-tenant reads — enforcement at construction OR partition shape OR substrate predicate, NEVER by careful coding. "Scan everything and filter" is forbidden.
- NEVER log the tenant value, the key, or the content (per the contract's PHPDoc on each method).
- fail-closed on inability to durably record. MUST NOT swallow substrate failures.
- reuse the reserved `StorageFailed` reason-code vocabulary (`storage_substrate_failure`, `missing_key`, `cross_tenant_attempt`, `empty_key`, `empty_value`); SHOULD NOT broaden it unless a new failure mode is structurally distinct.

## Layering

Layered v1 adapters — `PersistedBoundaryAuditWriter`, `PersistedEnrollmentBindingStore`, `PersistedEnvelopeLander` — DELEGATE to a `TenantPartitionedStorage` implementation rather than embed their own substrate logic. The four boundary verifiers (`IngressVerifier`, `HandoffReceiver`, `LandingCoordinator`, `V1Pipeline`) consume the deferred-contract interfaces directly; they NEVER consume `TenantPartitionedStorage`.

The two substrates are **mutually drop-in compatible** from the layered adapters' perspective: none of the layered adapters needs modification to switch substrates. Substrate swap is a composition-root decision (`DevPipelineFactory::buildFullyPersisted` vs `buildOnPostgres`; `ProductionComposition::build`), not an adapter-rewrite.

## Production-track substrate

`PostgresTenantPartitionedStorage` is the production-track `TenantPartitionedStorage` implementation. Substrate-layer tenant scoping uses **schema-per-tenant** (`v1_t_<tenant>` with a `kv` table per schema) — the Postgres-native realization of the substrate-layer half of multi-tenancy-foundation §4 defense in depth.

The tenant-value whitelist `^[a-z0-9_-]{1,64}$` and `StorageFailed('cross_tenant_attempt')` are shared substrate discipline — not Postgres-specific; any future substrate adopts the same constraint at construction.

The adapter does not own PDO lifecycle: the caller passes an open Postgres PDO; the adapter sets `ATTR_ERRMODE = ERRMODE_EXCEPTION` and uses fully-qualified `"schema"."table"` references on every query, so production wiring can leave `search_path` at its default. All failures throw `StorageFailed`; `PDOException` never escapes.

The harness's PG block (PG1–PG12 in `/v1/Verify/BehavioralChecks.php`) runs only when `V1_VERIFY_PG_DSN` is set, and refuses to run if the DSN names a system database (`postgres`, `template0`, `template1`). Each PG case generates a one-shot run-id, uses tenant names suffixed with that run-id, and drops the schemas it created in a `finally` block — schemas MUST NOT leak across runs.

## Manifest discipline

Every .php file in this directory is listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by `StructuralChecks::checkI_manifestVsDisk`. Adding an adapter file requires adding its path to the manifest; removing one requires removing the path. Drift in either direction surfaces immediately as a Check I failure.

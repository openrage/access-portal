# v1 Adapters — Audit

This directory holds **adapter implementations** of the `BoundaryAuditWriter` contract defined in `/v1/Audit/`. Adapters realize the contract for a concrete substrate; they do not modify the contract itself.

## Inventory

- **`InMemoryBoundaryAuditWriter`** — direct adapter. **Dev/test only, NOT for production tenant data.** Append-only in-memory writer; never mutates records; never skips. Exposes one tenant-scoped readback (`recordsForTenant(TenantScope)`) for harness/CI consumers — explicitly NOT a production read path, never consulted by `IngressVerifier`, `HandoffReceiver`, or `LandingCoordinator`.
- **`PersistedBoundaryAuditWriter`** — layered adapter on `TenantPartitionedStorage`. Implements `BoundaryAuditWriter::write` by delegating to a `TenantPartitionedStorage` instance; the storage layer owns substrate-layer scoping, this adapter owns application-layer scoping. **REJECTS no-tenant-sentinel records by design** (`'persisted_writer_rejects_sentinel'`) — `TenantPartitionedStorage` has no partition for "no tenant," and persisting sentinel records would require either a synthetic "system" partition or a cross-tenant ledger, both forbidden by `v1-foundation-scope.md` §3. Exposes the same tenant-scoped readback shape (`recordsForTenant(TenantScope)`) reconstructed from the persisted JSON.
- **`SplitBoundaryAuditWriter`** — fan-out composition. Routes each `BoundaryAuditRecord` to one of two delegate `BoundaryAuditWriter` instances based on the discriminated tenant slot (Step 33): tenant-scoped records → `tenantScopedSink`; no-tenant-sentinel records → `sentinelSink`. Routing is by record SHAPE only; exactly one delegate is called per record; failures propagate untouched. Type-blind to delegates — any pair of `BoundaryAuditWriter` instances may be composed. The canonical dev/test wiring is `tenantScopedSink = PersistedBoundaryAuditWriter` + `sentinelSink = InMemoryBoundaryAuditWriter` (used by `DevPipelineFactory::buildWithSplitAudit`); the production wiring is `tenantScopedSink = PersistedBoundaryAuditWriter` + `sentinelSink = PersistedSentinelBoundaryAuditWriter` (used by `ProductionComposition::build`). Where `PersistedBoundaryAuditWriter` REJECTS sentinel records by design, `PersistedSentinelBoundaryAuditWriter` REJECTS tenant-scoped records by the same symmetric discipline — neither writer can accept the other's slot.
- **`PersistedSentinelBoundaryAuditWriter`** — layered adapter on `SentinelAuditStorage`. Implements `BoundaryAuditWriter::write` by delegating to a `SentinelAuditStorage` instance; the storage layer owns substrate-layer persistence, this adapter owns shape discrimination at the application layer. The canonical production substrate is `PostgresSentinelAuditStorage`, which writes to a single flat sentinel-tagged table — **NOT** schema-per-tenant storage, because no-tenant-sentinel records have no tenant scope to partition on and `v1-foundation-scope.md` §3 forbids a synthetic "system" partition or a cross-tenant ledger. **REJECTS tenant-scoped records by design** (`'cross_tenant_attempt'`) — the symmetric counterpart to `PersistedBoundaryAuditWriter`'s sentinel rejection. Composed with `PersistedBoundaryAuditWriter` under `SplitBoundaryAuditWriter` in the production wiring (`ProductionComposition::build`): tenant-scoped records route to `PersistedBoundaryAuditWriter`, no-tenant-sentinel records route here.

## Adapter charter

Adapters in this directory MUST:

- expose **only** the `BoundaryAuditWriter` interface's `write` method as the runtime production surface. A tenant-scoped readback (e.g. `recordsForTenant(TenantScope)`) is a harness/CI convenience and MUST be tenant-scoped by construction — no cross-tenant read, no enumeration, no `count()`, no bypass for no-tenant-sentinel records.
- be append-only and immutable per record. MUST NOT mutate records, MUST NOT enrich them, MUST NOT skip duplicates.
- fail-closed on inability to durably record. MUST NOT swallow write failures.
- MUST NOT log, MUST NOT persist into a global/shared/cross-tenant ledger, and MUST NOT broaden the contract.

## Layered persistence pattern

`PersistedBoundaryAuditWriter` is the first layered adapter in v1, demonstrating how a `BoundaryAuditWriter` implementation delegates to `TenantPartitionedStorage` rather than embedding its own substrate. The layering pattern is normative across v1: every persistent v1 adapter (`PersistedEnrollmentBindingStore`, `PersistedEnvelopeLander`) implements its deferred contract on top of a `TenantPartitionedStorage` instance and never embeds substrate logic of its own.

A composition wanting to persist tenant-scoped audit while still satisfying sentinel-tagged emissions composes two writers via `SplitBoundaryAuditWriter`: tenant-scoped audit flows to `PersistedBoundaryAuditWriter`, sentinel audit flows to `PersistedSentinelBoundaryAuditWriter` (or, in dev/test, to `InMemoryBoundaryAuditWriter`). Routing is by the discriminated tenant slot only; no field other than tenant is inspected.

## Cross-substrate compatibility

`PersistedBoundaryAuditWriter` works UNCHANGED on top of any `TenantPartitionedStorage` implementation — both `InMemoryTenantPartitionedStorage` (dev/test) and `PostgresTenantPartitionedStorage` (production-track) on this branch. The Step 41/42/43/50 sequence demonstrated this contract-driven layering: the layered adapter does not adapt to a specific substrate.

## Manifest discipline

Every .php file in this directory is listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by `StructuralChecks::checkI_manifestVsDisk`. Adding an adapter file requires adding its path to the manifest; removing one requires removing the path. Drift in either direction surfaces immediately as a Check I failure.

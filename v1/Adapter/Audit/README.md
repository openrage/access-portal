# v1 Adapters — Audit

This directory holds **adapter implementations** of the `BoundaryAuditWriter` contract defined in `/v1/Audit/`. Adapters realize the contract for a concrete substrate; they do not modify the contract itself.

## Current adapters

- **`InMemoryBoundaryAuditWriter`** — the first adapter. **Dev/test only, NOT for production tenant data.** Append-only in-memory writer; never mutates records; never skips. Exposes one tenant-scoped readback (`recordsForTenant(TenantScope)`) for harness/CI consumers — explicitly NOT a production read path, never consulted by IngressVerifier, HandoffReceiver, or LandingCoordinator.
- **`PersistedBoundaryAuditWriter`** — the first **layered** adapter. **Dev/test only, NOT for production tenant data.** Implements `BoundaryAuditWriter::write` by delegating to a `TenantPartitionedStorage` instance; the storage layer owns substrate-layer scoping, this adapter owns application-layer scoping. Rejects no-tenant-sentinel records by throwing. Exposes the same tenant-scoped readback shape (`recordsForTenant(TenantScope)`) reconstructed from the persisted JSON.
- **`SplitBoundaryAuditWriter`** — fan-out composition. Routes each `BoundaryAuditRecord` to one of two delegate `BoundaryAuditWriter` instances based on the discriminated tenant slot from Step 33: tenant-scoped records → `tenantScopedSink`; no-tenant-sentinel-tagged records → `sentinelSink`. Routing is by record SHAPE only; exactly one delegate is called per record; failures propagate untouched. Type-blind to delegates — any pair of `BoundaryAuditWriter` instances may be composed.

## Deferred

Persistent audit substrates (database, append-only log, KMS-bound storage, etc.) are **deferred** and MUST NOT be added to this directory until a Strategist step explicitly authorizes one. New adapters go in this directory next to `InMemoryBoundaryAuditWriter`; existing adapters are not modified to add features. Each new adapter is its own surgical step.

## Adapter charter

Adapters in this directory MUST:

- expose **only** the `BoundaryAuditWriter` interface's `write` method as the runtime production surface. A tenant-scoped readback (e.g. `recordsForTenant(TenantScope)`) is a harness/CI convenience and MUST be tenant-scoped by construction — no cross-tenant read, no enumeration, no `count()`, no bypass for no-tenant-sentinel records.
- be append-only and immutable per record. MUST NOT mutate records, MUST NOT enrich them, MUST NOT skip duplicates.
- fail-closed on inability to durably record. MUST NOT swallow write failures.
- MUST NOT log, MUST NOT persist into a global/shared/cross-tenant ledger, and MUST NOT broaden the contract.

## Layered persistence pattern

`PersistedBoundaryAuditWriter` is the first layered adapter, demonstrating how a deferred-contract adapter delegates to `TenantPartitionedStorage` rather than embedding its own substrate. The layering pattern is **normative** for every future persistent v1 adapter: each persistent `EnrollmentBindingStore`, `EnvelopeLander`, etc. is expected to implement its deferred contract on top of a `TenantPartitionedStorage` instance and to never embed substrate logic of its own.

`PersistedBoundaryAuditWriter` rejects no-tenant-sentinel records by throwing — `TenantPartitionedStorage` has no partition for "no tenant", and persisting sentinel records would require either a synthetic "system" partition (forbidden — the storage contract spans no more than one tenant per call) or a cross-tenant audit table (forbidden by `v1-foundation-scope.md` §3, "no cross-tenant query path"). Sentinel-tagged audit emissions continue to be sunk by `InMemoryBoundaryAuditWriter`, which the dev/test composition continues to use where the no-tenant paths can fire.

A composition wanting to persist ONLY tenant-scoped audit while still satisfying sentinel-tagged emissions composes both writers via `SplitBoundaryAuditWriter`:

- Wire `tenantScopedSink = new PersistedBoundaryAuditWriter(...)` and `sentinelSink = new InMemoryBoundaryAuditWriter()`.
- Routing is by the discriminated tenant slot only; no field other than tenant is inspected.
- Composition with the split writer is OUT OF SCOPE for this step; the dev/test composition root in `/v1/Composition/DevPipelineFactory.php` continues to use `InMemoryBoundaryAuditWriter` until a Strategist step authorizes the integration.

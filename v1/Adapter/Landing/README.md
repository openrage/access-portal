# v1 Adapters — Landing

This directory holds **adapter implementations** of the `EnvelopeLander` contract defined in `/v1/Landing/`. Adapters realize that contract for a concrete substrate; they do not modify the contract.

## Current adapters

- **`InMemoryEnvelopeLander`** — the first adapter. **Dev/test only — NOT for production tenant data.** In-memory, tenant-partitioned, append-only. Exposes one tenant-scoped readback (`landingsForTenant(TenantScope)`) for harness/CI consumers — explicitly NOT a production read path, never consulted by V1Pipeline, LandingCoordinator, or any other v1 component.
- **`PersistedEnvelopeLander`** — the second adapter; **layered**. **Dev/test only — NOT for production tenant data.** Implements `EnvelopeLander::land` by delegating to a `TenantPartitionedStorage` instance. Each landed envelope is serialized to JSON and written under the request's tenant partition; the readback reconstructs the receipt and the envelope via the real `Envelope` constructor so the envelope's own validation is the structural guard against silent storage corruption.

## Deferred

Persistent and tenant-partitioned-storage adapters (database-backed, KMS-encrypted-at-rest, append-only ledger, etc.) are **deferred** and MUST NOT be added to this directory until a Strategist step explicitly authorizes one. New adapters go in this directory next to `InMemoryEnvelopeLander`; existing adapters are not modified to add features. Each new adapter is its own surgical step.

## Adapter charter

Adapters in this directory MUST:

- expose **only** the `EnvelopeLander` interface's `land` method as the runtime production surface. A tenant-scoped readback (e.g. `landingsForTenant(TenantScope)`) is a harness/CI convenience and MUST be tenant-scoped by construction — no cross-tenant read, no enumeration, no `count()`, no flat iteration across tenants.
- partition landings by `TenantScope` at insertion; landing into a scope other than `$request->tenant` is forbidden.
- be append-only and immutable per landing. MUST NOT normalize, parse, transform, reconcile, deduplicate, resolve identity, hash, or interpret the observation payload; the landed content is the envelope as received.
- fail-closed on any inability to record — throw `LandingRejected`. MUST NOT swallow landing failures.
- MUST NOT log, MUST NOT writeback toward any source system / AD / HRIS / REST / file system / database of record by any path, and MUST NOT broaden the contract.

## Layered persistence pattern

`PersistedEnvelopeLander` is the third layered adapter in v1 (audit was first, enrollment was second). It implements `EnvelopeLander` by delegating per-tenant storage to a `TenantPartitionedStorage` instance — the same pattern every future persistent v1 adapter is expected to follow.

The shape closely mirrors `PersistedBoundaryAuditWriter`: append-by-event, JSON-serialized records keyed by `count(keys) + 1` (dev/test-grade only; persistent substrates will use substrate-provided monotonic counters). The readback (`landingsForTenant(TenantScope)`) is interchangeable with `InMemoryEnvelopeLander::landingsForTenant` — same entry shape (`receipt` + `envelope`), same tenant-scoped invariants.

The adapter performs NO normalization, NO parsing, NO identity reasoning, NO writeback toward source. This is a charter property, not an implementation detail: the observation payload round-trips byte-equal through JSON, and the read path reconstructs the envelope via its real constructor so the envelope's own validation surfaces any storage-side corruption rather than masking it.

Persistent substrate adapters (Postgres-backed `TenantPartitionedStorage`, etc.) remain deferred. Once one exists, `PersistedEnvelopeLander` works on top of it without changes.

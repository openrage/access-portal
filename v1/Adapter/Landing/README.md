# v1 Adapters — Landing

This directory holds **adapter implementations** of the `EnvelopeLander` contract defined in `/v1/Landing/`. Adapters realize that contract for a concrete substrate; they do not modify the contract.

## Inventory

- **`InMemoryEnvelopeLander`** — direct adapter. **Dev/test only — NOT for production tenant data.** In-memory, tenant-partitioned, append-only. Exposes one tenant-scoped readback (`landingsForTenant(TenantScope)`) for harness/CI consumers — explicitly NOT a production read path, never consulted by `V1Pipeline`, `LandingCoordinator`, or any other v1 component.
- **`PersistedEnvelopeLander`** — layered adapter on `TenantPartitionedStorage`. Implements `EnvelopeLander::land` by delegating to a `TenantPartitionedStorage` instance. Each landed envelope is serialized to JSON and written under the request's tenant partition; the readback reconstructs the receipt and the envelope via the real `Envelope` constructor so the envelope's own validation is the structural guard against silent storage corruption.

## Payload opacity

The load-bearing invariant for both lander adapters is **payload opacity** (proved by `LA-P3` in the harness): the observation payload round-trips byte-for-byte through the storage substrate. No parsing, no normalization, no transformation, no identity reasoning, no hashing, no field inspection. This is a charter property (per `connector-agent-charter.md` §3 and `product-boundaries.md`), not an implementation detail. The read path reconstructs the envelope via its real constructor so any storage-side corruption surfaces as a constructor rejection rather than being silently masked.

## Adapter charter

Adapters in this directory MUST:

- expose **only** the `EnvelopeLander` interface's `land` method as the runtime production surface. A tenant-scoped readback (e.g. `landingsForTenant(TenantScope)`) is a harness/CI convenience and MUST be tenant-scoped by construction — no cross-tenant read, no enumeration, no `count()`, no flat iteration across tenants.
- partition landings by `TenantScope` at insertion; landing into a scope other than `$request->tenant` is forbidden.
- be append-only and immutable per landing. MUST NOT normalize, parse, transform, reconcile, deduplicate, resolve identity, hash, or interpret the observation payload; the landed content is the envelope as received.
- fail-closed on any inability to record — throw `LandingRejected`. MUST NOT swallow landing failures.
- MUST NOT log, MUST NOT writeback toward any source system / AD / HRIS / REST / file system / database of record by any path, and MUST NOT broaden the contract.

## Layered persistence pattern

`PersistedEnvelopeLander` is the third layered adapter in v1 (audit was first, enrollment was second). It implements `EnvelopeLander` by delegating per-tenant storage to a `TenantPartitionedStorage` instance — the same pattern every persistent v1 adapter follows.

The shape closely mirrors `PersistedBoundaryAuditWriter`: append-by-event, JSON-serialized records keyed by `count(keys) + 1`. The readback (`landingsForTenant(TenantScope)`) is interchangeable with `InMemoryEnvelopeLander::landingsForTenant` — same entry shape (`receipt` + `envelope`), same tenant-scoped invariants.

## Cross-substrate compatibility

`PersistedEnvelopeLander` works UNCHANGED on top of any `TenantPartitionedStorage` implementation — both `InMemoryTenantPartitionedStorage` (dev/test) and `PostgresTenantPartitionedStorage` (production-track) on this branch. The layered adapter does not adapt to a specific substrate; substrate swap is a composition-root decision, not an adapter-rewrite.

## Manifest discipline

Every .php file in this directory is listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by `StructuralChecks::checkI_manifestVsDisk`. Adding an adapter file requires adding its path to the manifest; removing one requires removing the path. Drift in either direction surfaces immediately as a Check I failure.

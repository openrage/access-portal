# v1 Adapters — Enrollment

This directory holds **adapter implementations** of the `EnrollmentBindingStore` contract defined in `/v1/Contract/Enrollment/`. Adapters realize the contract for a concrete substrate (in-memory, database, etc.); they do not modify the contract itself.

## Current adapters

- **`InMemoryEnrollmentBindingStore`** — the first adapter. **Dev/test only, NOT for production tenant data.** Backed by an immutable in-memory map; persistence-free; impossible to leak across tenant scopes by construction. Fail-closed at construction on non-binding elements and duplicate Agent identities; fail-closed at lookup on empty or unknown Agent identity. Throws `EnrollmentBindingNotFound` on any inability to resolve.
- **`PersistedEnrollmentBindingStore`** — the second adapter; **layered**. **Dev/test only, NOT for production tenant data.** Implements `EnrollmentBindingStore` by delegating per-tenant storage to a `TenantPartitionedStorage` instance. Seeds bindings into per-tenant partitions at construction; resolves agent-identity → tenant by point-lookup against each authorized tenant's partition in declared order. First-hit-wins is correct because construction enforces the asymmetric "one Agent, one tenant" rule.

## Deferred

Persistent-store adapters (database-backed, cache-backed, etc.) are **deferred** and MUST NOT be added to this directory until a Strategist step explicitly authorizes one. New adapters go in this directory next to `InMemoryEnrollmentBindingStore`; existing adapters are not modified to add features. Each new adapter is its own surgical step.

## Adapter charter

Adapters in this directory MUST:

- expose **only** the `EnrollmentBindingStore` interface's one method (`resolveForAgent`). No `list`, `search`, `write`, `suspend`, `revoke`, `enumerate`, `count`, `has`, `export`, or any other public method on the public runtime surface.
- accept tenant scope only via `EnrollmentBinding` instances they hold; never accept tenant scope from any other input.
- be fail-closed on absent or ambiguous lookups — throw `EnrollmentBindingNotFound`, never return null, defaults, or alternates.
- NOT log, NOT persist outside their declared substrate, and NOT broaden the contract.

## Layered persistence pattern

`PersistedEnrollmentBindingStore` is the second layered adapter in v1 (audit was first, Step 43). It implements `EnrollmentBindingStore` by delegating per-tenant storage to a `TenantPartitionedStorage` instance — the same pattern every future persistent v1 adapter is expected to follow.

The structural challenge: `EnrollmentBindingStore::resolveForAgent(string)` takes a bare authenticated Agent identity; `TenantPartitionedStorage` requires a `TenantScope` per call (the cross-tenant case is unrepresentable in its type system by design). The adapter reconciles these without introducing a cross-tenant scan, a global index, or an "all tenants" enumeration:

- An **explicit, frozen authorized-tenant list** is supplied at construction. Every seeded binding's tenant MUST be in that list (construction-time guard); resolution iterates the list in declared order and performs one point-lookup per authorized tenant via the storage contract.
- Each substrate call is scoped to exactly one tenant by the storage contract; no call returns content from any tenant other than the one named. The cumulative pattern is "ask each authorized tenant in turn whether they have this Agent" — NOT "ask the storage which tenant has this Agent". The distinction is enforced by the storage contract itself.
- The asymmetric "one Agent, one tenant" rule (`connector-agent-charter.md` §6) is enforced at construction. First-hit-wins is correct because a second hit cannot exist.

Persistent substrate adapters (Postgres-backed `TenantPartitionedStorage`, etc.) remain deferred. Once one exists, `PersistedEnrollmentBindingStore` works on top of it without changes.

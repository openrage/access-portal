# Tenant Isolation

**Status:** Authoritative for SaaS architecture.
**Applies to:** every code path that touches tenant-scoped data in the new
multi-tenant core.

## Why This Document Exists

In a single-tenant pilot, "did we filter by org?" is a code-review concern.
In multi-tenant SaaS, a missing predicate is a customer-data breach. This
document defines the layered defense the new architecture relies on, and
the rules a reviewer applies to any new repository.

## Layered Defense

Three layers, each independent. A single layer holding does not excuse the
others; a single layer failing does not breach isolation.

### Layer 1 — `App\Tenancy\TenantContext` (app session)

- Final, immutable, readonly. UUID format validated at construction.
- Resolved per request by `TenantContextProvider::forRequest()` from
  request attributes set by the authentication middleware. Resolved per
  background job by `TenantContextProvider::forBackgroundJob()` using a
  caller-supplied tenant id and an injected slug resolver.
- **No fallback to a "default" tenant under any circumstance.** Missing
  context is a hard error (`MissingTenantContextException`).
- **No tenant-global state.** No statics, no singletons, no service-locator
  shortcuts. The context flows through constructor injection.

This layer's job: make the current tenant unambiguous and impossible to
forget. If a class needs tenant scope, it asks for `TenantContext` in its
constructor. There is no other supported way to learn the current tenant.

### Layer 2 — `App\Tenancy\TenantScopedRepository` (data-access discipline)

- Abstract base class. Every repository touching tenant-scoped tables
  extends it.
- Constructor takes `PDO`, `TenantContext`, and a PSR-3 `LoggerInterface`.
- `scopedQuery($sql, $params)` auto-binds `:tenant_id`. A caller that
  attempts to override `tenant_id` with a different value is logged and
  rejected via `CrossTenantAccessException`.
- `scopedInsert($table, $data)` injects `tenant_id` into every insert.
  Same override-rejection rule.
- `assertOwned($table, $id)` verifies a row exists and belongs to the
  current tenant before allowing update/delete. Misses and cross-tenant
  hits are logged and raise `CrossTenantAccessException`.

This layer's job: make tenant-scoping the path of least resistance for
repository authors. Forgetting to scope a query requires writing more
code, not less.

### Layer 3 — PostgreSQL Row-Level Security (database backstop)

- See `migrations/saas/001_row_level_security.sql`.
- Every tenant-scoped table has RLS enabled and forced.
- Policy `tenant_isolation` filters rows on
  `tenant_id = current_setting('app.tenant_id')::uuid` for both `USING`
  and `WITH CHECK`.
- The application connects as a non-superuser role (`kcc_app`). Direct
  table access is revoked from `PUBLIC`; the role gets only DML.
- `set_tenant_context(uuid)` is `SECURITY DEFINER` and is the only way
  the app sets `app.tenant_id`. It is called once per connection-borrow
  / request lifecycle.

This layer's job: when layers 1 and 2 fail — a hand-written query, a
forgotten predicate, an analytics endpoint — the database still refuses
to return rows from other tenants. RLS is the last line.

## Defense in Depth: Why All Three

Each layer has a distinct failure mode. They do not protect against the
same things, so they do not fail together.

| Failure mode                                      | L1 catches | L2 catches | L3 catches |
| ------------------------------------------------- | :--------: | :--------: | :--------: |
| Code reads tenant from a static / global          |     ✓      |            |            |
| Repo forgets `WHERE tenant_id = ?`                |            |     ✓      |     ✓      |
| Hand-written SQL bypassing the repository         |            |            |     ✓      |
| Background job dispatched without tenant id       |     ✓      |            |            |
| Compromised query path (e.g., reporting export)   |            |            |     ✓      |
| Caller passes another tenant's id into a method   |            |     ✓      |     ✓      |
| Update/delete keyed by id without ownership check |            |     ✓      |     ✓      |

L1 enforces that a tenant is **chosen explicitly**. L2 enforces that
queries **carry the tenant**. L3 enforces that the database **honors the
tenant** regardless of what the query said.

## Per-Tenant Encryption Key Separation

Field-level encryption keys are tenant-scoped, derived from a tenant root
key held in the SaaS KMS. No tenant can decrypt another tenant's
ciphertext even with full database read. **Forward reference: Phase 4
(`docs/architecture/tenant-key-separation.md`).** Until that phase lands,
no field-level encryption is implemented; tenant-scoped tables rely on
layers 1–3 for confidentiality.

## Cross-Tenant Query Rule

**There is no such thing as a single SQL query that spans tenants.**

- No `WHERE tenant_id IN (...)` over multiple tenants.
- No platform-admin "see everything" view that joins across tenants in
  one statement.
- No reporting query that aggregates across tenants in the database.

When the platform genuinely needs cross-tenant work (org-wide rollups,
internal billing, support tooling), it is implemented in `src/Org/`
services as a **fan-out**: iterate tenants, set `app.tenant_id` per
iteration, run the per-tenant query, aggregate in application code.
**Forward reference: Phase 6 (`src/Org/`).**

This is a hard rule. A reviewer who sees a query that joins or aggregates
across tenants rejects the change.

## Reviewer Checklist for Any New Repository

Before approving a PR that adds or modifies a repository, confirm every
item below. If any answer is "no", the PR is not ready.

1. Does the class extend `TenantScopedRepository`?
2. Does it accept `TenantContext` and `LoggerInterface` only via the base
   constructor (no setter injection, no defaulting)?
3. Does every read go through `scopedQuery()`, with `:tenant_id` present
   in the WHERE clause?
4. Does every insert go through `scopedInsert()`?
5. Does every update or delete that targets a row by id call
   `assertOwned()` first?
6. Are all SQL strings free of any `tenant_id IN (...)` constructs that
   span multiple tenants?
7. Are all touched tables listed in
   `migrations/saas/001_row_level_security.sql` (or a successor) with
   RLS enabled, forced, and the `tenant_isolation` policy attached?
8. For any new tenant-scoped table, is `tenant_id uuid NOT NULL` present
   and indexed?
9. For background jobs that call this repository, is the entry point
   using `TenantContextProvider::forBackgroundJob()` — never a static
   accessor or a "current tenant" service locator?
10. For tests: is there at least one test that asserts a query for
    tenant A returns nothing when only tenant B's rows exist?

If a class needs to bypass any of the above (e.g., a maintenance tool),
the bypass MUST live in `src/Org/` and MUST be reviewed against the
cross-tenant query rule above.

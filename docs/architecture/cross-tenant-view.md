# Cross-Tenant View (Org-Level Aggregation)

**Status:** Authoritative for SaaS architecture.
**Implements:** ARCHITECTURE_CHECKPOINT §3 — Corporate / Org-level view across
tenants.
**Reviewer rule:** any cross-tenant feature implemented as a single SQL
statement is rejected, regardless of how clean it looks.

## What This Is

The org-level view lets an authorized user see roll-ups across the tenants
they are entitled to. Examples:

- "How many ghost-access findings are open across the 12 facilities I
  oversee?"
- "Which of my tenants has the oldest last-reconciled timestamp?"
- "How many open alerts, by tenant, in the org I administer?"

These questions span tenants by definition. The way we answer them is
**fan-out over tenant-scoped queries**, not a single cross-tenant query.

## The Hard Rule

> A single SQL statement never touches more than one tenant's rows.

This is not a guideline. It is the load-bearing invariant that lets
`docs/architecture/tenant-isolation.md` Layer 3 (RLS) be a real backstop.
The moment a query reads two tenants' rows, the database can no longer
prove tenant isolation, and any bug in the application layer can become a
data-leak vulnerability.

The org-level view honors this rule by:

1. Resolving an `OrgContext` (which tenants this user can see).
2. Looping over those tenants in **application code**.
3. For each tenant: setting the per-session `app.tenant_id` and running a
   tenant-scoped query that RLS pins to that tenant alone.
4. Aggregating the per-tenant results in **application code**.

The aggregator never issues a query without `tenant_id = :t` in its
predicate. RLS would catch a forgotten predicate, but we want the
application code to be self-evidently single-tenant per query.

## Why Not Bypass RLS for "Internal" Queries?

The temptation is to give the org service a higher-privilege role that
bypasses RLS, and write one efficient cross-tenant query. We reject this
for three reasons:

1. **Single source of truth for tenant filtering.** RLS exists so that
   "did I filter by tenant?" is answered by the database, not by code
   review. A bypass role re-introduces the question.
2. **Audit clarity.** Every aggregation is N tenant-scoped queries that
   each appear in the database log with a clear `app.tenant_id` setting.
   A single cross-tenant query loses that signal.
3. **Blast-radius containment.** A bug in a fan-out aggregator returns
   wrong totals. A bug in a cross-tenant query returns another customer's
   row. The latter is materially worse.

## Performance Trade-off (Accepted)

Fan-out is N round-trips for N tenants, plus one for the org-membership
lookup. For a user overseeing 50 tenants, that is 50+1 round-trips per
dashboard load.

We accept this:

- 50 round-trips on a same-region database is in the tens of milliseconds
  with prepared statements and connection pooling.
- The numbers we aggregate are pre-computed (e.g., from
  `reconciliation_results` which is already-summarized state, not raw
  records), so each query is index-bounded and fast.
- If future scale demands further optimization, the answer is **caching
  and pre-aggregation**, not a cross-tenant query. A nightly job per
  tenant can write `org_kpi_cache` rows; the dashboard then fans out
  across the cache rows. Each cache row is still tenant-scoped.

We will not add a cross-tenant materialized view. We will not add a role
that bypasses RLS for the application's hot path.

## Where the Tables Live

Org-level membership is stored in three tables:

- `organizations` — directory of orgs.
- `org_tenants` — which tenants belong to which org.
- `org_user_grants` — which user has which role in which org.

These are deliberately **not** tenant-scoped:

- No `tenant_id` column.
- No RLS policy. RLS is explicitly disabled.
- Direct access is **revoked** from the tenant-scoped role (`kcc_app`).
  Only the org-level role (`kcc_org`) may read or write them.

The application maintains two PDO connections (or one connection with
explicit role switching) so that org-level reads use `kcc_org` and
tenant-scoped reads use `kcc_app` with RLS active.

## What Org-Level Code May NOT Do

- May NOT join `org_tenants` to a tenant-scoped table in a single query.
- May NOT emit a query like
  `SELECT ... FROM reconciliation_results WHERE tenant_id IN (...)`.
- May NOT use `current_setting('app.tenant_id')` outside the per-tenant
  loop body.
- May NOT cache `OrgContext` across users or requests.
- May NOT short-circuit the per-tenant loop via SQL `UNION ALL` of
  per-tenant subqueries — every per-tenant query is a separate statement
  with its own `set_tenant_context()` call.

If a contributor needs to do any of the above, they are doing the wrong
thing for this codebase.

## Reviewer Checklist (Cross-Tenant Features)

Before approving a PR that adds an aggregation across tenants:

1. Does the implementation live under `src/Org/`?
2. Is the OrgContext resolved through `OrgContextProvider`, and does
   the request return 403 on absence?
3. Does the aggregator iterate `accessibleTenantIds` and call
   `set_tenant_context()` once per iteration?
4. Is each per-iteration query single-tenant — i.e., contains
   `WHERE tenant_id = :t`?
5. Is the aggregator's `app.tenant_id` cleared in a `finally` block so a
   throw mid-loop cannot leak a tenant binding into the next caller?
6. Is the action audited via `org.query` log events with `org_id`,
   `user_id`, and `tenants_queried`?
7. For dashboards: are per-tenant rows always shown unmerged when raw
   numbers are displayed? Are sums across tenants explicitly labeled as
   sums?
8. For drill-down: does the handler verify `OrgContext::canSeeTenant()`
   before establishing the tenant session?

If any answer is "no", the PR is not ready. The cleanest single-query
implementation is still wrong here.

## Failure Modes Worth Naming

- **OrgContext with no tenants.** `OrgContext` refuses to construct with
  an empty `accessibleTenantIds`; callers see this as a missing-context
  error rather than a silent zero-row aggregation.
- **Tenant present in `org_tenants` but missing in tenant data.** Fan-out
  emits a zero row; the dashboard renders the tenant with zero counts
  and a `last_reconciled = never` placeholder. This is a real signal,
  not an error.
- **Mid-loop failure.** The `finally` clearing of `app.tenant_id`
  ensures the connection returns to the pool unbound. Reviewers must
  verify this on every aggregator method.
- **Tenant revoked during fan-out.** The loop iterates a snapshot of
  `accessibleTenantIds` taken at OrgContext construction. If a grant is
  revoked mid-request, the user may see one stale row; the next request
  resolves a fresh OrgContext and the row disappears. We accept the
  one-request staleness rather than re-validating per iteration.

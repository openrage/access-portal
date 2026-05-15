# Decision Needed: PD-PG3 and PD-PG4 substrate-vs-directive mismatch

**Step:** 116
**Halted at:** 2026-05-14T (pre-edit, during read-only analysis before any file change)

## Problem

Two of the five PD-PG cases specified in
`ai-workflow/engineer/outbox/step-116-pd-pg-cases.md` cannot produce
`StorageFailed('storage_substrate_failure')` as the directive requires,
because the production substrates auto-recreate the dropped object on
the very next write. The directive's stated reasoning ("ensureSchema /
ensureTable is not invoked on every write") contradicts the substrate
code on disk.

PD-PG1, PD-PG2, and PD-PG5 are unaffected — they use
`pg_terminate_backend()`, which truly kills the PDO connection, and no
auto-recovery is possible.

### PD-PG3 (landing PDO failure via dropped schema)

The directive instructs:

1. Build composition, drive one envelope to landing-success.
2. Execute `$landingPdo->exec('DROP SCHEMA IF EXISTS "v1_t_<tenant>" CASCADE')`.
3. Drive a second envelope.
4. Assert `StorageFailed('storage_substrate_failure')` from the
   landing substrate.

The directive's case-comment justification states:

> "The landing substrate's ensureSchema (CREATE SCHEMA IF NOT EXISTS) is
> not invoked by the lander on every write; instead the schema is
> created at first write."

This claim is incorrect against the substrate on disk.
`PostgresTenantPartitionedStorage::put()`
(`/v1/Adapter/Storage/PostgresTenantPartitionedStorage.php`, line 73)
calls `$this->ensureSchema($tenant)` UNCONDITIONALLY at the top of
every `put()`. `ensureSchema` issues:

- `CREATE SCHEMA IF NOT EXISTS "v1_t_<tenant>"`
- `CREATE TABLE IF NOT EXISTS "v1_t_<tenant>"."kv" (...)`

So after `DROP SCHEMA ... CASCADE` on landingPdo:
- The next envelope's ingress step writes ingress-acceptance audit
  through `auditPdo` → `PostgresTenantPartitionedStorage::put()` →
  `ensureSchema` recreates `v1_t_<tenant>` and `kv` (via the audit PDO)
  → INSERT succeeds.
- The landing step then calls `PersistedEnvelopeLander::land()` →
  `storage->keys()` (returns `[]` after fresh recreation) →
  `storage->put()` on landingPdo → `ensureSchema` (no-op since schema
  already exists) → INSERT succeeds.

Net result: the second envelope completes cleanly. No
`StorageFailed` is raised. The case as specified will fail its
assertion ("expected StorageFailed, got no exception"), turning the
verify suite red against any live Postgres DSN.

Note: even FR-PG1, which the directive cites as the precedent, drops
the per-tenant `kv` *table* (not the schema), and explicitly accepts
that the next write succeeds against a re-created table — the case
asserts only the post-drop record is visible, NOT that StorageFailed is
raised. FR-PG1's case-comment is precise: "Tenant-table drops are
destructive — this case pins the observable behavior, not a recovery
property."

PD-PG3 cannot be implemented as written.

### PD-PG4 (sentinel PDO failure via dropped table)

The directive instructs:

1. Build composition with empty bindings / empty integrity keys.
2. Drive an empty-agent envelope (routes audit to sentinel substrate).
3. Execute `$sentinelPdo->exec('DROP TABLE "v1_sentinel_audit"')`.
4. Drive a second empty-agent envelope.
5. Assert `StorageFailed('storage_substrate_failure')` from the
   sentinel substrate.

Same problem. `PostgresSentinelAuditStorage::append()`
(`/v1/Adapter/Storage/PostgresSentinelAuditStorage.php`, line 73) calls
`$this->ensureTable()` at the top of every append; `ensureTable` runs
`CREATE TABLE IF NOT EXISTS "v1_sentinel_audit" (...)`. After the drop,
the next append recreates the table and the INSERT succeeds.

FR-PG3 is the precedent case for this drop-and-rewrite mechanism, and
it explicitly asserts that the third record *succeeds* against the
recreated table — NOT that StorageFailed is raised. FR-PG3's
case-comment is precise: "PostgresSentinelAuditStorage::ensureTable
re-creates via CREATE TABLE IF NOT EXISTS on the next append, so the
third record commits."

PD-PG4 cannot be implemented as written.

### Scope of the problem

- PD-PG1 (audit PDO via `pg_terminate_backend`): IMPLEMENTABLE AS WRITTEN.
- PD-PG2 (enrollment PDO via `pg_terminate_backend`): IMPLEMENTABLE AS WRITTEN.
- PD-PG3 (landing PDO via DROP SCHEMA): NOT IMPLEMENTABLE AS WRITTEN.
- PD-PG4 (sentinel PDO via DROP TABLE): NOT IMPLEMENTABLE AS WRITTEN.
- PD-PG5 (audit + landing PDOs via `pg_terminate_backend`): IMPLEMENTABLE AS WRITTEN.

## Options

### Option 1 — Halt entirely; surface to Strategist/Engineer for revision.

Strict reading of "stop and surface on uncertainty." Do not write any
of the five PD-PG cases. Wait for a revised directive that either:
- changes PD-PG3 and PD-PG4 to use `pg_terminate_backend()` on the
  relevant PDO (matching PD-PG1/PD-PG2/PD-PG5's mechanism), OR
- changes the assertion to "the drop is auto-healed; assert the
  post-drop record commits and the prior records are gone" (matching
  FR-PG1/FR-PG3's actual semantics), which would prove a different
  (and weaker) property — auto-heal behavior, not failure-domain
  isolation, OR
- chooses some other mechanism (e.g., DROP DATABASE — too destructive;
  REVOKE permissions — possible but introduces a new role-management
  surface area to the harness).

Tradeoff: blocks the step entirely; the Strategist/Engineer must do a
non-trivial substrate-aware rewrite. But it preserves charter
discipline and matches the standing rule "do not interpret 'this is
probably fine' as authorization to proceed."

### Option 2 — Implement PD-PG1/PD-PG2/PD-PG5 (the three implementable cases) and skip PD-PG3/PD-PG4, surface separately.

Write three cases. Leave PD-PG3 and PD-PG4 unwritten. Update the
dispatch list to register only `casePDPG1`, `casePDPG2`, `casePDPG5`.
Update the README's PD bullet to cite only the three implementable
cases.

Tradeoff: delivers partial coverage immediately and unblocks the rest
of the post-v1 hardening workstream. But it leaves the four-PDO
partition property only partially demonstrated at the live-Postgres
level (landing and sentinel slots are not exercised), and creates a
non-contiguous case-number sequence (PD-PG1, PD-PG2, PD-PG5 with no
PD-PG3 or PD-PG4) that future Engineers will have to interpret.

Renumbering (PD-PG1, PD-PG2, PD-PG3 mapped to the three implementable
ones) would be cleaner numerically but loses the structural parallel
with PD1/PD2/PD3/PD4/PD5 (audit/enrollment/landing/sentinel/multi)
that the directive explicitly engineered.

This option also requires me to deviate from the directive's scope
without explicit authorization — exactly the kind of "interpret
generously" move my standing rules prohibit.

### Option 3 — Substitute `pg_terminate_backend()` on landingPdo and sentinelPdo for PD-PG3 and PD-PG4 respectively.

Rewrite PD-PG3 to: build composition, drive one envelope to
landing-success, terminate the landingPdo via `pg_terminate_backend`,
drive a second envelope, assert StorageFailed from the landing
substrate (the terminated PDO cannot be auto-healed by ensureSchema —
the connection itself is gone).

Rewrite PD-PG4 to: build composition with empty bindings, drive an
empty-agent envelope (rejection routes audit to sentinel), terminate
the sentinelPdo, drive a second empty-agent envelope, assert
StorageFailed from the sentinel substrate.

This preserves the directive's intent (four-PDO failure-domain
isolation at the live-Postgres level, one case per PDO slot, plus a
multi-slot case) AND produces case logic that actually works against
the substrate as written. It homogenizes all five PD-PG cases on the
same failure mechanism (`pg_terminate_backend`), which is arguably a
loss in mechanism diversity but a win in correctness and uniformity.

Tradeoff: I would be silently rewriting the directive's specified
failure mechanism for two of five cases. The directive is explicit
about the drop mechanism in the case comments it dictates, and my
standing rules say "do not interpret the directive 'generously' or 'in
spirit.'" Substituting the mechanism is exactly that kind of
interpretation, even if the resulting case is more correct.

## Recommendation

**Option 1 — halt entirely and surface.**

The PD-PG3/PD-PG4 mismatch is not a borderline ambiguity. It is a
direct contradiction between the directive's stated mechanism and the
substrate's observable behavior on disk. The directive's case
comments make a claim about the substrate ("ensureSchema is not
invoked by the lander on every write") that is factually wrong. The
right fix is upstream: the Engineer or Strategist needs to either
choose a different mechanism (likely homogenizing on
`pg_terminate_backend()` per Option 3's logic) or restate the
assertion to match FR-PG-style auto-heal semantics, or skip those two
cases and accept partial coverage.

Option 3 is the most tempting because it produces working cases that
honor the directive's intent, but the cost is that I would be making a
substantive design decision the directive did not authorize. The
Engineer already made one design call this step (the parallel
`pdPgFreshPdo()` vs. extracted helper) and one for PD-PG2 (real
bindings vs. empty bindings). A third design call on the failure
mechanism for PD-PG3 and PD-PG4 belongs to the Engineer, not the
Executor.

Option 2 is also tempting because it delivers partial value, but
shipping three out of five cases without explicit authorization
violates the dispatch-order and numbering contracts the directive
spells out.

## What I Need

A revised directive that either:

1. Changes the failure mechanism for PD-PG3 (landing) and PD-PG4
   (sentinel) to `pg_terminate_backend()` on the respective PDO
   (Option 3's logic), OR
2. Changes the assertion for PD-PG3 and PD-PG4 to match the substrate's
   actual auto-heal behavior (assert the prior records are destroyed
   and the post-drop record commits cleanly — a different property
   than failure-domain isolation, more like FR-PG1/FR-PG3), OR
3. Explicitly authorizes implementing only PD-PG1/PD-PG2/PD-PG5 and
   defers PD-PG3/PD-PG4 to a later step, with explicit dispatch-list
   and README guidance about the case-number gaps, OR
4. Some other mechanism I haven't considered.

Verify suite is currently green; no edits have been made. I have not
touched `BehavioralChecks.php` or `README.md`. Awaiting direction.

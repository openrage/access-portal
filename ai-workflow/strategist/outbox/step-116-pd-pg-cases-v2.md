# Strategist Directive — Step 116 v2 — Live-Postgres PD-PG behavioral cases (revised)

## Workstream
Post-v1 hardening — first implementation step. Closes the deferred
live-Postgres PD coverage carve-out named in `/v1/INVARIANTS.md §15`
(lines 340 and 422) and confirmed in `docs/V1_COMPLETE.md` and
`docs/ARCHITECTURE_CHECKPOINT.md §9`.

This is a revised directive. The original (`step-116-pd-pg-cases.md`) was
kicked back by the Executor at pre-flight because PD-PG3 and PD-PG4
specified a failure mechanism (`DROP SCHEMA` / `DROP TABLE`) that the
substrate auto-heals on the next write, making those cases incapable of
surfacing `StorageFailed`. The original file is preserved as historical
record; this file supersedes it entirely. The Engineer must use THIS file
and ignore `step-116-pd-pg-cases.md` in all downstream prompt rendering.

## What Changed From v1

**PD-PG3 and PD-PG4: failure mechanism changed from drop-schema/drop-table
to `pg_terminate_backend()` on the respective PDO slot.**

Root cause of the kick-back:
- `PostgresTenantPartitionedStorage::put()` calls `ensureSchema($tenant)`
  unconditionally at line 73 of that file on every write. `ensureSchema`
  runs `CREATE SCHEMA IF NOT EXISTS` + `CREATE TABLE IF NOT EXISTS`. A
  `DROP SCHEMA CASCADE` injected on the landing PDO is fully healed by the
  very next write through that same PDO. No `StorageFailed` is raised.
- `PostgresSentinelAuditStorage::append()` calls `ensureTable()` at line 73
  of that file on every append. `ensureTable` runs `CREATE TABLE IF NOT
  EXISTS`. A `DROP TABLE` injected on the sentinel PDO is healed on the next
  append. No `StorageFailed` is raised.
- FR-PG1 and FR-PG3 (which the v1 directive cited as precedent) explicitly
  accept that the third write may succeed via auto-heal — they assert
  "prior records destroyed, post-drop record visible," NOT `StorageFailed`.
  They are auto-heal pin-tests, not failure-domain isolation cases.

Resolution: all five PD-PG cases now use `pg_terminate_backend()` as the
failure injection mechanism. This is the mechanism FR-PG2 uses, and it
produces `StorageFailed('storage_substrate_failure')` reliably because the
terminated session cannot be auto-healed by any `IF NOT EXISTS` guard. The
mild loss in mechanism diversity (PD-PG no longer exercises drop-schema /
drop-table) is acceptable: (1) drop-table auto-heal semantics are already
pinned by FR-PG1 and FR-PG3 at the adapter level; (2) the PD-series goal
is four-PDO failure-domain isolation at the production-composition level,
and `pg_terminate_backend` proves that property directly.

The section comment block that the Engineer/Executor places in
`BehavioralChecks.php` must NOT list "DROP TABLE / DROP SCHEMA" as a
failure mechanism used by PD-PG — that claim was wrong in v1.

## Goal

Add env-gated `PD-PG`-prefixed behavioral cases to
`/v1/Verify/BehavioralChecks.php` that prove four-PDO failure-domain
isolation holds against real Postgres connection-failure mechanisms —
not only the in-file PDO doubles that `PD1`–`PD5` already exercise.
All five cases use `pg_terminate_backend()` on the specific PDO slot
under test. The cases are gated by `V1_VERIFY_PG_DSN`, use a private
`pdPgFreshPdo()` helper (parallel to `frPgFreshPdo()`, never shared with
it), and prove that terminating any single production PDO (audit,
enrollment, landing, or sentinel) surfaces `StorageFailed
('storage_substrate_failure')` from that slot without affecting the other
three PDOs.

Add a `PD-PG` sub-entry to the `PD` prefix entry in
`/v1/Verify/README.md` describing the new series and its env-gate
discipline — matching the CO entry's inline sub-series style (the
FR-PG sub-entry is absent from the README, per Engineer pre-flight
confirmation; CO is the correct model).

At the conclusion of this step, `php v1/Verify/all.php` must exit 0
both with and without `V1_VERIFY_PG_DSN` set. When the env var is
absent, the new cases emit no output and are treated as green.

This step does NOT include the Step 113 documentation refresh
(`/v1/INVARIANTS.md` deferred-list removal). That step remains
downstream: once this step's verify suite is green and committed,
Step 113 can be re-issued per the executor's recommendation in
`ai-workflow/executor/outbox/decision-step-113-pd-pg-cases-absent.md`.

## Applicable Charters and Invariants

- `docs/v1-foundation-scope.md §3`: Invariant 15 is the target. The
  deferred carve-out ("live-Postgres failure-injection … remains a
  future Strategist-authorized step") is hereby authorized for
  closure.
- `/v1/INVARIANTS.md §15`: The explicit authorization sentence at
  line 340 and the parallel sentence at line 422.
- `docs/security-charter.md §5`: Fail-closed posture applies at every
  substrate boundary. PD-PG proves the fail-closed property holds at
  real Postgres connections.
- `docs/multi-tenancy-foundation.md §4`: Substrate failure isolation
  is a multi-tenancy invariant. PD-PG demonstrates the production
  substrate honors it under real failure conditions.
- `/v1/Verify/README.md` (environmental-gates section): Establishes
  the `V1_VERIFY_PG_DSN` gate discipline and env-skip-is-green
  contract. PD-PG must conform exactly.

## Out-of-Scope Charters

- `docs/governance-model.md`: Not relevant. No identity, HR, or
  access-rights logic is touched.
- `docs/connector-agent-charter.md`: Not relevant. No transport or
  agent authentication work.
- `docs/auth-charter.md` / `docs/auth-mechanisms.md`: Not relevant.
- `docs/saas-readiness-charter.md`: Not relevant.
- `docs/usage-awareness-charter.md`: Not relevant.
- `docs/product-boundaries.md`: Not relevant to harness work within
  the established v1 boundary.

## Premises (Engineer should encode as pre-flight)

All premises from v1 remain valid — the Executor confirmed them during
the pre-flight that preceded the kick-back. No files were touched.

1. **PD-PG cases are absent.** `grep -cE '\bPD-?PG[0-9]\b' v1/Verify/BehavioralChecks.php`
   must return 0. Confirmed by executor's pre-flight.

2. **PD1–PD5 are present.** Five `casePD1`–`casePD5` dispatch entries
   and five method definitions exist. Confirmed.

3. **FR-PG pattern is on disk.** `caseFRPG1`–`caseFRPG4` exist, dispatch
   list at lines 234–237, method definitions at lines 7345, 7439, 7539,
   7621. `frPgFreshPdo()` is present. Confirmed.

4. **FR-PG sub-entry is ABSENT from README.md.** The Engineer confirmed
   via pre-flight 1e that FR-PG does not appear in the README. The CO
   entry (not FR-PG) is the correct model for the PD-PG inline sub-entry.
   This corrects the v1 directive's erroneous premise ("parallel to the
   FR-PG sub-entry that already exists there").

5. **Verify suite is green.** `php v1/Verify/all.php` exits 0 with
   `v1 verify: ALL OK`. Confirmed by executor pre-flight.

6. **PRODUCTION_MANIFEST.php does not enumerate harness files.** Check I
   is unaffected. Confirmed.

7. **auto-heal behavior of the substrates.** `PostgresTenantPartitionedStorage::put()`
   calls `ensureSchema()` unconditionally at line 73 (confirmed by source
   read). `PostgresSentinelAuditStorage::append()` calls `ensureTable()` at
   line 73 (confirmed by source read). DROP SCHEMA / DROP TABLE on those
   substrates does NOT produce `StorageFailed`. Do NOT use drop-schema or
   drop-table as failure injection for PD-PG3 or PD-PG4.

## Constraints

- Tier: Tier 2
- Surgical scope: 2 files —
  `/v1/Verify/BehavioralChecks.php` (new PD-PG cases added),
  `/v1/Verify/README.md` (new PD-PG sub-entry in PD series section)
- Code + doc surgical (one code file, one doc file)
- Verify suite stays green throughout: yes — both with and without
  `V1_VERIFY_PG_DSN`; env-skip path must exit 0 cleanly
- Standing constraints from CLAUDE.md apply: pilot untouched, v1
  source (contracts, pipeline, adapters, composition) untouched,
  PRODUCTION_MANIFEST.php not modified
- The cases must not introduce any new v1 exception vocabulary, new
  adapters, new contracts, or changes to production source files.
  All doubles and helpers live only inside `BehavioralChecks.php`.
- Env-skip discipline: when `V1_VERIFY_PG_DSN` is absent, PD-PG
  cases must be silent (no output) and green (no failures). The
  once-emitted `pg_skipped:` line from `pgConnect()` covers all
  env-gated series for the run; PD-PG must not emit a second skip line.

## Case Specifications

### pdPgFreshPdo() helper

Identical in structure and guard logic to `frPgFreshPdo()`. Separate by
design — the two helpers must not be merged or renamed. Insert immediately
before the five case methods, under a section comment:

```
// ===== Per-PDO failure-domain checks — live-Postgres (Step 116) =====
```

The section comment body must accurately describe the mechanism: all five
PD-PG cases use `pg_terminate_backend()` to terminate the test PDO.
It must NOT mention DROP TABLE or DROP SCHEMA as mechanisms used by PD-PG.

### casePDPG1 — audit PDO terminated via pg_terminate_backend

Proves that terminating the audit-slot PDO surfaces `StorageFailed
('storage_substrate_failure')` without affecting the other three slots.

Structure:
- Build `ProductionComposition` with one real `EnrollmentBinding` and
  matching integrity key; use four fresh PDOs (one per slot, each from
  `pdPgFreshPdo()`).
- Drive a valid envelope to landing-success (audit write occurs on the
  audit-slot PDO).
- Terminate the audit-slot PDO: `$auditPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())')`.
- Drive a second envelope; assert `StorageFailed('storage_substrate_failure')`.
- Verify prior audit write is durable via a fresh-PDO readback.
- Cleanup: drop test tenant schema in finally via fresh PDO.

Case comment must state: "PD-PG1 — audit PDO terminated mid-sequence.
`pg_terminate_backend` kills the session; `ensureSchema` cannot recover a
terminated connection; the substrate's narrow PDOException catch converts
the dead-connection error to `StorageFailed('storage_substrate_failure')`.
Prior audit writes are durable (verified via fresh PDO). Other slots
(enrollment, landing, sentinel) are unaffected."

### casePDPG2 — enrollment PDO terminated via pg_terminate_backend

Proves enrollment-slot failure isolation at runtime (not just at
construction time).

Structure:
- Build composition with one real `EnrollmentBinding` and matching
  integrity key; four fresh PDOs. The seeding loop succeeds against the
  live Postgres substrate during `build()`.
- Terminate the enrollment-slot PDO: `pg_terminate_backend(pg_backend_pid())`.
- Drive an envelope whose agent is NOT in the enrollment store (so the
  enrollment lookup path is exercised and hits the terminated PDO).
- Assert `StorageFailed('storage_substrate_failure')`.
- Cleanup: drop test tenant schema in finally via fresh PDO.

Case comment must state: "PD-PG2 uses real bindings (unlike PD2's
empty-bindings approach) because the live Postgres substrate allows
seeding to succeed before the failure is injected; this proves enrollment-
PDO failure-domain isolation at runtime, not only at construction time."

### casePDPG3 — landing PDO terminated via pg_terminate_backend

Proves landing-slot failure isolation. The v1 directive used `DROP SCHEMA`
for this case; that approach was incorrect because `ensureSchema()` is
called unconditionally on every write and auto-heals the drop. This case
MUST use `pg_terminate_backend` instead.

Structure:
- Build composition with one real `EnrollmentBinding` and matching
  integrity key; four fresh PDOs.
- Drive a valid envelope to landing-success.
- Terminate the landing-slot PDO: `$landingPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())')`.
- Drive a second envelope; assert `StorageFailed('storage_substrate_failure')`
  from the landing substrate (the terminated connection cannot be
  auto-healed by `ensureSchema`).
- Cleanup: drop test tenant schema in finally via fresh PDO.

Case comment must state: "PD-PG3 — landing PDO terminated mid-sequence.
`DROP SCHEMA` is NOT used here because `PostgresTenantPartitionedStorage::put()`
calls `ensureSchema()` unconditionally on every write, which auto-heals a
dropped schema and prevents `StorageFailed` from surfacing. `pg_terminate_backend`
terminates the session; the dead connection cannot be recovered; the
substrate's narrow catch converts the resulting PDOException to
`StorageFailed('storage_substrate_failure')`."

### casePDPG4 — sentinel PDO terminated via pg_terminate_backend

Proves sentinel-slot failure isolation. The v1 directive used `DROP TABLE`
for this case; that approach was incorrect because `ensureTable()` is
called unconditionally on every append and auto-heals the drop. This case
MUST use `pg_terminate_backend` instead.

Structure:
- Build composition with empty bindings and empty integrity keys (so the
  seeding loop is a no-op and composition succeeds cleanly).
- Drive an empty-agent envelope (no matching binding; rejection routes
  audit to sentinel substrate via the sentinel-slot PDO).
- Terminate the sentinel-slot PDO: `$sentinelPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())')`.
- Drive a second empty-agent envelope; assert `StorageFailed
  ('storage_substrate_failure')` from the sentinel substrate.
- Cleanup: `DROP TABLE IF EXISTS "v1_sentinel_audit"` in finally via fresh PDO.

Case comment must state: "PD-PG4 — sentinel PDO terminated mid-sequence.
`DROP TABLE` is NOT used here because `PostgresSentinelAuditStorage::append()`
calls `ensureTable()` unconditionally on every append, which auto-heals a
dropped table and prevents `StorageFailed` from surfacing. `pg_terminate_backend`
terminates the session; the substrate's narrow catch converts the resulting
PDOException to `StorageFailed('storage_substrate_failure')`. Uses empty
bindings (like PD4) so the seeding loop is a no-op."

### casePDPG5 — multi-PDO failure: audit + landing slots terminated

Proves the four-PDO partition property holds when two slots fail
simultaneously.

Structure:
- Build composition with one real `EnrollmentBinding` and matching
  integrity key; four fresh PDOs.
- Terminate both the audit-slot PDO and the landing-slot PDO via
  `pg_terminate_backend`.
- Drive an envelope; assert `StorageFailed('storage_substrate_failure')`
  is raised (the exact slot that fires first depends on pipeline order;
  asserting any `StorageFailed` with the correct reason code is sufficient).
- Assert no PHP `Error` or non-`StorageFailed` `Throwable` escapes.
- Assert enrollment and sentinel PDOs remain alive (enrollment lookup
  succeeds, sentinel does not raise unexpectedly).
- Cleanup: drop test tenant schemas in finally via fresh PDO.

Case comment must state: "PD-PG5 mirrors PD5's multi-PDO-failure property
at the Postgres level. Two slots (audit and landing) are terminated via
`pg_terminate_backend`; the pipeline surfaces the first `StorageFailed` it
encounters. Enrollment and sentinel remain operational."

## README.md modification

The instruction from v1 is correct on structure: extend the existing `PD`
bullet inline (do NOT create a new bullet), matching the CO entry's style.

The inline text to append must reference `pg_terminate_backend()` as the
mechanism (not "schema/table drop") and must accurately describe what all
five PD-PG cases do. Suggested language (Engineer may tune for concision):

"Unconditional `PD1`–`PD5`, via in-file PDO doubles. Env-gated
`PD-PG1`–`PD-PG5` promote the same coverage to real Postgres: each of the
four PDO slots (audit, enrollment, landing, sentinel) is exercised by
terminating the slot's session via `pg_terminate_backend()`, proving the
substrate's narrow PDOException catch converts dead-connection errors to
`StorageFailed('storage_substrate_failure')` without affecting the other
slots; `PD-PG5` covers simultaneous two-slot failure (audit + landing).
Gated by `V1_VERIFY_PG_DSN`; env-skip is silent and green, matching the
gate discipline of the PG, SA-PG, CO-PG, and FR-PG series."

Do NOT describe DROP TABLE or DROP SCHEMA as PD-PG mechanisms in the README.

## Dispatch List

In the `run()` dispatch array, immediately after `'casePD5'`, insert:
```
'casePDPG1',
'casePDPG2',
'casePDPG3',
'casePDPG4',
'casePDPG5',
```

## Constraints on What Must NOT Change

All "Do NOT" rules from the v1 Engineer prompt continue to apply. The
complete list:
- Do NOT rename or extract `frPgFreshPdo()`.
- Do NOT touch `caseFRPG1`–`caseFRPG4` or any other existing case.
- Do NOT add any new `use` statement, exception class, interface,
  vocabulary constant, or adapter to `BehavioralChecks.php`.
- Do NOT add a `PD-PG` listing to the Environmental gates section of
  README.md — the existing gate discipline paragraph covers all env-gated
  series.
- Do NOT emit a skip line from any PD-PG case.
- Do NOT add a CHANGELOG entry.
- Do NOT edit any section of README.md other than the PD bullet.
- Do NOT touch `/v1/INVARIANTS.md` — that is Step 113, downstream.
- Do NOT create a new helper file; all doubles and helpers live only
  inside `BehavioralChecks.php`.
- Do NOT modify any production v1 source file under `/v1/Contract/`,
  `/v1/Ingress/`, `/v1/Audit/`, `/v1/Handoff/`, `/v1/Landing/`,
  `/v1/Pipeline/`, `/v1/Adapter/`, `/v1/Composition/`, or
  `/v1/EntryPoint/`.
- Do NOT modify `PRODUCTION_MANIFEST.php`.
- Do NOT touch any pilot path.
- Do NOT use `DROP SCHEMA` or `DROP TABLE` as failure injection for
  any PD-PG case. Those mechanisms auto-heal on the next write;
  they cannot produce `StorageFailed` on the tested substrates.

## Verification After Edit

Same as v1:
- `php v1/Verify/all.php` exits 0 and ends with `v1 verify: ALL OK`.
- `grep -cE 'casePDPG[0-9]' v1/Verify/BehavioralChecks.php` returns 10.
- `grep -cE '\bPD-PG[0-9]\b' v1/Verify/README.md` returns at least 2
  (PD-PG1 and PD-PG5 cited in the extended PD bullet).
- All five composition smokes exit 0 (run or env-skip as appropriate).

## Risks and Tradeoffs

- **Mechanism homogeneity:** All five PD-PG cases now use
  `pg_terminate_backend`. This reduces mechanism diversity compared to
  FR-PG (which uses both drop-table and terminate). The drop-table /
  drop-schema auto-heal behavior is already pinned by FR-PG1 and FR-PG3
  at the adapter level. The PD-series goal is PDO-slot isolation at the
  composition level, not substrate-mechanism enumeration. Homogeneity on
  `pg_terminate_backend` is correct here.

- **pg_terminate_backend on four separate PDOs:** Each case must open
  four fresh PDOs (one per slot) using `pdPgFreshPdo()` to ensure
  terminating one slot's PDO does not affect the shared `pgConnect()`
  cache. The Engineer should verify that `pdPgFreshPdo()` is called once
  per slot (not once shared across all four) in cases that need all four
  slots live before injection.

- **Enrollment PDO seeding-loop behavior (casePDPG2):** The v1 directive
  left this as an open decision. This revision closes it: use real
  bindings, let seeding succeed, then terminate. The case comment must
  document why (see case spec above).

- **No manifest impact:** No new file; manifest is unaffected. Confirmed.

- **Downstream Step 113:** Once this step passes verifier, Step 113
  can be re-issued unchanged. No action needed on Step 113 now.

## Pattern References

Structural pattern: Step 111 (FR → FR-PG promotion). `caseFRPG2`
(lines 7439–7537 in `BehavioralChecks.php`) is the closest pattern
match — all five PD-PG cases now follow the same `pg_terminate_backend`
shape as FR-PG2.

FR-PG1 / FR-PG3 (drop-table auto-heal shape) are explicitly NOT the
pattern for PD-PG3 / PD-PG4. Do not use those cases as templates.

This directive supersedes `step-116-pd-pg-cases.md`. The old file is
historical record; this file is the live directive.

## Open Decisions

None. The mechanism for all five cases is determined. The enrollment
PDO decision is resolved (real bindings). The README model is confirmed
(CO inline extension, not FR-PG sub-entry). Directive is complete.

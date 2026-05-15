# Strategist Directive — Step 116 — Live-Postgres PD-PG behavioral cases

## Workstream
Post-v1 hardening — first implementation step. Closes the deferred
live-Postgres PD coverage carve-out named in `/v1/INVARIANTS.md §15`
(lines 340 and 422) and confirmed in `docs/V1_COMPLETE.md` and
`docs/ARCHITECTURE_CHECKPOINT.md §9`.

## Goal

Add env-gated `PD-PG`-prefixed behavioral cases to
`/v1/Verify/BehavioralChecks.php` that prove four-PDO failure-domain
isolation holds against real Postgres connection-failure mechanisms —
not only the in-file PDO doubles that `PD1`–`PD5` already exercise.
The new cases follow the FR → FR-PG promotion pattern from Step 111:
they are gated by `V1_VERIFY_PG_DSN`, use fresh-PDO helpers (not the
shared `pgConnect()` cache) for the same reason FR-PG uses its own
helper (a terminated session must not poison cached state), and prove
that each of the four production PDOs (audit, enrollment, landing,
sentinel) fails-closed to `StorageFailed('storage_substrate_failure')`
under real Postgres failure injection without affecting operations on
the other three PDOs.

Add a `PD-PG` sub-entry to the `PD` prefix entry in
`/v1/Verify/README.md` describing the new series and its env-gate
discipline — parallel to the FR-PG sub-entry that already exists
there.

At the conclusion of this step, `php v1/Verify/all.php` must exit 0
both with and without `V1_VERIFY_PG_DSN` set. When the env var is
absent, the new cases emit no output and are treated as green
(matching the established env-skip discipline throughout the harness).

This step does NOT include the Step 113 documentation refresh
(`/v1/INVARIANTS.md` deferred-list removal and promotion language).
That step is downstream: once this step's verify suite is green and
committed, Step 113 can be re-issued unchanged per the executor's
recommendation in `ai-workflow/executor/outbox/decision-step-113-pd-pg-cases-absent.md`.

## Applicable Charters and Invariants

- `docs/v1-foundation-scope.md §3`: Invariant 15 is the target. The
  deferred carve-out ("live-Postgres failure-injection … remains a
  future Strategist-authorized step") is hereby authorized for
  closure. The cases prove the four-PDO failure-domain isolation
  property at the Postgres substrate level.
- `/v1/INVARIANTS.md §15`: The explicit authorization sentence at
  line 340 and the parallel sentence at line 422. Both carry the
  deferral this step resolves.
- `docs/security-charter.md §5`: Fail-closed posture applies at every
  substrate boundary. PD-PG proves the fail-closed property holds at
  real Postgres connections, reinforcing the defense-in-depth
  requirement.
- `docs/multi-tenancy-foundation.md §4`: Substrate failure isolation
  is a multi-tenancy invariant. PD-PG demonstrates the production
  substrate honors it under real failure conditions, not only
  simulated ones.
- `/v1/Verify/README.md` (environmental-gates section): Establishes
  the `V1_VERIFY_PG_DSN` gate discipline and env-skip-is-green
  contract. PD-PG must conform to this discipline exactly.

## Out-of-Scope Charters

- `docs/governance-model.md`: Not relevant. No identity, HR, or
  access-rights logic is touched.
- `docs/connector-agent-charter.md`: Not relevant. No transport,
  agent authentication, or on-prem boundary work.
- `docs/auth-charter.md` / `docs/auth-mechanisms.md`: Not relevant.
  No authentication surface is touched.
- `docs/saas-readiness-charter.md`: Not relevant. No SaaS-layer
  surface touched.
- `docs/usage-awareness-charter.md`: Not relevant. No telemetry.
- `docs/product-boundaries.md`: Not relevant to harness work within
  the established v1 boundary.

(Keep Engineer context tight — only the five applicable charters
above need to be loaded.)

## Premises (Engineer should encode as pre-flight)

1. **PD-PG cases are absent today.** Confirm:
   `grep -cE '\bPD-?PG[0-9]\b' v1/Verify/BehavioralChecks.php`
   must return 0. If non-zero, the cases already exist; halt and
   surface.

2. **PD1–PD5 are present.** Confirm the unconditional PD-series
   exists at the lines cited in the Step 113 decision doc
   (search `casePD1` through `casePD5` in `BehavioralChecks.php`).
   This is the baseline the PD-PG series complements.

3. **FR-PG pattern is on disk at Step 111.** Confirm
   `caseFRPG1` through `caseFRPG4` exist in `BehavioralChecks.php`
   and that `frPgFreshPdo()` is the fresh-PDO helper they use. This
   is the structural template PD-PG must parallel.

4. **Verify suite currently green.** Run `php v1/Verify/all.php`
   before any edit; confirm exit 0 with `v1 verify: ALL OK`.

5. **PRODUCTION_MANIFEST.php is not implicated.** No new production
   `.php` file is being added (cases live in the existing
   `BehavioralChecks.php`; the README edit is a markdown file). Check
   I should be unaffected. Confirm the manifest does not enumerate
   harness files under `/v1/Verify/`.

6. **Step 113 directive exists and is valid downstream.** Confirm
   `ai-workflow/executor/outbox/decision-step-113-pd-pg-cases-absent.md`
   exists and that no PD-PG-adjacent documentation has been silently
   added to `/v1/INVARIANTS.md` or `/v1/Verify/README.md` already.
   (If documentation was added without cases, that is a drift
   condition to surface before proceeding.)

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
- The cases must not introduce any new v1 exception vocabulary,
  new adapters, new contracts, or changes to production source files.
  Harness doubles (fresh-PDO helper, any needed test-local state) live
  only inside `BehavioralChecks.php`.
- Env-skip discipline: when `V1_VERIFY_PG_DSN` is absent, PD-PG
  cases must be silent (no output) and green (no failures registered).
  The once-emitted `pg_skipped:` line from `pgConnect()` covers all
  env-gated series for the run; PD-PG must not emit a second skip line.

## Risks and Tradeoffs

- **Fresh-PDO helper design**: The FR-PG precedent uses a private
  `frPgFreshPdo()` helper rather than the shared `pgConnect()` cache
  because FR-PG2 deliberately terminates the session. PD-PG will need
  equivalent isolation if any case terminates or damages a connection.
  The Engineer must decide whether to share `frPgFreshPdo()` (by
  renaming it something non-FR-specific) or add a parallel `pdPgFreshPdo()`
  helper. Either is acceptable; the constraint is that a damaged test
  PDO must not corrupt the shared cache used by PG, SA-PG, and CO-PG
  cases. This is a design choice within the Engineer's scope.

- **What "failure injection" means for PD-PG**: FR-PG uses two
  mechanisms — dropped tables and `pg_terminate_backend()`. For PD-PG,
  the failure modes need to prove isolation across the four PDOs at
  the production-composition level. The most direct approach (paralleling
  FR-PG2: `pg_terminate_backend()` on the test PDO for a specific slot)
  proves session-level failure isolation. Dropped tables (FR-PG1/3
  shape) prove substrate-level write failure isolation. The Engineer
  should choose the minimum set of cases that covers each of the four
  PDO slots (audit, enrollment, landing, sentinel) with at least one
  real-connection failure mechanism per slot, plus at least one
  multi-PDO-failure case. Four single-PDO cases + one multi-PDO case
  (matching PD1–PD5's structure) is the natural target; the Engineer
  may adjust if the mechanism makes certain cases redundant.

- **Enrollment PDO special case**: PD2 (enrollment PDO failure) uses
  empty bindings to avoid the seeding-loop side effect. PD-PG2 may
  need the same discipline, or the test can use a non-empty binding
  set against a real Postgres substrate where the seeding loop
  succeeds before the failure is injected. The Engineer must choose
  which mode proves the isolation property more directly. Document the
  choice in the case comment.

- **No manifest impact if no new file**: Confirm before editing that
  adding PD-PG cases in the existing `BehavioralChecks.php` does not
  require a manifest entry. It does not — harness files are out of
  scope per the README and Check I. But if the Engineer decides a new
  helper file is warranted (which is unlikely and not recommended),
  that would change the manifest and upgrade the scope.

- **Downstream Step 113 dependency**: Once this step passes verifier,
  Step 113 can be re-issued. The strategist has confirmed that the
  Step 113 directive needs no modification — the halted executor
  confirmed it should run unchanged once PD-PG cases exist on disk.

## Pattern References

Structural pattern: Step 111 (FR → FR-PG promotion). The FR-PG cases
in `BehavioralChecks.php` are the exact template: env-gated via
`V1_VERIFY_PG_DSN`, private fresh-PDO helper, try/finally cleanup,
silent env-skip, cases cover individual failure modes + one combined.

Step 113 is the downstream documentation step; this directive is its
prerequisite.

Step numbering: continuing the existing flat sequence (steps 114, 115
completed; this is step 116). The post-v1 hardening workstream does
not get a distinct numbering scheme — it continues the same sequence.

## Open Decisions

- **Fresh-PDO helper**: share `frPgFreshPdo()` (rename/extract) or add
  `pdPgFreshPdo()` in parallel? Either is acceptable. Engineer decides.
  The constraint is that damaging a test PDO must not affect the shared
  cache.

- **Minimum case set**: four single-PDO + one multi-PDO (matching
  PD1–PD5 shape) is the recommendation; Engineer may reduce if a case
  would be mechanically identical to an FR-PG case already present and
  the isolation property is already proven.

No other open decisions. Directive is complete; the above two are
design choices within Engineer scope, not strategic questions requiring
further escalation.

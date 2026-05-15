# Strategist Prompt — from Dreamer — Launch post-v1 hardening: live-Postgres PD coverage

## Goal (as Stated)

Start the post-v1 hardening workstream. First priority is live-Postgres PD
coverage — promoting the deferred property by adding PD-PG behavioral cases
that exercise four-PDO failure-domain isolation via real Postgres
connection-failure mechanisms (revoked permissions, killed sessions), paralleling
the FR → FR-PG promotion at Step 111. This closes the deferred property named
in `/v1/INVARIANTS.md` and parallels the Step 113 documentation step that was
previously halted because the cases hadn't landed yet. The documentation step
is downstream, not part of this dream's scope.

## Workstream Framing

This is the **first step of the post-v1 hardening workstream**, which has not
started before today (2026-05-14). `WHERE_I_AM` confirms the current position:
Step 115 (Storage README hygiene) is the most recent completed step; that and
Step 114 are post-v1 documentation hygiene, not hardening. The post-v1
hardening workstream has no prior steps. The deferred-property being targeted —
live-Postgres PD coverage — is enumerated in `docs/V1_COMPLETE.md` ("Deferred
To Post-V1 Work") and in `docs/ARCHITECTURE_CHECKPOINT.md` §9, and its
deferral is pinned at two sites in `/v1/INVARIANTS.md §15` (final sentence at
line 340: "Live-Postgres failure-injection ... remains a future
Strategist-authorized step"; and the parallel sentence at line 422). The
decision document at `ai-workflow/executor/outbox/decision-step-113-pd-pg-cases-absent.md`
confirms Step 113 halted explicitly because the PD-PG cases had not landed.

## Charter Context

- **`docs/v1-foundation-scope.md` §3 (acceptance invariants)** — Invariant 15
  in `/v1/INVARIANTS.md` is the target: four-PDO failure-domain isolation. The
  deferred carve-out in that invariant names "live-Postgres failure-injection
  (broken sockets, revoked permissions, dropped tables / schemas mid-run)" as
  the out-of-scope remainder. Closing that carve-out is exactly what PD-PG
  cases accomplish.

- **`docs/security-charter.md` §5 (fail-closed posture)** — The fail-closed
  requirement applies at every substrate boundary; PD-PG cases prove the
  fail-closed property holds at real Postgres connections, not only against
  in-file doubles. §5 explicitly requires defense in depth: "application-layer
  cryptographic posture is reinforced by storage-layer ... mechanisms." PD-PG
  is the substrate-layer proof of that property.

- **`docs/multi-tenancy-foundation.md` §4 (defense in depth)** — Substrate
  failure isolation is a multi-tenancy invariant, not just a v1 harness
  concern. PD-PG demonstrates the production substrate honors it under real
  failure conditions.

- **`docs/V1_COMPLETE.md`** — The closure record explicitly lists live-Postgres
  PD coverage as deferred and names it as post-v1 workstream territory.
  Closing it does not reopen v1; it advances hardening.

## Scope Hypothesis

This is likely **one Engineer directive, two to three files changed**. The
structural parallel is the FR → FR-PG promotion at Step 111, which added
env-gated live-Postgres cases to `BehavioralChecks.php` covering the same
layered-adapter failure-isolation property on the Postgres substrate. PD-PG
follows the same pattern: new env-gated cases in `BehavioralChecks.php` under
the `PD-PG` prefix, exercising the four production-composition PDOs under
real Postgres connection-failure injection. The `Verify/README.md` case-prefix
catalog entry for the PD-series will need a sub-entry added. No production
files change; no manifest update is required unless a new file is introduced
(which the FR-PG pattern suggests is unnecessary — cases live in the existing
`BehavioralChecks.php`). Once the PD-PG cases land, Step 113 (the
documentation refresh for `/v1/INVARIANTS.md` and `/v1/Verify/README.md`) can
be re-issued unchanged.

I am moderately confident this is one step. The only uncertainty is whether
the Strategist sees a reason to split "cases land" from "verify suite update,"
but the FR-PG precedent suggests they ship together.

## Deferred Questions in Play

`/v1/INVARIANTS.md §15` (lines 340 and 422) carries an explicit deferral
carve-out for live-Postgres PD coverage. This goal is **explicitly
authorizing resolution of that deferral**. The Strategist should treat
this as owner-authorized; no further escalation to resolve the deferral
is required.

The other deferred items in `docs/V1_COMPLETE.md` (KMS key custody,
encryption at rest, row-level security, SQLite substrate, additional
transport examples) are **not in scope** for this dream. They stay deferred.

## What the Strategist Should Decide

- Confirm the step count: one step (cases + README catalog sub-entry in one
  directive) or two steps (cases first, README update second, matching Step
  111 vs. Step 112 cadence at the FR/FR-PG promotion).
- Confirm the env-gate discipline: PD-PG cases should be gated by
  `V1_VERIFY_PG_DSN` (matching PG, SA-PG, CO-PG, and EP7 discipline); verify
  the Strategist agrees or flag otherwise.
- Confirm that once PD-PG cases land and verify is green, Step 113 can be
  re-issued to the Executor as previously drafted without modification.
- Decide whether this step is numbered 116 (next in the existing sequence) or
  whether the post-v1 hardening workstream gets a distinct numbering scheme.

## Out-of-Scope (Explicitly)

- Not a v1 foundation reopening. Work stays inside the existing production
  harness and composition files; no v1 contract, ingress, or boundary code
  changes.
- Not a charter revision. The security-charter and multi-tenancy-foundation
  charter remain unchanged; PD-PG proves an existing property, does not add
  a new one.
- Not the Step 113 documentation refresh — that step is downstream and should
  be re-issued after this step's verify suite is green.
- Not KMS, encryption-at-rest, RLS, SQLite, or transport-example work.

## Open Questions for the User

None — framing is complete.

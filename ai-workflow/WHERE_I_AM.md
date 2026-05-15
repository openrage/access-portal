# WHERE_I_AM

**Last updated:** 2026-05-15

## Current Position

Post-v1 hardening workstream active. Steps 116 and 117 shipped together:

- **Step 116** — Five env-gated PD-PG behavioral cases added to `v1/Verify/BehavioralChecks.php`. Closes the live-Postgres failure-domain coverage carve-out in `/v1/INVARIANTS.md §15`. Cases use `pg_terminate_backend` uniformly (drop-schema/drop-table auto-heal on these substrates and cannot surface `StorageFailed`).
- **Step 117** — Corrected `casePDPG5` enrollment-liveness assertion. Original assertion was substrate-state-dependent (would false-fail under live-Postgres because seeded binding persists across fresh-store construction). Inverted to use seeded binding as liveness proof, pattern-symmetric with sentinel-liveness block.

Verify suite green. Both steps committed together with full audit trail (decision documents, kick-back directives, verdicts).

## Workstream State

- **V1 foundation**: closed (`docs/V1_COMPLETE.md`, `docs/ARCHITECTURE_CHECKPOINT.md §9`)
- **Post-v1 hygiene**: complete (Steps 114, 115)
- **Post-v1 hardening**: in progress — Step 116/117 shipped first deferred item (live-Postgres PD coverage)
- **Workflow build-out**: operational; five sub-agents validated end-to-end including kick-back loop

## Parked Items

- **Step 113** — Documentation refresh of `/v1/INVARIANTS.md` (remove deferred-list entry for live-Postgres PD coverage; now resolved). Was halted because PD-PG cases were absent at the time; cases now exist. Re-issuable unchanged. Decision doc: `ai-workflow/executor/outbox/decision-step-113-pd-pg-cases-absent.md`.
- **Step 116 executor summary** — Missing due to mid-run tooling hang on environment-probe bash command. Work product completed before hang; summary not written. Documented as workflow-integrity gap in Step 116 verdict (Finding 1). Low priority to backfill.

## Remaining Post-V1 Hardening Items

(From `docs/V1_COMPLETE.md` deferred list)

- KMS-backed integrity key custody
- Encryption at rest
- Row-level security (RLS)
- SQLite substrate restoration
- Additional transport examples

Each requires separate workstream framing. Order to be decided.

## Workflow Tuning Backlog

- **Engineer prompt** — Consider adding "do not probe runtime environment unless directive specifies; assume env-gate path means env-skip" guidance after the Executor's hang on `echo DSN: ${V1_VERIFY_PG_DSN:-(unset)}` probe.
- **Engineer prompt** — `grep -c` counts lines, not occurrences per line (Step 116 verdict Finding 2). Worth a discipline reminder about grep semantics in verification criteria.
- **Mode B drift** — Patched 2026-05-15 in `.claude/agents/strategist.md`. Watch for regression in future kick-backs.
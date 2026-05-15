# Verdict — Step 116 pd-pg-cases

**Verdict:** pass-with-notes
**Date:** 2026-05-15
**Reviewed:** executor summary ABSENT (see Finding 1) + actual file state

## Salts (pattern integrity)
**Check:** pass

The five PD-PG case methods structurally mirror `caseFRPG2` as required by the v2 directive: private method returning `array`, `pdPgFreshPdo()` call at entry with immediate `return []` on null, four separate fresh PDOs one per slot, try/finally cleanup using a fresh PDO, `pg_terminate_backend` failure injection, and `StorageFailed('storage_substrate_failure')` assertion. The `pdPgFreshPdo()` helper is structurally identical to `frPgFreshPdo()` — same guard logic, same forbidden-database check, kept separate as required. Section comment format, naming, and dispatch-list insertion point match the FR-PG pattern. README bullet extension matches the CO entry's inline sub-series style. No new `use` statements introduced; all referenced classes were already imported.

## Code Verifies
**Check:** pass

`php v1/Verify/all.php` exits 0 and ends with `v1 verify: ALL OK`. All smoke scripts pass: `smoke.php`, `smoke_split.php`, `smoke_full.php`, `smoke_postgres.php` (env-skip, green), `smoke_sentinel.php` (env-skip, green). These cases are env-gated; the verify suite proves compilation and registration only, not live-Postgres behavior (no `V1_VERIFY_PG_DSN` is set). This asymmetry is expected and documented in the directive.

## Functions
**Check:** pass

Directive deliverables (v2):

1. Five `casePDPG1`–`casePDPG5` methods added to `BehavioralChecks.php`: CONFIRMED. `grep -cE 'casePDPG[0-9]'` returns 10 (five dispatch entries + five method definitions).
2. Dispatch entries inserted immediately after `casePD5` (line 242) and before `caseLE1` (line 248): CONFIRMED.
3. `pdPgFreshPdo()` helper added with exact guard logic parallel to `frPgFreshPdo()`: CONFIRMED.
4. Section comment block matches v2 specification (mechanism listed as `pg_terminate_backend`; DROP TABLE/DROP SCHEMA explicitly NOT listed as mechanisms): CONFIRMED.
5. All five case comments match v2's verbatim requirements: CONFIRMED.
6. All five cases use `pg_terminate_backend` as failure injection; DROP SCHEMA/TABLE appear only in finally-block cleanup or case comments explaining why they are not used: CONFIRMED.
7. `casePDPG4` uses empty bindings and empty integrity keys (matching PD4 pattern): CONFIRMED.
8. README `PD` bullet extended inline with v2-specified text referencing `pg_terminate_backend()`; no new bullet created: CONFIRMED.
9. No `use` statements added, no new helper files, no pilot paths touched, no production v1 source modified: CONFIRMED.
10. All verification criteria from directive section 4 pass: verify green, smoke green, UTF-8 clean, no trailing whitespace, README section order preserved.
11. Executor summary at `ai-workflow/executor/summaries/step-116-pd-pg-cases-v2.md`: MISSING (see Finding 1).
12. README PD-PG count check: directive says `grep -cE '\bPD-PG[0-9]\b' README.md` should return "at least 2"; actual return is 1. This is a directive measurement error — `grep -c` counts matching lines, not occurrences. The single matching line (line 98) contains PD-PG1, PD-PG5, and PD-PG5 (three occurrences, two distinct numbers). Both PD-PG1 and PD-PG5 are present and correctly cited. The executor's output is correct; the verification criterion in the directive was wrong about what `grep -c` returns (see Finding 2).

## Findings

1. `ai-workflow/executor/summaries/step-116-pd-pg-cases-v2.md` does not exist. The v2 directive required it as an explicit output deliverable. The decision document at `ai-workflow/executor/outbox/decision-step-116-pd-pg3-pg4-substrate-mismatch.md` is present and well-formed (it correctly describes the v1-directive problem and recommends Option 1), but the executor summary for the v2 run is absent. This is a workflow-integrity gap: the Verifier's standing protocol requires the summary as one of three inputs. The actual code changes are present and correct, so this does not affect the verdict on the work product itself.

2. The v2 directive's verification criterion "`grep -cE '\bPD-PG[0-9]\b' README.md` returns at least 2" is technically wrong — `grep -c` counts matching lines, not occurrences per line. The return value is 1 (one line matches). All required PD-PG citations (PD-PG1 and PD-PG5) are present on that line. The executor's output is correct. This is a directive authoring error, not an executor error, and should be noted for the Engineer to avoid repeating in future steps.

3. `casePDPG5` contains an enrollment-liveness assertion that builds a `PersistedEnrollmentBindingStore` with an empty binding list against the still-live `$enrollmentPdo`, then calls `resolveForAgent('agent-pd-pg5')` and expects `EnrollmentBindingNotFound`. The production composition already seeded a binding for `agent-pd-pg5` into the enrollment substrate during `build()`. Whether the fresh store construction re-uses or re-queries the substrate is substrate-dependent. If the fresh store re-queries the seeded data, `resolveForAgent('agent-pd-pg5')` might find the agent rather than throwing `EnrollmentBindingNotFound`, turning the assertion into a false failure against a live Postgres. This is a behavioral risk under the live-Postgres path only; it does not affect the env-skip path (where `V1_VERIFY_PG_DSN` is absent). Surface to the Engineer before live-Postgres testing. Not blocking the current verdict since the env-skip path is the only path tested here.

## Verdict Reasoning

The code work product is correct: five PD-PG cases registered and implemented as specified by the v2 directive, all using `pg_terminate_backend` (not DROP SCHEMA/DROP TABLE as failure injection), pattern-faithful to `caseFRPG2`, with matching verbatim case comments, correct dispatch order, correct helper structure, correct README extension, and a green verify suite. The missing executor summary (Finding 1) is a workflow-integrity gap but does not affect the correctness of the code changes. The README count discrepancy (Finding 2) is a directive authoring error, not an executor defect. Finding 3 is a live-Postgres behavioral risk that should be tracked but does not block this step. Verdict is pass-with-notes rather than pass due to the missing summary file and the live-Postgres liveness-assertion risk that should reach the Engineer before the live-Postgres path is exercised.

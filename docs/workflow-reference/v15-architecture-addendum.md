# V1.5 Architecture — Worked Example Addendum

Append to `docs/workflow-reference/v15-architecture.md` as a new
section. This documents the Step 116/117 chain as a concrete worked
example of the workflow operating under stress, including the kick-
back loop.

---

## Worked Example: Steps 116–117 (Post-V1 Hardening, Live-Postgres PD Coverage)

This section documents one complete chain through the workflow to
illustrate how the layers operate, including kick-back resolution. The
artifacts referenced live in `ai-workflow/<layer>/{inbox,outbox}/` and
can be read in sequence.

### Goal at Step 116

Close the deferred `live-Postgres PD coverage` carve-out in
`/v1/INVARIANTS.md §15` by adding env-gated `PD-PG` behavioral cases
that prove four-PDO failure-domain isolation against real Postgres
connection-failure mechanisms.

### Chain Sequence

**Dreamer (Mode: framing)** — Read user goal ("start post-v1
hardening, first priority live-Postgres PD coverage"). Read charters,
INVARIANTS, current state. Produced a Strategist prompt that named the
applicable charters, the deferred-question being authorized for
closure, and the scope hypothesis (one step, not a sequence).

**Strategist v1 (Mode A)** — Produced a directive specifying DROP
SCHEMA and DROP TABLE as failure-injection mechanisms for PD-PG3 and
PD-PG4. The directive's reasoning was substrate-unaware: it assumed
those drops would surface `StorageFailed`.

**Engineer v1** — Rendered the Strategist's directive into an Executor
prompt, faithfully preserving the drop-based mechanisms.

**Executor (halt-and-surface)** — Read the substrate code before
editing. Found that `PostgresTenantPartitionedStorage::put()` calls
`ensureSchema()` unconditionally on every write; `PostgresSentinelAuditStorage::append()`
calls `ensureTable()` unconditionally on every append. Both drops
auto-heal on the next write; `StorageFailed` cannot surface. Wrote a
decision document enumerating three options and recommended halt. No
code was written.

This is the workflow's most important property in action: the
Executor's role is the structural integrity gate for substrate-aware
correctness. Strategist and Engineer reasoning at the directive level
cannot catch substrate-level errors; the Executor reads the actual
code and catches them.

**Strategist v2 (Mode B kick-back)** — Read the decision document and
the original directive. Independently verified the substrate claim by
reading the adapter source. Picked `pg_terminate_backend` as the
uniform failure mechanism for all five cases (terminated connections
cannot be auto-healed). Wrote a revised directive.

**Engineer v2** — Re-rendered the revised directive. Added defensive
pre-flight checks that verify `ensureSchema` and `ensureTable` are
still in their respective `put()`/`append()` methods, encoding the
substrate-aware finding as an ongoing verifiable assumption.

**Executor (work completed, mid-OUTPUT hang)** — Pre-flight passed.
Wrote five PD-PG case methods, `pdPgFreshPdo` helper, dispatch entries,
and README extension. Verify suite green. During the OUTPUT phase, the
Executor decided to probe runtime environment via a bash command that
hung the session. Work product was complete; executor summary file was
not written.

**Verifier (Step 116)** — Ran without the executor summary. Verdict:
`pass-with-notes`. Three findings:
1. Missing executor summary (workflow-integrity gap, not a code defect)
2. Engineer used `grep -c` semantics incorrectly in a verification
   criterion (counts lines, not occurrences; executor handled
   correctly anyway)
3. PD-PG5 enrollment-liveness assertion uses empty bindings against an
   already-seeded substrate; will false-fail under live-Postgres.

Finding 3 was a static-analysis catch the env-skip verify path could
not have surfaced at runtime. The Verifier traced through substrate
semantics from the code state.

**Strategist v3 (Step 117, Mode B kick-back on verdict)** — Read the
Finding 3 details. Verified the substrate behavior independently.
Decided the fix was Tier 1 surgical (one block in one method). Picked
"invert the assertion: use seeded binding as liveness proof" as the
fix, citing pattern symmetry with the sentinel-liveness block already
present in the same case.

**Engineer (Step 117)** — Rendered a concise Tier 1 surgical prompt
with exact replacement block and adjacent-block protection
constraints.

**Executor (Step 117)** — Applied the surgical patch. Wrote summary
file. No hang.

**Verifier (Step 117)** — Verdict: `pass`. No findings.

### What This Chain Demonstrates

- **Halt-and-surface caught a substrate error neither Strategist nor
  Engineer could have caught at directive level.** Layer authority
  worked: the Executor's job is the structural integrity gate, and it
  did that job.
- **Mode B kick-back loop produced a substrate-aware corrected
  directive** by reading code at the Strategist layer. Audit trail
  preserved: v1 files were not deleted, v2 supersedes.
- **Verifier produced findings with engineering value beyond verify-
  suite-green.** Static substrate-trace analysis at the verdict layer
  caught a runtime false-failure risk.
- **A second kick-back (Step 117) handled cleanly.** Verdict-driven
  kick-back, not fail-driven. Pattern fidelity to sibling block.
- **Tooling friction (Executor hang) did not corrupt the workflow.**
  The Executor's work product completed before the hang; the missing
  summary file is documented in the verdict; the workflow continued.

### Reference Artifacts

Read in order:
1. `ai-workflow/strategist/inbox/post-v1-hardening-pd-pg-from-dreamer.md`
2. `ai-workflow/strategist/outbox/step-116-pd-pg-cases.md`
3. `ai-workflow/engineer/outbox/step-116-pd-pg-cases.md`
4. `ai-workflow/executor/outbox/decision-step-116-pd-pg3-pg4-substrate-mismatch.md`
5. `ai-workflow/strategist/outbox/step-116-pd-pg-cases-v2.md`
6. `ai-workflow/engineer/outbox/step-116-pd-pg-cases-v2.md`
7. `ai-workflow/verifier/outbox/step-116-verdict.md`
8. `ai-workflow/strategist/outbox/step-117-pd-pg5-enrollment-liveness-fix.md`
9. `ai-workflow/engineer/outbox/step-117-pd-pg5-enrollment-liveness-fix.md`
10. `ai-workflow/executor/summaries/step-117-pd-pg5-enrollment-liveness-fix.md`
11. `ai-workflow/verifier/outbox/step-117-verdict.md`
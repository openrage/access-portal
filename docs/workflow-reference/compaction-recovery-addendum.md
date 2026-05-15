# Compaction Recovery Addendum — 2026-05-15

These notes capture load-bearing facts from the Step 116/117 work cycle
that a fresh session needs to know if compaction has occurred. Append to
the existing `compaction-recovery.md` content; do not replace.

## Permission Posture: Task(*) is in ask, deliberately

`.claude/settings.json` has `Task(*)` in the `ask` list. This is not an
oversight. Every sub-agent invocation requires explicit user approval.

Rationale: auto-mode and earlier permissive settings allowed sub-agent
chains to advance without human gating. The Dreamer → Strategist →
Engineer chain on 2026-05-14 advanced through three layers without a
prompt before the user caught it. The work product was incidentally
sound, but the structural integrity of the human-in-the-loop gates had
collapsed.

The `Task(*)` ask rule is the structural fix. Even with auto-mode on,
sub-agent transitions require approval. Do not remove this rule without
explicitly deciding to operate without per-layer review.

The archived permissive local settings file (`.claude/settings.local.json.archive-2026-05-14`)
contains 300+ accumulated rules from prior sessions, including a
`Bash(git *)` wildcard. Do not restore that file; it was archived for
cause.

## Mode B Drift in the Strategist

When the Strategist is invoked in Mode B (kick-back resolution), it
drifts toward implementation specificity in a way it does not in Mode A.
The pressure feels justified — a kick-back exists because something
specific is wrong, so concrete guidance feels appropriate.

The patched Strategist prompt (2026-05-15) addresses this with a Mode-B-
specific sub-section under "Stay strategic." The rule: in Mode B, be
more concrete than Mode A about *properties to satisfy* and *pattern
references to follow*; do not write code, catch clause lists, or exact
variable assignments. The Engineer renders mechanism.

If a future Mode B run shows the patched prompt failing again, the
mechanism may need to be tightened further (e.g., enforced via a halt
condition rather than guidance). For now: trust but observe.

## The Env-Gated Harness Asymmetry

Cases gated by environment variables (`V1_VERIFY_PG_DSN`, etc.) do not
run when the env var is absent. The verify suite returns green either
way. This means:

- "Verify green" for env-gated work proves compilation and registration,
  NOT that the cases actually exercise their stated property.
- The Verifier's patched prompt (2026-05-15) surfaces this asymmetry
  explicitly in verdicts on env-gated work. Trust the verdict's framing:
  if it says "compiles and registers" rather than "property proven,"
  that distinction is intentional.

The Step 116 v2 verdict caught a real false-failure risk in PD-PG5's
enrollment-liveness assertion despite the verify suite being green. The
Verifier did static substrate-trace analysis the env-skip path could
not have caught at runtime. This is the asymmetry working correctly.

## The Executor Will Probe Environment

On 2026-05-14, the Step 116 Executor decided on its own initiative to
run `echo DSN: ${V1_VERIFY_PG_DSN:-(unset)}; which psql; psql --version`
to investigate its runtime environment before writing the env-gated
cases. The bash command hung the Claude Code session.

The work product completed before the hang (PHP written, README edited,
verify suite green). The executor summary file was not written because
the hang occurred during the OUTPUT phase.

If similar work is invoked in the future, expect the Executor may
probe. If hang recurs, kill the session (`kill <pid>`) and re-invoke
with explicit "do not probe runtime environment; assume env-gate path
means env-skip" guidance in the directive.

## Auto-Mode Was the Cause, Not Sub-Agent Disobedience

The 2026-05-14 chaining incident was initially mis-diagnosed as
sub-agent halt-rule violations. It was not. The sub-agents halted as
their prompts directed. The main Claude Code session, under auto-mode
classifier rules, treated sub-agent invocations as "Local Operations"
(routine file ops within project scope) and did not require approval
to invoke them serially.

If you see chaining behavior in the future, first check whether
auto-mode is on. Disable if so. The patched `Task(*)` ask rule should
catch it independently, but auto-mode interaction can be subtle.

## Step 116/117 as Worked Example

The Step 116 → Step 117 chain is the best worked example of the
workflow operating end-to-end including the kick-back loop. Reading the
artifacts in this order tells the story:

1. `ai-workflow/strategist/inbox/post-v1-hardening-pd-pg-from-dreamer.md` — Dreamer framing
2. `ai-workflow/strategist/outbox/step-116-pd-pg-cases.md` — initial directive (substrate error)
3. `ai-workflow/engineer/outbox/step-116-pd-pg-cases.md` — Engineer rendering of initial directive
4. `ai-workflow/executor/outbox/decision-step-116-pd-pg3-pg4-substrate-mismatch.md` — Executor halt-and-surface
5. `ai-workflow/strategist/outbox/step-116-pd-pg-cases-v2.md` — Mode B kick-back resolution
6. `ai-workflow/engineer/outbox/step-116-pd-pg-cases-v2.md` — re-rendered Engineer prompt
7. (executor summary missing — see above)
8. `ai-workflow/verifier/outbox/step-116-verdict.md` — pass-with-notes (Finding 3 surfaces PD-PG5 liveness risk)
9. `ai-workflow/strategist/outbox/step-117-pd-pg5-enrollment-liveness-fix.md` — Mode B kick-back on verdict
10. `ai-workflow/engineer/outbox/step-117-pd-pg5-enrollment-liveness-fix.md` — Engineer rendering
11. `ai-workflow/executor/summaries/step-117-pd-pg5-enrollment-liveness-fix.md` — Executor summary (no hang)
12. `ai-workflow/verifier/outbox/step-117-verdict.md` — clean pass

This sequence demonstrates: halt-and-surface discipline, Mode B kick-
back loop, Verifier producing actionable findings, surgical follow-up,
clean final verdict. If a fresh session needs to understand how the
workflow handles errors, point to this chain.
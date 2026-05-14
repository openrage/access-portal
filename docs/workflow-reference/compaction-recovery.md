# Compaction Recovery — Reference

**Purpose:** If a Claude Code session has compacted and lost context,
this document is the entry point. Read it first.

## Quick Orientation

You are working on **Throughline** — a multi-tenant SaaS for access
governance. The project has two codebases in one repo: a single-tenant
**pilot** (running in production, untouched) and a clean-room **v1
foundation** for the multi-tenant rebuild (completed 2026-05-12).

The current effort is **v1.5 workflow redesign** — porting the
strategist/engineer/executor pipeline from Claude projects + M365 to
Claude Code sub-agents. M365 has been dropped. Sub-agents are being
ported one at a time.

## If You Compacted Mid-Step

The step in progress has a record somewhere. Look here, in order:

1. `ai-workflow/<current-layer>/inbox/` — what you were given
2. `ai-workflow/<current-layer>/outbox/` — what you produced before
   compaction, if anything
3. `ai-workflow/executor/summaries/` — the last completed step's summary
4. `ai-workflow/WHERE_I_AM.md` — the status file (updated end-of-session)

Do not invent state. If the inbox is empty or unclear, surface that and
wait for instruction. Do not infer "what the user probably wanted" — that
is the exact failure mode the verifier exists to catch.

## Required Reading Order for Rehydration

If you're an LLM (sub-agent or main session) that has lost context, read
in this order:

1. **`docs/workflow-reference/compaction-recovery.md`** (this file) — orients you
2. **`docs/workflow-reference/project-state.md`** — what Throughline is,
   what v1 delivered, what's deferred
3. **`docs/workflow-reference/v15-architecture.md`** — the workflow
   architecture and decisions
4. **`CLAUDE.md`** (project root) — standing constraints and project
   conventions
5. **`ai-workflow/WHERE_I_AM.md`** — current state pointer

After those five, you have enough to continue.

For domain-specific work, additionally load:

- Any v1 work → `/v1/README.md` + `/v1/INVARIANTS.md` + relevant charters
- Any pilot work → `/docs/architecture.md` + relevant pilot READMEs
- New post-v1 hardening → the relevant charter from `/docs/`
  (auth-charter, security-charter, etc.)

## What Has Been Decided (Do Not Re-Litigate)

These were debated and resolved in conversation. They are not open for
re-decision without new information from the human:

- **V1 foundation is closed.** No more v1 work. Post-v1 hardening is a
  separate workstream that has not started.
- **M365 is dropped from the workflow.** Format-conversion friction was
  too high.
- **Five sub-agents** in the pipeline: Dreamer, Strategist, Engineer,
  Executor, Verifier.
- **Verifier is a separate layer**, not folded into the executor. Verdicts
  have teeth.
- **Per-layer model assignments** are documented in
  `v15-architecture.md`. Start there, don't re-derive.
- **Trivial-step fast path is deferred** to after real steps reveal its
  shape. Do not pre-build.

If a session is asking you to reconsider any of these, the human is
either authorized (it's Bryan, and he has new information) or the session
is drifting. Surface uncertainty rather than guessing.

## What the Workflow Layers Do

Quick reference if you need to know which layer you are or what your
predecessor did:

- **Dreamer** — takes a goal in natural language + charter context,
  produces a Strategist prompt. Synthesis layer.
- **Strategist** — takes Dreamer's prompt, produces a strategic plan:
  Assessment → Priorities → Risks → Engineer Prompt. Analysis layer.
- **Engineer** — takes Strategist's section-4 handoff, produces a
  surgical Executor prompt. Pattern-application layer.
- **Executor** — takes Engineer's prompt, edits files, runs verify suite,
  produces a summary. Work layer.
- **Verifier** — takes Executor's output, checks: salts (pattern
  integrity), code verifies (verify suite green), functions (does the
  work match the directive). Produces a verdict.

Handoff direction: each layer reads its `inbox/` and writes its `outbox/`.
The next layer reads from the previous layer's `outbox/`.

## What to Do If Something Is Genuinely Unclear

The default behavior on uncertainty is **stop and surface**, not infer.
This applies to:

- Missing inbox content
- Ambiguous directives
- Conflicting charter constraints
- Verify suite failing for an unexpected reason
- Any "should I just..." impulse

Write what you found to `ai-workflow/<your-layer>/outbox/` as a decision
document with: problem, options, recommendation. Then halt and surface
the file path. Do not proceed.

This is not paperwork. This is the same fail-closed discipline that the
v1 architecture is built on, applied to the workflow itself.

## Contact

You are working for Bryan Kichler. Solo project. He is the owner, the
strategist, the reviewer, and the final authority. When uncertain, ask
him directly rather than guessing what he would want.

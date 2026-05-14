# V1.5 Workflow Architecture — Reference

**Status:** Design settled. Implementation pending.
**Source of decisions:** Conversation with Claude, 2026-05-12 onward.
**Owner:** Bryan Kichler.

This document captures the architectural decisions for the v1.5 workflow
redesign. If a Claude Code session compacts and loses context, this is
the rehydration anchor.

## Why v1.5 Exists

V1 foundation shipped successfully but the workflow that produced it was
exhausting. The retrospective (`ai-workflow/retrospectives/v1-foundation-retro.md`)
identified two priorities:

1. Automated doc sync (no more `.md` ↔ `.docx` conversion)
2. Automated prompt handoff (no more copy-paste between Claude projects
   and M365)

V1.5 keeps documentation discipline, the verify-suite-as-tripwire pattern,
and the layered pipeline shape. It drops M365 entirely and moves to Claude
Code with sub-agents.

## Tools

- **Dropped:** M365 Copilot Notebook, M365 Copilot Agent, OneDrive as
  workflow surface (OneDrive may still be used for other purposes).
- **Kept:** Git, VS Code, `v1/Verify/` discipline, `ai-workflow/` folder
  structure (now actually used).
- **Added:** Claude Code (native installer) + VS Code extension.

## Pipeline Shape

Five sub-agents in sequence, with file-based handoffs:

```
Dreamer → Strategist → Engineer → Executor → Verifier → (commit or kick-back)
```

Each layer:
- Has its own system prompt as a markdown file in `.claude/agents/`
- Has its own model assignment (see table below)
- Reads from `ai-workflow/<layer>/inbox/`
- Writes to `ai-workflow/<layer>/outbox/`
- Operates in its own context window (sub-agents are isolated by design)

## Model Assignments

| Layer | Primary Model | Upgrade Condition |
|-------|---------------|-------------------|
| Dreamer | Sonnet | Opus for new workstream launches |
| Strategist | Sonnet | Opus for architectural decisions (~5%) |
| Engineer | Sonnet | Upgrade if pattern-quality degrades |
| Executor | Opus | Do not downgrade |
| Verifier | Sonnet | Downgrade to Haiku if quality holds |
| Trivial-step fast path | Haiku | Sonnet if Haiku struggles |

Rationale notes:
- Executor stays Opus because code touches reality; errors are expensive.
- Engineer is pattern application; Sonnet handles structured expansion well.
- Strategist mostly reasons over shaped input; Opus only for real
  architectural work.
- Verifier needs trust; start Sonnet, downgrade only after observing
  Haiku catches what Sonnet caught.

## Verifier Scope

The verifier checks three things, per the agreed test:

1. **Salts** — pattern integrity, conforms to existing conventions
2. **Code verifies** — `php v1/Verify/all.php` is green, deterministic
   checks pass
3. **Functions** — the work matches what the directive asked for

Verdict types:
- **pass** — commit without re-reading diff
- **pass-with-notes** — commit, but read notes; they may inform future steps
- **fail** — kick back to strategist, do not commit
- **needs-human-judgment** — verifier flagged something it can't adjudicate

Override path: failed verdicts may be overridden by the human, but the
override is logged with reasoning. Optional: a brief cooling-off period
before override commits.

## Trust Boundaries

Each layer has scoped authority:

- **Dreamer:** synthesizes goal + charter context into a Strategist prompt.
  Does not strategize, design, or execute.
- **Strategist:** analyzes, prioritizes, surfaces risk. Does not design
  architecture, propose implementation, or execute.
- **Engineer:** expands strategist directive into surgical executor prompt.
  Does not strategize, design architecture, or execute.
- **Executor:** edits code/docs per the engineer prompt, runs verify suite.
  Does not strategize, expand scope, or self-verify judgment.
- **Verifier:** reviews executor output against directive and charters.
  Does not edit code, override the executor, or commit.

The principle (verbatim from the conversation): "let the experts be the
experts. let the coder code, the verifier verify."

## File Structure

```
.claude/
  agents/
    dreamer.md
    strategist.md
    engineer.md
    executor.md
    verifier.md
  commands/        # built later, after real steps reveal what's needed
CLAUDE.md          # project-level standing context
ai-workflow/
  dreamer/
    inbox/
    outbox/
  strategist/
    inbox/         # reads from dreamer/outbox
    outbox/
  engineer/
    inbox/         # reads from strategist/outbox
    outbox/
  executor/
    inbox/         # reads from engineer/outbox
    outbox/
    summaries/     # one summary file per step
  verifier/
    inbox/         # reads from executor/outbox
    outbox/        # verdicts
  templates/       # for trivial-step fast path, built later
  retrospectives/
  WHERE_I_AM.md    # updated by executor at end of every step
  WORKFLOW_INVARIANTS.md
```

## Build Sequence

The agreed order for porting:

1. Install Claude Code (native + VS Code extension)
2. Write project `CLAUDE.md` (standing context)
3. Port Executor sub-agent first (lowest-risk, structurally ready)
4. Add Verifier sub-agent (pair with executor for end-to-end validation)
5. Run one real post-v1 step through executor + verifier
6. Port Engineer, Strategist, Dreamer (one at a time)
7. Build inbox/outbox file structure
8. Slash commands and trivial-step fast path (last, after real steps
   reveal shape)
9. Vulnerability assessment of the new flow (drives iteration)

## What Not to Build Day One

- The trivial-step fast path. Wait for real steps to reveal its shape.
- Slash commands beyond what naturally emerges.
- Multi-boundary verification mesh (only the executor verifier).
- Pre-built decision-doc templates beyond what's needed.

The discipline: ship the smallest useful slice, run real work through it,
iterate based on what hurts.

## What Was Decided, Settled

These were genuinely debated and resolved. Not open for re-litigation
without new information:

- M365 is dropped. Yes, this means Claude usage will go up.
- Five layers, not three or seven. Dreamer earns its keep (tuning history
  shows it's not decorative).
- Verifier is separate, not folded into executor. "Let the experts be
  the experts."
- Verifier verdicts have teeth. Override is allowed but logged.
- Trivial-step fast path is deferred, not skipped.
- Vulnerability assessment will drive iteration, not pre-emptive defense.

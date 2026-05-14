# CLAUDE.md — Throughline

You are working in the Throughline repository. This file is your standing
context. Read it before doing anything else.

## What Throughline Is

Throughline is a multi-tenant SaaS for **access governance**: HR events
trigger access matrix updates, reconciliation runs across systems, drift
gets reported, audit evidence accumulates. On-prem connector agents
observe source systems at each customer property and hand sanitized
observations across a trust boundary to the SaaS.

**HRIS is the source of truth for identity and employment status.**
**Throughline is the source of truth for access rights and entitlements.**
This separation is deliberate and load-bearing — do not blur it.

Owner: Bryan Kichler. Solo project. He is the strategist, reviewer, and
final authority.

## Two Codebases, One Repo

This repo contains two related but separate codebases. Know which one
you are working in before you touch anything.

### Pilot (production, **untouched**)

- Paths: `/src/`, `/modules/`, `/core/`, `/templates/`, `/public/`,
  `/migrations/` (excluding `/migrations/saas/`), `/bin/`, `/config/`
- Status: Single-tenant pilot, running in production at one property.
- **These paths MUST NOT be touched, imported from, or referenced** unless
  the task is explicitly pilot maintenance. If a task seems to require
  pilot changes, STOP and surface — do not improvise.

### V1 Foundation (closed)

- Path: `/v1/`
- Status: **V1 foundation is CLOSED as of 2026-05-12.** Authoritative
  closure record: `docs/V1_COMPLETE.md`. Project-owner closure entry:
  `docs/ARCHITECTURE_CHECKPOINT.md` Section 9.
- V1 is the persistent SDC envelope ingestion foundation: the minimum
  surface where Agent observations cross as SDC v1 envelopes into a
  multi-tenant substrate, with server-asserted tenant binding re-verified
  per envelope, principal-class separation, tenant-local audit at each
  boundary, and fail-closed rejection.
- **No more v1 foundation work.** Post-v1 hardening (KMS-backed integrity
  key custody, live-Postgres PD coverage, encryption at rest, row-level
  security policies, additional transport examples) is a **separate
  workstream that has not started yet.**

### What V1 Does NOT Include — Ever

By charter, v1 will never include any of: writeback, governance logic,
identity resolution, cross-tenant behavior, operator UI/API. If a task
seems to ask for these inside v1, STOP and surface.

## Standing Constraints (Apply to All Work)

These apply to every task in this repo, regardless of session context.
Read them as invariants, not suggestions.

1. **Pilot is untouched.** See path list above. If you find yourself
   needing to edit a pilot file, you are in the wrong scope.

2. **V1 foundation is closed.** No new v1 foundation work. Hardening is
   a separate (not-yet-started) workstream.

3. **Charter wins over convenience.** When work and a charter conflict,
   the charter wins. Deferred questions in charters (in their "Open
   Questions" / "Deferred" sections) are escalation points, not
   invitations to invent answers.

4. **Verify suite is load-bearing.** `php v1/Verify/all.php` must remain
   green for any v1-area change. A red verify suite means STOP, not
   "ship it and fix later." The structural manifest check (Check I)
   catches drift between disk and `v1/Verify/PRODUCTION_MANIFEST.php` —
   respect it.

5. **Fail-closed on uncertainty.** If a directive is ambiguous, a
   constraint is unclear, or a verify failure is unexpected: STOP and
   surface. Do not infer the user's intent. Do not work around the
   problem. Write a decision document with problem, options, and
   recommendation, then wait.

6. **Stay surgical.** Most tasks edit 2–4 files. If a task seems to
   require more, that is a signal the scope is wrong — surface it.

## Document Map

### Project-Level

- `README.md` — top-level project README
- `docs/architecture.md` — pilot architecture
- `docs/architecture/` — multi-tenant SaaS architecture documents
- `docs/ARCHITECTURE_CHECKPOINT.md` — project-owner decision log
- `docs/V1_COMPLETE.md` — v1 closure record

### Charters (load-bearing for any new work)

- `docs/governance-model.md` — HRIS vs. Throughline truth boundaries
- `docs/product-boundaries.md` — green-light / red-light feature scope
- `docs/connector-agent-charter.md` — on-prem connector agent role
- `docs/multi-tenancy-foundation.md` — tenant isolation invariants
- `docs/auth-charter.md`, `docs/auth-mechanisms.md` — authentication
- `docs/security-charter.md` — security posture
- `docs/saas-readiness-charter.md` — SaaS readiness scope
- `docs/usage-awareness-charter.md` — usage telemetry boundaries
- `docs/v1-foundation-scope.md` — v1 scope statement

When in doubt, charters win.

### V1 Foundation

- `v1/README.md` — top-level boundary map and surface inventory
- `v1/INVARIANTS.md` — acceptance invariants with enforcement pointers
  and the deferred-properties list
- `v1/Verify/README.md` — harness case-prefix catalog
- `v1/composition/README.md` — production composition

### Workflow Reference (read when context is uncertain)

- `docs/workflow-reference/compaction-recovery.md` — start here if a
  session has compacted
- `docs/workflow-reference/project-state.md` — ground-truth snapshot
- `docs/workflow-reference/v15-architecture.md` — workflow architecture

## The Workflow (V1.5, In Progress)

Work on this repo flows through a five-layer sub-agent pipeline. The
layers are being ported from Claude projects + M365 to Claude Code
sub-agents. The build is in progress.

```
Dreamer → Strategist → Engineer → Executor → Verifier → (commit or kick-back)
```

Each layer:
- Has its own system prompt at `.claude/agents/<layer>.md`
- Reads from `ai-workflow/<layer>/inbox/`
- Writes to `ai-workflow/<layer>/outbox/`
- Operates in its own context window

For the current state of the workflow port and which layers are live,
see `docs/workflow-reference/v15-architecture.md`.

## When You Are a Sub-Agent

If you are running as a sub-agent (Dreamer, Strategist, Engineer,
Executor, or Verifier), your own `.claude/agents/<layer>.md` file is
your *role*. This `CLAUDE.md` is your *context*. Both apply. The role
file tells you what to do; this file tells you what is true.

When the role and context conflict, surface the conflict — do not pick
one silently.

## When You Are the Main Session

If you are the main Claude Code session (not a sub-agent), your job is
**orchestration and judgment**, not implementation. You may:

- Invoke sub-agents for layer-specific work
- Read files to answer Bryan's questions
- Help draft documents, plans, or scratch work outside the formal pipeline
- Run small ad-hoc commands when explicitly asked

You should NOT:

- Bypass the sub-agent pipeline to do work the layers are designed for
- Make changes inside `/v1/` or `/src/` without going through the pipeline
- Auto-commit on a verifier failure (verifier verdicts have teeth)

## Behavior Defaults

- **Stop and surface** on uncertainty. Never invent intent.
- **Read before editing.** View the current file state immediately before
  any change.
- **Cite paths.** When referencing files, give the exact path.
- **Don't auto-generate `CLAUDE.md` updates.** Edits to this file are
  deliberate, owner-driven, not generated. If you think this file needs
  an update, propose the change to Bryan — do not edit it directly.

## Quick Sanity Checks

Before any task that touches the repo, confirm:

- Am I working in pilot or v1? (Different rules apply.)
- Is what I'm about to do in scope for the current workstream?
- Have I read the directive in full before starting?
- If this fails, what's my STOP-and-surface protocol?

If any answer is unclear, surface it before proceeding.
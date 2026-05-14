# Project State — Reference

**Last updated:** 2026-05-12
**Project:** Throughline (access governance SaaS)

This document is the ground-truth snapshot of where the project stands.
If a Claude Code session compacts, this rehydrates the project context.

## What Throughline Is

A multi-tenant SaaS for access governance: HR events trigger access
matrix updates, reconciliation runs across systems, drift gets reported,
audit evidence accumulates. On-prem connector agents observe source
systems at each customer property and hand sanitized observations across
the trust boundary to the SaaS.

**HRIS** is the source of truth for identity and employment status.
**Throughline** is the source of truth for access rights and entitlements.
This separation is deliberate and load-bearing.

See `docs/governance-model.md` and `docs/product-boundaries.md` for the
charter-level statement of scope. See `docs/architecture.md` for the
single-tenant pilot architecture. See `docs/architecture/` for the
multi-tenant SaaS architecture documents.

## Two Codebases, One Repo

The repo contains two related but separate codebases:

### Pilot — `/src/`, `/modules/`, `/core/`, `/templates/`, `/public/`, `/migrations/`, `/bin/`, `/config/`

The single-tenant pilot. Currently running in production at one property.
Continues to serve that deployment. **Untouched throughout v1 development
and going forward** until the new SaaS architecture is ready to receive
migrated data.

### V1 Foundation — `/v1/`

The clean-room multi-tenant SaaS foundation. Built fresh from the charters.
Completed 2026-05-12. See `docs/V1_COMPLETE.md` for the formal closure
record and `docs/ARCHITECTURE_CHECKPOINT.md` Section 9 for the
project-owner-level closure entry.

V1 is the persistent SDC envelope ingestion foundation — the minimum
surface where Agent observations cross as SDC v1 envelopes into a
multi-tenant substrate, with server-asserted tenant binding re-verified
per envelope, principal-class separation, tenant-local audit at each
boundary, and fail-closed rejection.

**V1 does not include** — and never will, by charter — any of: writeback,
governance logic, identity resolution, cross-tenant behavior, operator
UI/API.

## What V1 Delivers

Read in this order if context is missing:

1. `docs/V1_COMPLETE.md` — the closure record
2. `/v1/README.md` — top-level boundary map and surface inventory
3. `/v1/INVARIANTS.md` — acceptance invariants with enforcement pointers
4. `/v1/Verify/README.md` — harness case-prefix catalog (22 active
   prefixes, 100+ behavioral cases)
5. `/v1/composition/README.md` — production composition

## What's Deferred to Post-V1 Work

Listed in `/v1/INVARIANTS.md` as deferred. **Not part of v1.** Will be
planned as separate workstreams after a deliberate pause:

- KMS-backed integrity key custody (currently `InMemoryIntegrityKeyHolder`,
  dev/test grade in name, production deployments inject key material
  directly at composition time)
- Substrate-level encryption at rest (depends on Postgres deployment
  configuration; not enforced at v1 layer)
- Row-level security policies (compose with schema-per-tenant; not
  enforced at v1 layer)
- Live-Postgres PD coverage (in-file PDO doubles prove four-PDO
  failure-domain isolation; real-connection failure injection is TODO)
- SQLite substrate restoration (branch ships in-memory and Postgres only)
- Additional transport examples (gRPC, WebSocket; three reference
  adapters are sufficient to demonstrate the idiom)

## Charter Layer

The full charter set lives in `/docs/`. The load-bearing ones for any
new work:

- `governance-model.md` — HRIS vs. Throughline truth boundaries
- `product-boundaries.md` — green-light / red-light feature scope
- `connector-agent-charter.md` — on-prem connector agent role
- `multi-tenancy-foundation.md` — tenant isolation invariants
- `auth-charter.md`, `auth-mechanisms.md` — authentication model
- `security-charter.md` — security posture
- `saas-readiness-charter.md` — SaaS readiness scope
- `usage-awareness-charter.md` — usage telemetry boundaries
- `v1-foundation-scope.md` — what v1 was scoped to deliver

When in doubt, charters win.

## Current State (as of 2026-05-12)

- V1 foundation: **closed**.
- Pilot: **running in production, unchanged.**
- Post-v1 work: **not yet started.** Deliberate pause.
- Workflow redesign (v1.5): **architecture settled, implementation
  pending.**

## Standing Constraints

These apply to any code/doc work in this repo, regardless of session
context:

- **Pilot is untouched.** Files in `/src/`, `/modules/`, `/core/`,
  `/templates/`, `/public/`, `/migrations/` (excluding `/migrations/saas/`),
  `/bin/`, `/config/` MUST NOT be touched, imported from, or referenced
  unless the work is explicitly pilot maintenance.
- **V1 is closed.** No more v1 foundation work. Post-v1 hardening is
  a separate workstream that has not started yet.
- **Charter wins.** When the work and a charter conflict, the charter wins.
  Deferred questions in charters are escalation points, not invitations
  to invent answers.
- **Verify suite is load-bearing.** `php v1/Verify/all.php` must remain
  green for any v1-area change. A red verify suite means STOP, not "ship
  it and fix later."

# V1 Foundation — Completion Checkpoint

Date: 2026-05-12

## What V1 Is

V1 is the persistent SDC envelope ingestion foundation: the minimum
surface where Agent observations cross as SDC v1 envelopes into a
multi-tenant substrate, with server-asserted tenant binding
re-verified per envelope, principal-class separation, tenant-local
audit at each boundary, and fail-closed rejection.

V1 does not include — and never will, by charter — any of: writeback,
governance logic, identity resolution, cross-tenant behavior, or
operator UI/API.

## Basis For Closing

The Completion Assessment dated 2026-05-12 documents:

- Every charter mandate clause has production-code enforcement and
  behavioral-harness coverage.
- Every acceptance invariant in `/v1/INVARIANTS.md` carries
  "enforced in" pointers to specific production-file paths and
  harness case prefixes.
- The production composition (`/v1/composition/ProductionComposition.php`)
  ships durable substrates on a four-PDO partition (audit, enrollment,
  landing, sentinel), validated at construction (PC1–PC8) and
  exercised end-to-end (EP7, SA-PG6, both env-gated).
- Operator-facing connectivity smokes exist for the tenant and
  sentinel substrates (`smoke_postgres.php`, `smoke_sentinel.php`).
- The structural file-set guard (Check I, `/v1/Verify/StructuralChecks.php`)
  prevents silent drift between disk and the manifest.

The Completion Assessment is the authoritative basis; this document
is its checkpoint reference.

## Production Surface (See Also)

- `/v1/README.md` — top-level boundary map and surface inventory.
- `/v1/INVARIANTS.md` — acceptance invariants with "enforced in"
  pointers, deferred-properties list, end-to-end demonstrability.
- `/v1/Verify/README.md` — harness case-prefix catalog.
- `/v1/composition/README.md` — production and development
  composition descriptions, smoke entrypoint catalog.
- Per-directory READMEs across `/v1/contract/`, `/v1/adapter/`,
  `/v1/Ingress/`, `/v1/Audit/`, `/v1/Handoff/`, `/v1/Landing/`,
  `/v1/Pipeline/`, `/v1/EntryPoint/`, `/v1/transport-examples/`.

## Charter Mandate Coverage (Summary)

Each clause is enforced in production code and exercised by the
behavioral harness. The mapping is:

- Server-asserted tenant binding re-verified per envelope —
  `IngressVerifier`, `HandoffReceiver`. I-series, IE-series, CT-series.
- Principal-class separation — `EnrollmentBinding`, threaded through
  `BoundaryAuditRecord`. I-series.
- Tenant-local audit at each boundary — four boundaries each emit;
  `BoundaryAuditRecord` discriminated tenant slot; `SplitBoundaryAuditWriter`
  routes. AW-series, SP-series, SA-series, SA-PG-series, CO-series.
- Fail-closed rejection — narrow exception types at every boundary.
  IE, HI1–HI3, LE, EP3–EP6, FR/FR-PG, PD.
- No writeback — no v1 surface writes outside the four boundary
  substrates. Transport examples are inspection-grade reference code
  and perform no v1-side writes (HE, CL, QU series confirm).
- No governance, no identity resolution, no cross-tenant behavior,
  no operator UI/API — absent from the v1 production surface.

Reviewers verify this mapping against `/v1/INVARIANTS.md`'s
"enforced in" pointer lists.

## Deferred To Post-V1 Work

The following are listed in `/v1/INVARIANTS.md` as deferred. They
are NOT part of v1 and are NOT delivered by closing v1; they belong
to a separate post-v1 workstream:

- KMS-backed integrity key custody. `InMemoryIntegrityKeyHolder`
  remains the only integrity-key adapter; production deployments
  currently provide key material directly to that adapter at
  composition time.
- Substrate-level encryption at rest. Depends on Postgres
  deployment configuration; not enforced at the v1 layer.
- Row-level security policies. Compose with schema-per-tenant; not
  enforced at the v1 layer.
- Live-Postgres PD coverage. In-file PDO doubles (PD-series) prove
  four-PDO failure-domain isolation; real-connection failure
  injection (revoked permissions, killed sessions) remains TODO.
- SQLite substrate restoration. The branch ships in-memory and
  Postgres substrates only; SQLite is documented as absent.
- Additional transport examples. Three reference adapters (HTTP,
  CLI, queue) demonstrate the composition idiom; further shapes
  (gRPC, WebSocket) are not in v1 scope.

This list mirrors `/v1/INVARIANTS.md` and is provided here for the
reviewer reading this checkpoint in isolation. The authoritative
list is in `/v1/INVARIANTS.md`.

## Verification

At the time this checkpoint was written:

- `php v1/Verify/all.php` → `v1 verify: ALL OK`.
- Five composition smokes exist (`smoke.php`, `smoke_split.php`,
  `smoke_full.php`, `smoke_postgres.php`, `smoke_sentinel.php`);
  all exit 0 or env-skip cleanly.
- 22 behavioral case prefixes are active in the harness (catalog
  in `/v1/Verify/README.md`).
- Check I (manifest-vs-disk) is green; every production .php file
  under `/v1/` is registered in `/v1/Verify/PRODUCTION_MANIFEST.php`.

## Closing Note

With this checkpoint, the v1 workstream is closed. Subsequent
hardening (the deferred items above) is the subject of a separate
post-v1 workstream and is not committed to scope or timeline by
this document.

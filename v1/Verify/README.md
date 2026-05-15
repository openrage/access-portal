# v1 Verify Suite

The verify suite proves v1 holds its structural and behavioral invariants without depending on transport, storage, or any deferred-interface implementation.

## Inventory

- `StructuralChecks.php` — runs Checks A through I against the v1 source tree. Each check enforces a single structural invariant via reflection + source scan.
- `BehavioralChecks.php` — runs every behavioral case series listed below. In-file doubles drive the real verifiers, adapters, and pipeline through their fail-closed and accepted paths.
- `PRODUCTION_MANIFEST.php` — canonical enumeration of every v1 production `.php` file. Consulted by Check I.
- `run.php` — entrypoint for structural checks only. Exit `0` = green; exit `1` = structural failures with `FAIL:` lines naming the check and the offending file.
- `behavioral.php` — entrypoint for behavioral checks only. Same exit-code contract.
- `all.php` — composite entrypoint running structural then behavioral. Exit `0` ends with `v1 verify: ALL OK`; exit `1` = any failure; exit `2` = environmental failure (no autoloader, non-CLI SAPI).

## Suites

- **Structural** (`StructuralChecks.php`) — reflection + source scan. Verifies file-and-symbol invariants drawn from `v1-foundation-scope.md` §3 and `/v1/INVARIANTS.md`: no pilot references; `Throughline\V1\` namespace prefix; Agent literal singularity; `BoundaryAuditVocabulary` closed and coherent with the inventory docs; audit emission sites use vocabulary constants; throw sites carry non-empty reason codes; no source-system writeback shape; `V1Pipeline::process()` is straight-line; the manifest agrees with the on-disk file set.
- **Behavioral** (`BehavioralChecks.php`) — in-file doubles drive the existing `IngressVerifier`, `HandoffReceiver`, `LandingCoordinator`, and `V1Pipeline` through their fail-closed and accepted paths. Each case asserts both the exception class + reason code AND the contents of every audit record emitted.

## Checks

Nine structural checks run in declared order inside `StructuralChecks::run()`:

- **Check A** — no pilot references; no v1 source imports from `src/`, `modules/`, `core/`, `templates/`, `public/`, `migrations/`, `bin/`, or `config/`.
- **Check B** — namespace prefix; every v1 class declares `namespace Throughline\V1\...`.
- **Check C** — Agent-literal singularity; the `'agent'` principal-class literal is defined in exactly one place and referenced by constant elsewhere.
- **Check D** — vocabulary closed; `BoundaryAuditVocabulary` constants form a closed set coherent with audit-record validation.
- **Check E** — audit emission constants; every audit-emission site uses vocabulary constants, never bare string literals.
- **Check F** — throw sites carry non-empty reason codes; no `throw new SomeException()` without a reason-code argument.
- **Check G** — no writeback shape; no `->save(`, `->persist(`, or analogous mutation toward a source system; SQL substrings exempted only inside `/v1/Adapter/Storage/` (Step 51 narrowing).
- **Check H** — pipeline straight-line; `V1Pipeline::process()` is a single fall-through composition over the four boundary components.
- **Check I** — manifest-vs-disk consistency; every `PRODUCTION_MANIFEST` entry exists on disk, and every on-disk v1 production `.php` file appears in the manifest.

## Behavioral series

Each prefix below pins a specific v1 surface; cases are numbered within their prefix.

Boundary verifiers and pipeline:

- `I` — `IngressVerifier::verify()` fail-closed and accepted paths.
- `H` — `HandoffReceiver::receive()` fail-closed and accepted paths.
- `L` — `LandingCoordinator::coordinate()` fail-closed and accepted paths.
- `P` — `V1Pipeline::process()` end-to-end composition cases.
- `CR` — cross-tenant integration; proves no cross-tenant query path exists.

Boundary-edge failure modes:

- `IE` — Ingress-edge enrollment-binding-not-found: `IngressRejected('enrollment_not_found')` with the audit record placed at the no-tenant-context sentinel slot (the binding has not been resolved, so no authoritative `TenantScope` exists to audit against).
- `HI` — Handoff integrity-verification failure via mismatched or missing per-tenant HMAC keys; `HandoffRejected('integrity_binding_invalid')` with the audit shape ingress-acceptance + handoff-rejection at the binding's tenant scope.
- `LE` — Landing-edge substrate-failure behavior: `StorageFailed` propagation (no landing audit record — the narrow `LandingRejected` catch in `LandingCoordinator` does not match), `LandingRejected` propagation (catch matches, landing-rejection audit emitted), and unexpected-exception escape behavior (parent-class `\RuntimeException` bypasses the narrow catch and escapes without audit).

Cross-tenant integration:

- `CT` — Cross-tenant isolation under one `V1Pipeline`: interleaved multi-tenant flows, wrong-agent-for-claim, per-tenant integrity-key separation. Audit and landing readbacks remain strictly partitioned by the binding's `TenantScope`; zero cross-tenant leakage. Pins the Step 5/27 audit-placement contract — records land at the BINDING'S scope, never the envelope's claimed scope.

Value-object construction (`Envelope`, tenant references, carriers, audit record):

- `TC` / `TS` / `TX` — `TenantClaim` / `TenantScope` / cross-type discipline.
- `EB` — `EnrollmentBinding` construction and field invariants.
- `VI` — `VerifiedIngress` carrier construction.
- `HP` / `AH` — `HandoffParcel` / `AcceptedHandoff` carrier construction.
- `LR` / `LD` — `LandingRequest` / `LandedReceipt` carrier construction.
- `BAR` / `AS` — `BoundaryAuditRecord` construction and audit-slot discipline.

Dev/test adapters (in-memory):

- `AW` — `InMemoryBoundaryAuditWriter` construction and tenant-scoped readback.
- `AHK` / `AHB` / `AHV` / `AHINT` — `InMemoryIntegrityKeyHolder` / `HmacHandoffIntegrityBinder` / `HmacHandoffIntegrityVerifier` / integration.
- `AL` / `ALINT` — `InMemoryEnvelopeLander` / lander-through-pipeline integration.

Layered adapters (on `TenantPartitionedStorage`):

- `AWP` — `PersistedBoundaryAuditWriter` (rejects sentinel records by design).
- `SP` — `SplitBoundaryAuditWriter` (routes by discriminated tenant slot).
- `ESP` — `PersistedEnrollmentBindingStore` (per-tenant point lookups, no cross-tenant scan).
- `LAP` — `PersistedEnvelopeLander` (byte-equal JSON round-trip, no normalization).
- `CO` — interleaved-producer insertion-order discipline at the layered-adapter boundary: tenant-scoped audit (`CO1`, `CO-PG1`), sentinel audit (`CO2`, `CO-PG2`), cross-substrate isolation (`CO3`, `CO-PG3`), and envelope landing (`CO4`, `CO-PG4`) all proving that multiple layered-adapter instances sharing one substrate preserve insertion order under interleaved appends. Unconditional `CO1`–`CO4` plus env-gated `CO-PG1`–`CO-PG4` (see below).
- `FR` — failure-recovery cases proving that substrate failure mid-sequence at the layered-adapter boundary is isolated: failed appends surface `StorageFailed` to their caller; prior and subsequent successful appends persist intact; failures of one adapter instance do not affect other instances sharing the substrate. Covers tenant-scoped audit (`FR1`), sentinel audit (`FR2`), envelope landing (`FR3`), and cross-instance isolation (`FR4`) on the in-memory substrate via deterministic failure injection through private test fixtures. Unconditional.

Storage substrates:

- `ST` — `TenantPartitionedStorage` contract (method shape, single-tenant arguments).
- `STIM` — `InMemoryTenantPartitionedStorage` (partition map by `TenantScope::$value`).
- `PG` — `PostgresTenantPartitionedStorage` (schema-per-tenant, whitelist, `StorageFailed` mapping). PG-prefixed cases are env-gated; see below.
- `SA` — persistent sentinel audit substrate: `SentinelAuditStorage` interface reflection, `PersistedSentinelBoundaryAuditWriter` constructor reflection, `PostgresSentinelAuditStorage` driver-mismatch rejection, and symmetric routing between tenant-scoped and sentinel records (the tenant-scoped writer rejects sentinel records; the sentinel writer rejects tenant-scoped records). Unconditional.
- `SA-PG` — live-Postgres cases for the sentinel substrate proving append-and-read round-trip, insertion order preservation across multiple appends, tenant-scoped record rejection at the substrate layer, idempotent table creation after external drop, multi-adapter consistency on shared PDO, and end-to-end through `ProductionComposition`. Env-gated by `V1_VERIFY_PG_DSN`; see below.

Transport contract:

- `TCT` — `AgentEntryPoint` / `AgentRequest` / `InvalidTransportInput` shape, validation, and closed reason-code set.

Entry point:

- `EP` — `PipelineEntryPoint::accept` coverage: happy path, `EnvelopeRejected` and `IngressRejected` propagation, `AgentRequest` fail-closed construction, reflection on the public surface, and end-to-end integration through `ProductionComposition` (gated by `V1_VERIFY_PG_DSN`; see below).

Production composition:

- `PC` — `ProductionPipelineConfig` fail-closed construction contract + `ProductionComposition::build` return type.
- `PD` — per-PDO failure-domain isolation cases proving that `ProductionComposition`'s four-PDO partition (audit, enrollment, landing, sentinel) cleanly contains substrate-level failures by boundary. Failure of one PDO surfaces at its boundary as `StorageFailed` (or the on-disk boundary-layer rejection type) without contaminating operations against the other three substrates. Covers each PDO individually (`PD1` audit, `PD2` enrollment, `PD3` landing, `PD4` sentinel) plus a multi-PDO-failure case (`PD5`). Unconditional, via in-file PDO double. Production-composition-level counterpart to the layered-adapter-level FR-series (Step 107). Unconditional `PD1`–`PD5`, via in-file PDO doubles. Env-gated `PD-PG1`–`PD-PG5` promote the same coverage to real Postgres: each of the four PDO slots (audit, enrollment, landing, sentinel) is exercised by terminating the slot's session via `pg_terminate_backend()`, proving the substrate's narrow PDOException catch converts dead-connection errors to `StorageFailed('storage_substrate_failure')` without affecting the other slots; `PD-PG5` covers simultaneous two-slot failure (audit + landing). Gated by `V1_VERIFY_PG_DSN`; env-skip is silent and green, matching the gate discipline of the PG, SA-PG, CO-PG, and FR-PG series.

## Environmental gates

`V1_VERIFY_PG_DSN` gates the Postgres-dependent cases (the `PG`, `SA-PG`, and `CO-PG` series in `BehavioralChecks.php`) and the Postgres smoke entrypoint (`/v1/Composition/smoke_postgres.php`). Absence yields a single explicit `pg_skipped: V1_VERIFY_PG_DSN not set` line and exit `0` — env-skip is GREEN, not a failure.

The harness refuses to run against system Postgres databases (`postgres`, `template0`, `template1`); detection yields `pg_skipped: refusing to use system database` and exit `0`. All non-Postgres cases — including the entire `PC` series and the IE/HI/CT/LE boundary-edge series — run unconditionally.

`EP7` (the entry-point end-to-end integration case, Step 82) is gated the same way and emits an independent `ep7_skipped:` line; absence of `V1_VERIFY_PG_DSN` yields `ep7_skipped: V1_VERIFY_PG_DSN not set` and the case body does not run. EP1–EP6 run unconditionally; only EP7 carries the env-gate.

## Manifest-as-truth

`PRODUCTION_MANIFEST.php` is the structural truth for the v1 production file set. Adding a v1 production `.php` file requires adding its path to the manifest in the same change; removing one requires removing its path. Drift in either direction is a hard failure surfaced by Check I.

Per-directory `README.md` files and the harness files themselves (everything under `/v1/Verify/`) are explicitly out of the manifest's scope; they are not enumerated and Check I does not examine them.

## Interpreting failures

If `all.php` reports any `FAIL:` line, the v1 surface is in real drift. Do NOT edit production source under `/v1/Contract/`, `/v1/Ingress/`, `/v1/Audit/`, `/v1/Handoff/`, `/v1/Landing/`, `/v1/Pipeline/`, `/v1/Adapter/`, `/v1/Composition/`, or `/v1/EntryPoint/` to silence the harness — surface to the Strategist for triage.

## Doubles

The behavioral suite's in-test-only doubles for `EnrollmentBindingStore`, `BoundaryAuditWriter`, `HandoffIntegrityBinder`, `HandoffIntegrityVerifier`, and `EnvelopeLander` live ONLY inside `BehavioralChecks.php`. Additional file-local PDO doubles (`WrongDriverPdo`, `OkayPdo`) support the `PC` series' construction tests without requiring a real Postgres connection. None are implementations of the deferred contracts; none may be referenced from anywhere else in the codebase.

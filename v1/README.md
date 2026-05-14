# v1 — Foundation

This directory holds the v1 foundation defined in `v1-foundation-scope.md` — the SaaS-side surface for a tenant-bound observation to leave an Agent and land inside its tenant's scope, under the charter rules. The single-tenant pilot in `src/`, `modules/`, `core/`, `templates/`, `public/`, `migrations/`, `bin/`, and `config/` is unaffected and is NOT referenced from anywhere in this tree.

## Status

Every class and interface here is **inert**. Nothing is autoloaded, registered, wired into a transport, or invoked from anywhere. The v1 surface is reviewable by inspection; it does not run.

## Boundary map (in flow order)

Tenant-reference type carried at each boundary is named inline; `TenantClaim` is claim-by-Agent (never authority), `TenantScope` is server-asserted.

1. **SDC contract** — `/v1/contract/sdc/` — the only shape that crosses the SaaS ↔ Agent boundary. Envelope carries `TenantClaim` (claim, not authority).
2. **Enrollment contract** — `/v1/contract/enrollment/` — the SaaS-held binding the ingress consults to resolve tenant scope. `EnrollmentBinding` carries `TenantScope`.
3. **Ingress verifier** — `/v1/ingress/` — re-verifies per envelope: authentication, enrollment, principal class, tenant claim vs. binding. Produces `VerifiedIngress` carrying `TenantScope` (the binding's, not the envelope's claim).
4. **Handoff producer** — `/v1/handoff/HandoffProducer.php` — converts a `VerifiedIngress` into an integrity-bound `HandoffParcel`. `HandoffParcel` carries `TenantScope`.
5. **Handoff receiver** — `/v1/handoff/HandoffReceiver.php` — re-asserts integrity, enrollment, principal class, and tenant at the internal-boundary receiver. Produces `AcceptedHandoff` carrying `TenantScope` (re-resolved at receipt).
6. **Landing coordinator** — `/v1/landing/LandingCoordinator.php` — re-asserts at landing, invokes the lander, cross-checks the receipt's tenant against the request's tenant. `LandingRequest` and `LandedReceipt` carry `TenantScope`.
7. **Composition** — `/v1/pipeline/V1Pipeline.php` — the single straight-line composition seam over the four boundary components above.

Dev/test wiring of these four boundary components into a runnable `V1Pipeline` lives at `/v1/Composition/DevPipelineFactory.php`; production wiring against caller-supplied PDOs lives at `/v1/Composition/ProductionComposition.php` (see the "Production composition" section below).

The transport-boundary contract `/v1/Contract/Transport/` (`AgentRequest`, `AgentEntryPoint`, `InvalidTransportInput`) sits in flow order *before* the pipeline above: a transport adapter parses its wire format, attaches a server-authenticated Agent identity, and presents an `AgentRequest` to an `AgentEntryPoint`. The first `AgentEntryPoint` implementation is `/v1/EntryPoint/PipelineEntryPoint.php`, which constructs the SDC envelope via `EnvelopeFactory::create(...)` and hands the authenticated Agent identity plus envelope into `V1Pipeline::process(...)`. The entry point does NOT pre-authorize tenant scope; the envelope's `TenantClaim` remains a claim until `IngressVerifier` re-stamps it against the enrollment binding.

Reviewer-facing reference adapters demonstrating the transport-side composition idiom live under `/v1/TransportExamples/` — inspection-grade only, NOT production transports (which live OUTSIDE `/v1/`).

Persistent state — when the deferred contracts have substrate-backed adapters — flows through `/v1/contract/Storage/TenantPartitionedStorage.php`, the substrate contract that scopes every operation to a single `TenantScope`. This is not itself a v1 boundary; it is the substrate-layer half of multi-tenancy defense in depth.

## Audit boundaries

Tenant-local audit (`/v1/audit/`) is emitted at three v1 boundaries:

- **Ingress envelope** — `BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE` — by `IngressVerifier`.
- **Internal handoff** — `BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF` — by `HandoffReceiver`.
- **Landing** — `BoundaryAuditVocabulary::BOUNDARY_LANDING` — by `LandingCoordinator`.

Each accepted and rejected call at these boundaries emits exactly one `BoundaryAuditRecord` via the injected `BoundaryAuditWriter`. Accept/reject is carried by `BoundaryAuditVocabulary::OUTCOME_ACCEPTED` / `BoundaryAuditVocabulary::OUTCOME_REJECTED`, not by splitting boundary identifiers. Accepted records always carry `BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE` in the reason slot.

`BoundaryAuditRecord` carries a **discriminated** tenant slot: either a `TenantScope` (for paths where server-asserted scope has been resolved) or exactly the `BoundaryAuditVocabulary::NO_TENANT_CONTEXT` sentinel string (for the three pre-resolution rejection paths — unauthenticated, enrollment-not-found, enrollment-not-found-on-receipt). No other string is accepted; consumers type-switch.

A fourth boundary identifier, `BoundaryAuditVocabulary::BOUNDARY_AGENT_AUTHENTICATION`, is defined but currently unused: it is an intentional placeholder for the Agent-authentication boundary surface named in `v1-foundation-scope.md` §1 ("Every Agent authentication outcome...produces a tenant-local audit record"), which has not yet been built inside `/v1/`. No emission site references it; v1 will not emit against it until the corresponding boundary component lands.

## Deferred interfaces (no implementations inside /v1/)

These contracts are awaiting implementation. Implementations MUST NOT be added inside `/v1/` without an explicit Strategist step:

- `Throughline\V1\Contract\Enrollment\EnrollmentBindingStore`
- `Throughline\V1\Audit\BoundaryAuditWriter`
- `Throughline\V1\Handoff\HandoffIntegrityBinder`
- `Throughline\V1\Handoff\HandoffIntegrityVerifier`
- `Throughline\V1\Landing\EnvelopeLander`

## Hard exclusions

- **No writeback** — no Agent, ingress, internal-handoff, or landing path reaches a source system (`product-boundaries.md`; `governance-model.md`; `connector-agent-charter.md` §3).
- **No governance logic** — no access matrix, expected entitlements, joiner/mover/leaver, SoD, certification, drift classification, or reconciliation outcomes (`governance-model.md`; `product-boundaries.md`).
- **No identity resolution** — no matching, deduplication, orphan handling, account-to-person binding, or HRIS-derived identity (`connector-agent-charter.md` §3, §4).
- **No cross-tenant query path** — no v1 read or write reaches more than one tenant in a single resolution (`multi-tenancy-foundation.md` §1, §2; `auth-mechanisms.md` §7).
- **No operator UI/API against tenant data** — no human-operator surface; consequently no operator identity topology, MFA/step-up, session model, or per-tenant operator authorization store (`auth-charter.md` §9; `auth-mechanisms.md` §10).
- **No transport in this directory yet** — no HTTP, queue, serializer, or external entry point lives in `/v1/`; the pipeline is inert until a transport step is taken.

See `INVARIANTS.md` for the §3 acceptance invariants mapped to their enforcement sites.

## Verifying v1

Three CLI entrypoints under `/v1/Verify/`:

- `php v1/Verify/run.php`        — structural checks (reflection + source scan).
- `php v1/Verify/behavioral.php` — behavioral checks (in-file doubles drive the existing verifiers through their fail-closed and accepted paths).
- `php v1/Verify/all.php`        — both, CI-style: exit `0` both green; exit `1` any failure; exit `2` environmental failure (no autoloader, non-CLI SAPI).
- `php v1/Composition/smoke.php` — end-to-end happy-path smoke through `V1Pipeline` + all five in-memory adapters; exit `0` = `v1 smoke: OK`; exit `1` = invariant miss; exit `2` = environmental failure.
- `php v1/Composition/smoke_full.php` — composes all three layered adapters (`PersistedBoundaryAuditWriter` via `SplitBoundaryAuditWriter`, `PersistedEnrollmentBindingStore`, `PersistedEnvelopeLander`) on three independent in-memory `TenantPartitionedStorage` instances; exit `0` = `v1 smoke (fully persisted): OK`; exit `1` = invariant miss; exit `2` = environmental failure.
- `php v1/Composition/smoke_postgres.php` — same composition shape on Postgres via `buildOnPostgres`; gated by `V1_VERIFY_PG_DSN`; prints `pg_skipped: <reason>` and exits 0 when the env var is unset or the DSN names a system database (`postgres`, `template0`, `template1`); on a real run prints `v1 smoke (postgres): OK` plus an `info: created schema v1_t_acme_<runid>` line so the caller can clean up.

Structural Check I (executed inside `php v1/Verify/run.php`) reconciles `/v1/Verify/PRODUCTION_MANIFEST.php` against the on-disk file tree under `/v1/`: every manifest entry must exist on disk, and every v1 production `.php` file (excluding `/v1/Verify/` harness files and per-directory `README.md`) must appear in the manifest. Adding or removing a v1 production file requires updating the manifest in the same change.

See `Verify/README.md` for suite details and failure-triage rules, and `INVARIANTS.md` for the per-invariant enforcement-site map.

## Adapter set (dev/test)

Each deferred contract in v1 now has at least one **dev/test** adapter satisfying it. These are NOT production substrates; persistent, KMS-backed, and database-backed adapters remain deferred until a Strategist step explicitly authorizes one.

- `/v1/Adapter/Enrollment/InMemoryEnrollmentBindingStore.php` — satisfies `EnrollmentBindingStore`; one-Agent-one-tenant enforced at construction.
- `/v1/Adapter/Audit/InMemoryBoundaryAuditWriter.php` — satisfies `BoundaryAuditWriter`; append-only; tenant-scoped readback `recordsForTenant(TenantScope)` for harness/CI.
- `/v1/Adapter/Handoff/HmacHandoffIntegrityBinder.php` + `/v1/Adapter/Handoff/HmacHandoffIntegrityVerifier.php` — satisfy the matched binder/verifier pair, sharing one `/v1/Adapter/Handoff/InMemoryIntegrityKeyHolder.php`; HMAC-SHA-256, constant-time comparison, per-tenant key custody.
- `/v1/Adapter/Landing/InMemoryEnvelopeLander.php` — satisfies `EnvelopeLander`; tenant-partitioned at insertion; tenant-scoped readback `landingsForTenant(TenantScope)` for harness/CI.

## Layered adapters

Each layered adapter implements a v1 deferred contract by delegating per-tenant persistence to a `TenantPartitionedStorage` instance. Substrate-layer scoping is the storage adapter's responsibility; application-layer scoping is the layered adapter's (per `multi-tenancy-foundation.md` §4, defense in depth).

- `/v1/Adapter/Audit/PersistedBoundaryAuditWriter.php` — satisfies `BoundaryAuditWriter`; rejects no-tenant-sentinel records (`'persisted_writer_rejects_sentinel'`) by design.
- `/v1/Adapter/Audit/SplitBoundaryAuditWriter.php` — fan-out `BoundaryAuditWriter`; routes tenant-scoped records to one delegate, sentinel records to another, by the discriminated tenant slot.
- `/v1/Adapter/Enrollment/PersistedEnrollmentBindingStore.php` — satisfies `EnrollmentBindingStore`; resolves agent identity to tenant via per-tenant point-lookups over a frozen authorized-tenant list (no cross-tenant scan).
- `/v1/Adapter/Landing/PersistedEnvelopeLander.php` — satisfies `EnvelopeLander`; envelope round-trips byte-equal through JSON; no normalization or payload interpretation.

## Storage substrates

`TenantPartitionedStorage` is the substrate contract every layered adapter consumes. Two substrates exist today:

- `/v1/Adapter/Storage/InMemoryTenantPartitionedStorage.php` — **dev/test reference**; partition map keyed by `TenantScope::$value`; cross-tenant reads/writes structurally impossible.
- `/v1/Adapter/Storage/PostgresTenantPartitionedStorage.php` — **production-track**; schema-per-tenant (`v1_t_<tenant>` with a `kv` table per schema); tenant-value whitelist `^[a-z0-9_-]{1,64}$` enforces substrate-layer defense-in-depth; `PDOException` collapses to `StorageFailed` with the contract's reserved reason-code vocabulary.

A SQLite-backed dev-environment-persistent substrate was named in earlier step plans but is **absent on this branch**; if and when one is wanted, it joins this list under a future Strategist-authorized step.

The two substrates are **mutually drop-in compatible** from the layered adapters' perspective: none of the layered adapters needs modification to switch substrates. Substrate-level encryption at rest, row-level security policies, KMS-backed key custody, and connection-pool management are NOT v1 foundation properties; they remain deferred until a Strategist step explicitly authorizes one. Check G in `/v1/Verify/StructuralChecks.php` exempts `/v1/Adapter/Storage/` for SQL-statement substrings only (Step 51 narrowing); PHP-method-call writeback shapes (`->save(`, `->persist(`) remain forbidden everywhere.

## Production composition

A runnable production composition surface lives at `/v1/Composition/`. `ProductionPipelineConfig.php` is the typed, immutable configuration object naming the four caller-supplied PDO handles (audit, enrollment, landing, sentinel), the HMAC integrity-key map, and the bytewise-deterministic JSON encoder/decoder pair. `ProductionComposition.php::build(ProductionPipelineConfig)` returns a `V1Pipeline` wired against `PersistedBoundaryAuditWriter` (via `SplitBoundaryAuditWriter`, with the sentinel sink routed to `PersistedSentinelBoundaryAuditWriter`), `PersistedEnrollmentBindingStore`, the matched `HmacHandoffIntegrityBinder` / `HmacHandoffIntegrityVerifier` pair over `InMemoryIntegrityKeyHolder`, and `PersistedEnvelopeLander`. The three tenant-scoped substrates (audit, enrollment, landing) each sit on their own caller-supplied `PostgresTenantPartitionedStorage` instance; the sentinel substrate is `PostgresSentinelAuditStorage` (flat-table, no schema-per-tenant — because sentinel records carry no tenant by construction).

Sentinel-tagged audit records (cross-cutting events without an authoritative tenant) are persisted to a Postgres flat table via `PostgresSentinelAuditStorage` + `PersistedSentinelBoundaryAuditWriter`, symmetrically with the tenant-scoped audit path: each writer fails closed on the wrong slot (the tenant-scoped writer rejects sentinel records; the sentinel writer rejects tenant-scoped records).

The production composition has no global state, no static singletons, and no environment reads inside `/v1/`; the caller owns PDO construction and integrity-key custody. The dev/test composition root (`DevPipelineFactory`) remains canonical for in-suite proofs and CLI smokes.

## Transport contract and entry point

`/v1/Contract/Transport/` defines `AgentRequest` (raw envelope payload + server-authenticated Agent identity), `AgentEntryPoint` (the `accept(AgentRequest): LandedReceipt` boundary), and `InvalidTransportInput` (the transport-side rejection vocabulary). `/v1/EntryPoint/PipelineEntryPoint.php` is the first `AgentEntryPoint` implementation: it constructs an `Envelope` via `EnvelopeFactory::create(...)` and invokes `V1Pipeline::process(...)`. The transport-side wire-format parser and authentication scheme live OUTSIDE `/v1/`; HTTP boundaries, queue consumers, gRPC services, and CLI ingest tools all compose this class with their own.

## Transport examples

`/v1/TransportExamples/` ships reviewer-facing reference adapters that demonstrate the composition idiom — agent authentication, wire parsing, `AgentEntryPoint` invocation, exception-to-response mapping, and the success shape produced from a `LandedReceipt` — without prescribing a framework. Currently three examples ship: `HttpEntryPointExample` (HTTP request/response shape), `CliEntryPointExample` (CLI argv/stdin/stdout/stderr shape), and `QueueConsumerExample` (async queue-message/ack-retry-discard verdict shape). All three examples follow the same four-step composition idiom (authenticate, parse, request, invoke + map) with different wire-shape mappings. The queue example differs from the other two by mapping v1 exceptions to a retry-vs-discard verdict instead of a synchronous response, reflecting the async transport's structural concern: which failure modes can succeed on a future attempt versus which cannot.

Examples here are **inspection-grade only**. They do NOT introduce v1-side state, do NOT broaden catches, do NOT pre-authorize tenant scope, and are framework-free. Real transports (HTTP frameworks, queue consumers, gRPC services) live OUTSIDE `/v1/` and consume the entry point; the examples illustrate the boundary, not the implementation.

The `HE`-series, `CL`-series, and `QU`-series in `/v1/Verify/BehavioralChecks.php` pin each example's exception-to-response mapping (status code / exit code / verdict) and happy-path output shape: `HE` pins HTTP status codes (401 / 400 / 400 / 400 / 422 / 403 / 422 / 422) and the 202 success body; `CL` pins BSD-sysexits exit codes (64 / 64 / 65 / 64 / 65 / 77 / 65 / 65) and the single-line `landed: <tenant>/<envelope_id> @ <iso-timestamp>` stdout; `QU` pins the `'ack' | 'retry' | 'discard'` verdict — `LandingRejected` maps to `'retry'` (substrate-side failure may succeed on a later attempt), every other v1 exception maps to `'discard'` (permanent), and `LandedReceipt` maps to `'ack'` with a serialized receipt snapshot. `HE-INT`, `CL-INT`, and `QU-INT` all prove end-to-end composition through `DevPipelineFactory::buildWithRecorders` and the real `PipelineEntryPoint`.

## Manifest-as-truth

`/v1/Verify/PRODUCTION_MANIFEST.php` is the canonical list of v1 production files that MUST be present on disk; `StructuralChecks::checkI_manifestVsDisk` asserts the manifest and the on-disk file tree under `/v1/` agree in both directions. Adding a v1 production file requires adding its path to the manifest in the same change; removing one requires removing its path. The manifest is the structural truth — if it disagrees with the file tree, Check I surfaces the disagreement on the next `php v1/Verify/run.php` run.

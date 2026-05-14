# V1 Pipeline

`V1Pipeline` is the sole composition seam for the v1 boundary chain:

```
Ingress → Handoff (produce) → Handoff (receive) → Landing
```

It is a thin, fail-closed composition. The pipeline owns no policy: no
checks, no audit emissions, no transformation between steps, and no
try/catch. Each composed component is itself fail-closed and emits its
own tenant-local audit at its own boundary (per
`v1-foundation-scope.md` §3 and `auth-mechanisms.md` §6, §8).

## Inventory

- `V1Pipeline.php` — the four-boundary orchestrator. Stateless beyond four readonly dependencies (`IngressVerifier`, `HandoffProducer`, `HandoffReceiver`, `LandingCoordinator`). One public method, `process(string $authenticatedAgentIdentity, Envelope $envelope): LandedReceipt`.

## Type discipline

The pipeline holds no tenant slot of its own. Authority flows through it as a `TenantScope` from the moment `IngressVerifier` resolves the envelope's `TenantClaim` against the enrollment binding: `VerifiedIngress::tenant` → `HandoffParcel::tenant` → `AcceptedHandoff::tenant` → `LandingRequest::tenant` → `LandedReceipt::tenant`. The orchestrator threads each carrier through the next boundary unchanged; it never reads or compares the carried `TenantScope` itself.

## Charter contracts

`process()` is straight-line and catches nothing. Any rejection —
`IngressRejected`, `HandoffRejected`, `LandingRejected`,
`EnvelopeRejected`, `EnrollmentBindingNotFound`, `StorageFailed`, or
any other component-thrown exception — propagates untouched. The
boundary that detected the failure has already audited it (or, in the
case of substrate exceptions that escape `LandingCoordinator`'s narrow
`LandingRejected` catch, propagates unaudited by design); the pipeline
neither duplicates, suppresses, nor supplements that audit.

The order — verify, produce, receive, coordinate — is normative: per
`multi-tenancy-foundation.md` §1, scope flows in and is re-asserted at
every receiver. Rearranging these steps would weaken that property.
Check H in `/v1/Verify/StructuralChecks.php` asserts the straight-line
shape on every harness run.

## Composition

`V1Pipeline` is composed in two ways on this branch, plus one transport-side wrapper:

- **Dev/test**: `/v1/Composition/DevPipelineFactory.php` exposes `build`, `buildWithRecorders`, `buildWithSplitAudit`, `buildFullyPersisted`, and `buildOnPostgres` — the dev/test composition roots.
- **Production**: `/v1/Composition/ProductionComposition.php::build(ProductionPipelineConfig)` returns a `V1Pipeline` wired over three caller-supplied Postgres PDOs.
- **Transport entry**: `/v1/EntryPoint/PipelineEntryPoint.php` is the first `AgentEntryPoint` implementation; it constructs an `Envelope` from `AgentRequest::rawEnvelopePayload` via `EnvelopeFactory::create(...)` and invokes `$pipeline->process(...)`. The transport-side wire-format parser and authentication scheme live OUTSIDE `/v1/`.

Implementations of `EnrollmentBindingStore`, `BoundaryAuditWriter`, `HandoffIntegrityBinder`, `HandoffIntegrityVerifier`, and `EnvelopeLander` ship as dev/test and layered adapters under `/v1/Adapter/`; they are dependencies of the components this pipeline composes, not of the pipeline itself.

## Behavioral coverage

`P`-series exercises `V1Pipeline::process()` end-to-end composition (happy path and per-boundary rejection paths). `CR`-series proves no cross-tenant query path exists. `AL-INT` proves the lander integrates correctly through the full pipeline. `CT`-series proves audit and landing readbacks remain strictly partitioned by the binding's `TenantScope` under interleaved multi-tenant load. See `/v1/Verify/BehavioralChecks.php`.

## Manifest discipline

Every .php file in this directory is listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by `StructuralChecks::checkI_manifestVsDisk`. Adding a boundary-source file requires adding its path to the manifest; removing one requires removing the path. Drift in either direction surfaces immediately as a Check I failure.

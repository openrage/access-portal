# v1 Entry Point

This directory holds implementations of the `AgentEntryPoint` contract from `/v1/Contract/Transport/AgentEntryPoint.php`. Each implementation bridges an authenticated `AgentRequest` to a `V1Pipeline` invocation; no other behavior lives here.

## Inventory

- `PipelineEntryPoint.php` — first implementation of `AgentEntryPoint` (the transport contract at `/v1/Contract/Transport/AgentEntryPoint.php`). Bridges an authenticated `AgentRequest` to a `V1Pipeline` invocation. Stateless beyond its single readonly `V1Pipeline` dependency.

## Contract role

This directory holds implementations of the `AgentEntryPoint` contract. The contract itself is mechanism-free — no HTTP, no framework, no wire format, no auth scheme is named in this directory or in the contract. `PipelineEntryPoint::accept(AgentRequest): LandedReceipt` does exactly two things:

1. Construct an `Envelope` via `EnvelopeFactory::create($request->rawEnvelopePayload)`.
2. Invoke `$this->pipeline->process($request->authenticatedAgentIdentity, $envelope)` and return its `LandedReceipt`.

`EnvelopeRejected` from the factory and any v1 pipeline exception (`IngressRejected`, `HandoffRejected`, `LandingRejected`) propagate untouched. The transport's response-mapping layer translates these to its native failure shape.

## Boundary discipline

- The entry point **catches NOTHING**. Exceptions propagate as the wire-stable contract to the transport; the transport translates them into HTTP statuses / queue NACKs / RPC errors / CLI exits, never this class.
- The entry point performs NO logging, NO telemetry, NO env reads, NO header reads, NO side effect beyond the pipeline call.
- The entry point does NOT pre-authorize tenant scope. The envelope's `tenant_claim` is a CLAIM authored by the Agent; v1's ingress boundary (`IngressVerifier`) re-verifies it against the enrollment binding per `v1-foundation-scope.md` §3.
- The entry point exposes exactly one public method: `accept(AgentRequest): LandedReceipt`. No `acceptBatch`, no `acceptAsync`, no `acceptWithContext`, no inspection or instrumentation surface.

## Where transports plug in

Transports — HTTP boundaries, queue consumers, gRPC services, CLI ingest tools — live OUTSIDE `/v1/`. Each transport's responsibility is two-fold: authentication (produce an `authenticatedAgentIdentity` string) and wire parsing (produce a `rawEnvelopePayload` array). The transport then constructs an `AgentRequest` (which performs its own fail-closed validation) and calls `(new PipelineEntryPoint($pipeline))->accept($request)`. Any exception that propagates is the transport's to translate into its native failure shape.

## Test coverage

The Transport contract that `PipelineEntryPoint` implements is covered by the `TCT` series (TC-T1 through TC-T4) in `/v1/Verify/BehavioralChecks.php`: interface shape on `AgentEntryPoint`, the readonly-property surface on `AgentRequest`, `AgentRequest`'s constructor fail-closed cases against `InvalidTransportInput`, and the closed reason-code set the transport contract exposes. The `PC` series (PC1–PC7) confirms `ProductionComposition::build` returns a `V1Pipeline` instance suitable for composition with this entry point. No behavioral case currently targets `PipelineEntryPoint::accept` directly; the harness exercises the entry point only structurally through the Transport contract and Production composition coverage.

## Manifest discipline

`PipelineEntryPoint.php` is listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by Check I on each harness run. Adding any new `AgentEntryPoint` implementation under this directory requires adding its path to the manifest in the same change; removing one requires removing its path. Per-directory `README.md` files are explicitly out of the manifest's scope (Step 74).

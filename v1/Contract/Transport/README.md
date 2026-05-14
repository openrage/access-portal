# v1 Contract — Transport Boundary

This directory holds the **transport contract** that every transport surface (HTTP boundary, queue consumer, gRPC service, CLI ingest tool) MUST conform to. The contract is mechanism-free: no HTTP, no framework, no wire format, no auth scheme named here.

## Inventory

- `AgentEntryPoint.php` — single-method interface `accept(AgentRequest): LandedReceipt`. The narrow contract every transport implementation conforms to.
- `AgentRequest.php` — readonly value object with two public readonly properties: `string $authenticatedAgentIdentity` (validated non-empty, no leading/trailing whitespace at construction) and `array $rawEnvelopePayload` (validated non-empty at construction). Fail-closed at construction via `InvalidTransportInput`.
- `InvalidTransportInput.php` — `final class InvalidTransportInput extends \RuntimeException`. Single one-arg `__construct(string $reasonCode)`; the reason code is the entire exception message. Closed reason-code set: `'empty_agent_identity'`, `'whitespace_agent_identity'`, `'empty_envelope_payload'`.

## Type discipline

`AgentEntryPoint::accept(AgentRequest): LandedReceipt` is the one-method interface every transport implementation conforms to. `AgentRequest`'s two readonly properties are validated at construction; `InvalidTransportInput` is the construction-failure shape with three reserved reason codes (see Inventory). The transport carries no `TenantScope` — it carries an authenticated Agent identity and a raw envelope payload only. Server-asserted tenant scope is resolved INSIDE v1 by `IngressVerifier`; the envelope's `tenant_claim` remains an Agent-authored CLAIM until ingress re-stamps it.

## Two-layer boundary

The transport↔v1 boundary has two layers, each with strictly delimited responsibilities:

- **Transport layer.** Owns:
  - The authentication scheme that produces a verified Agent identity (mTLS, signed-JWT, API-token, mutually-authenticated session — the transport picks one).
  - The wire format and parsing into a raw associative array (JSON body, CBOR, protobuf — the transport picks one).
  - The request/response lifecycle (status codes, headers, content negotiation).
  - The response-mapping layer that translates v1 exceptions into the transport's native failure shape.
  Produces an `AgentRequest`.

- **v1 layer.** Owns:
  - Envelope construction from the raw payload via `EnvelopeFactory::create($request->rawEnvelopePayload)`.
  - `V1Pipeline` invocation with the authenticated Agent identity plus the constructed envelope.
  - Returning the resulting `LandedReceipt` or propagating the v1-canonical exception untouched.
  Implements `AgentEntryPoint::accept(AgentRequest): LandedReceipt`.

## What does not cross

Per `security-charter.md` §2.2, SDC envelopes are the only thing that crosses the SaaS ↔ Agent boundary. The transport produces an `AgentRequest` whose `rawEnvelopePayload` becomes an `Envelope` inside the entry point; nothing else from the wire format enters v1 scope. Headers, cookies, content-types, request IDs, trace contexts — all transport concerns, none of them v1 concerns.

## What v1 re-asserts

Per `v1-foundation-scope.md` §3, tenant scope, principal class, and integrity are re-asserted INSIDE v1 by `IngressVerifier`, `HandoffReceiver`, and `LandingCoordinator`. The transport's verification of agent identity does NOT pre-authorize tenant scope. The envelope's tenant claim is re-verified against the enrollment binding — that re-verification is the load-bearing v1 boundary, not the transport's auth check.

## Charter contracts

**Exception types and reason codes ARE the wire-stable contract** between v1 and the transport's response-mapping layer. An `AgentEntryPoint` implementation MUST NOT catch, wrap, log, or transform any exception from envelope construction or pipeline invocation. A transport's mapping table from v1 exception → status code is the transport's design decision, not v1's.

Construction-time fail-closed on the transport→v1 boundary surfaces via `InvalidTransportInput` with the three reserved reason codes (see Inventory). Implementations SHOULD NOT introduce new reason codes here.

## What this contract is NOT

- NOT consumed by `IngressVerifier`, `HandoffReceiver`, `LandingCoordinator`, or `V1Pipeline`. It sits ABOVE them — the entry point invokes the pipeline, not the other way around.
- NOT an observation surface. Telemetry, metrics, logging are NOT part of this contract. A transport MAY add them around the `accept()` call; v1 itself does not.
- NOT a routing/dispatch surface. One Agent, one envelope, one receipt or one exception — no batching, no async, no context propagation.

## Where this contract is consumed

- `/v1/EntryPoint/PipelineEntryPoint.php` is the first (and currently only) `AgentEntryPoint` implementation. It constructs an `Envelope` from `AgentRequest::rawEnvelopePayload` via `EnvelopeFactory::create(...)` and invokes `$pipeline->process(...)`. Catches nothing — `EnvelopeRejected` from the factory and any v1 pipeline exception propagate untouched.
- Transport implementations themselves (HTTP boundaries, queue consumers, gRPC services, CLI ingest tools) live OUTSIDE `/v1/`. They consume `PipelineEntryPoint` (or any future `AgentEntryPoint` implementation under `/v1/EntryPoint/`) and own their own wire-format parsing and authentication scheme.

## Manifest discipline

Every .php file in this directory is listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by `StructuralChecks::checkI_manifestVsDisk`. Adding a contract file requires adding its path to the manifest; removing one requires removing the path. Drift in either direction surfaces immediately as a Check I failure.

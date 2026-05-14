# v1 Transport Examples

Reviewer-facing examples of how a transport layer composes the v1 transport contract. Code here is NOT production. Real transports (HTTP frameworks, queue consumers, gRPC services) live OUTSIDE `/v1/` and consume `/v1/EntryPoint/PipelineEntryPoint`. The examples here illustrate the composition idiom — wire parsing + authentication + `AgentEntryPoint` invocation + exception-to-response mapping — deliberately framework-free so the v1 boundary stays visible.

## Inventory

- `HttpEntryPointExample.php` — example HTTP transport adapter. Takes `array $serverVars, string $rawBody, AgentEntryPoint $entryPoint` (the entry point via constructor) and returns `array{status: int, body: array}`. No framework, no router, no DI container; the response is a structured array rather than a wire string so the reader can see shape directly.
- `CliEntryPointExample.php` — example CLI transport adapter. Takes `array $argv, string $stdin, AgentEntryPoint $entryPoint` (the entry point via constructor) and returns `array{exit_code: int, stdout: string, stderr: string}`. Reads agent identity from `$argv[1]` and the envelope payload from stdin; emits a single-line `landed: <tenant>/<envelope_id> @ <iso-timestamp>` on success or a reason code on stderr on failure. Exit codes follow BSD sysexits conventions (0 / 64 / 65 / 77).
- `QueueConsumerExample.php` — example queue-consumer transport adapter. One message per call; receives a `QueueMessage` (message id, authenticated agent identity, raw envelope payload — already fetched and parsed by the transport layer) and returns a `QueueVerdict` (disposition `'ack' | 'retry' | 'discard'`, reason code, optional receipt snapshot). The three classes (`QueueConsumerExample`, `QueueMessage`, `QueueVerdict`) live in one file because the message/verdict are reference fixtures specific to this example, not reusable v1 contracts. No broker SDK; the transport layer above the example owns message fetch + ack/nack mechanics.

## Composition idiom

Every transport implementation follows the same four-step shape, regardless of wire format:

1. **Authenticate the Agent.** Verify the transport's auth scheme (mTLS, signed JWT, API token, mutually-authenticated session); produce an opaque `authenticatedAgentIdentity` string. `HttpEntryPointExample` reads `HTTP_X_AGENT_IDENTITY`; `CliEntryPointExample` reads `$argv[1]`; `QueueConsumerExample` reads `QueueMessage::$authenticatedAgentIdentity` (the transport above the example has already authenticated the message's producer). A real transport verifies a signed token or session.
2. **Parse the wire body** into a raw associative array. `HttpEntryPointExample` and `CliEntryPointExample` call `json_decode`; `QueueConsumerExample` receives the parsed array directly (the transport layer parsed the broker's wire format before invoking the consumer). A real transport may use protobuf, CBOR, msgpack, etc.
3. **Construct an `AgentRequest`** at the v1 boundary. `AgentRequest`'s constructor fail-closes via `InvalidTransportInput` on empty/whitespace identity or empty payload — the same value object regardless of wire format.
4. **Invoke `$entryPoint->accept($request)`** and translate the resulting `LandedReceipt` or v1 exception into the transport's native response shape (HTTP status/body for `HttpEntryPointExample`; exit code + stdout/stderr for `CliEntryPointExample`; ack/retry/discard verdict for `QueueConsumerExample`). The queue example maps to an **ack/retry/discard verdict** rather than a status code or exit code, because async transports decide retryability rather than report failure to a synchronous caller.

## Charter contracts

Examples in this directory MUST be self-contained and framework-free. They MUST NOT introduce v1-side state, MUST NOT broaden catches beyond the documented v1 exception types, and MUST NOT pre-authorize tenant scope — the envelope's `tenant_claim` remains an Agent-authored CLAIM that v1's ingress boundary re-verifies against the enrollment binding. If an example references a framework or transport library, it belongs in a separate project that consumes v1, not under `/v1/TransportExamples/`.

## Exception-to-status mapping (illustrative)

`HttpEntryPointExample` uses one possible convention:

- Missing `HTTP_X_AGENT_IDENTITY` header → **401** (`missing_agent_identity`).
- `json_decode` returns non-array → **400** (`malformed_request_body`).
- `InvalidTransportInput` (transport-side malformation: empty identity, whitespace identity, empty payload) → **400** (reason code from `$e->getMessage()`).
- `EnvelopeRejected` (envelope construction failed) → **422** (reason code from `$e->reasonCode()`).
- `IngressRejected` (server-asserted tenant binding failed) → **403** (reason code from `$e->reasonCode()`).
- `HandoffRejected` (internal handoff failed) → **422** (reason code from `$e->reasonCode()`).
- `LandingRejected` (landing-boundary application failure) → **422** (reason code from `$e->reasonCode()`).
- Successful `LandedReceipt` → **202** with `{tenant, envelope_id, landed_at}` in the body.

Production transports MAY map these differently based on their API design. The mapping above is illustrative; nothing in v1 forces this convention. The example deliberately uses narrow catches — one arm per v1 exception type — never a broad `\Throwable` catch.

## Exception-to-exit-code mapping (illustrative)

`CliEntryPointExample` uses one possible convention, following BSD sysexits:

- Missing `$argv[1]` (agent identity) → **64** (`EX_USAGE`) with stderr `missing_agent_identity`.
- Empty stdin (no envelope payload) → **64** (`EX_USAGE`) with stderr `missing_envelope_payload`.
- `json_decode` returns non-array → **65** (`EX_DATAERR`) with stderr `malformed_request_body`.
- `InvalidTransportInput` (transport-side malformation) → **64** (`EX_USAGE`) with stderr `<reason_code>` from `$e->getMessage()`.
- `EnvelopeRejected` (envelope construction failed) → **65** (`EX_DATAERR`) with stderr from `$e->reasonCode()`.
- `IngressRejected` (server-asserted tenant binding failed) → **77** (`EX_NOPERM`) with stderr from `$e->reasonCode()`.
- `HandoffRejected` (internal handoff failed) → **65** (`EX_DATAERR`) with stderr from `$e->reasonCode()`.
- `LandingRejected` (landing-boundary application failure) → **65** (`EX_DATAERR`) with stderr from `$e->reasonCode()`.
- Successful `LandedReceipt` → **0** with stdout one line: `landed: <tenant>/<envelope_id> @ <iso-timestamp>` (timestamp formatted via `\DateTimeInterface::ATOM`).

Production CLI tools MAY map these differently. The mapping above is illustrative; nothing in v1 forces this convention. The example deliberately uses narrow catches — the same five-arm shape as `HttpEntryPointExample`, with CLI-specific exit codes instead of HTTP status codes.

## Exception-to-verdict mapping (illustrative)

`QueueConsumerExample` uses one possible convention for the ack/retry/discard decision:

- `InvalidTransportInput` (transport-side malformation) → `'discard'` with reason from `$e->getMessage()`. The message is structurally invalid; retrying will not help.
- `EnvelopeRejected` (envelope construction failed) → `'discard'` with reason from `$e->reasonCode()`. The envelope is malformed at the contract level.
- `IngressRejected` (server-asserted tenant binding failed) → `'discard'` with reason from `$e->reasonCode()`. The agent is not authorized for the claimed tenant — never succeeds on retry.
- `HandoffRejected` (internal handoff failed, including integrity-binding failures) → `'discard'` with reason from `$e->reasonCode()`. The integrity binding is broken or the parcel content is tampered.
- `LandingRejected` (landing-boundary application failure) → `'retry'` with reason from `$e->reasonCode()`. The substrate may have been transiently unavailable; the message MAY succeed on a future attempt. The transport above the example decides how many retries before declaring the message dead-lettered.
- Successful `LandedReceipt` → `'ack'` with empty reason and a `receiptSnapshot` carrying `{tenant, envelope_id, landed_at}` (timestamp formatted via `\DateTimeInterface::ATOM`).

The retry-vs-discard split is the unique structural insight: substrate-layer failures (`LandingRejected`) are retryable; application-layer rejections (everything else) are permanent. Production queue consumers MAY differ — for example, counting retries before discarding, distinguishing transient-vs-permanent within `LandingRejected` by inspecting the reason code, or treating `IngressRejected` as a poison-message signal worth alerting on. The mapping above is illustrative; nothing in v1 forces this convention.

## Manifest discipline

Every .php file in this directory is listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by `StructuralChecks::checkI_manifestVsDisk`. Adding an example file requires adding its path to the manifest; removing one requires removing the path. Drift in either direction surfaces immediately as a Check I failure.

# SDC v1 Envelope Contract

This directory defines the **SDC v1 envelope** — the single shape that crosses
the SaaS ↔ Agent boundary in v1.

## Inventory

- `Envelope.php` — readonly value object for an SDC v1 envelope. Tenant slot is a `TenantClaim` (an Agent-authored CLAIM, never authority); the remaining fields are five bare strings (`contractVersion`, `envelopeId`, `principalClass`, `sourceType`), one `DateTimeImmutable` (`producedAt`), and one `array` (`observationPayload`) opaque to v1.
- `EnvelopeFactory.php` — the sole construction path from an Agent-supplied raw array. Fail-closed at every defect. Performs missing/unexpected/wrong-type/empty pre-checks against a closed `REQUIRED_KEYS` set, then wraps the tenant slot via `TenantClaim` and the `produced_at` string via `\DateTimeImmutable` in two narrow `try/catch` blocks before invoking `Envelope`'s constructor with named arguments.
- `EnvelopeRejected.php` — single failure shape; `final class EnvelopeRejected extends \RuntimeException` with a one-argument constructor and a `reasonCode()` accessor. Carries no field values, no source data, and no payload content by design — a rejection cannot leak the very content the envelope failed to carry safely.

## Type discipline

`Envelope`'s constructor parameters, in declared order, are also its readonly properties:

- `string $contractVersion` — must equal `Envelope::CONTRACT_VERSION_V1` (`'sdc/v1'`).
- `string $envelopeId` — non-empty, no leading/trailing whitespace, length ≤ 128.
- `TenantClaim $tenantClaim` — Agent-authored CLAIM, never authority. Validated by `TenantClaim`'s own constructor; the type-system shape here proves that has happened.
- `string $principalClass` — must equal `Envelope::PRINCIPAL_CLASS_AGENT` (`'agent'`).
- `string $sourceType` — non-empty, no leading/trailing whitespace, length ≤ 64.
- `DateTimeImmutable $producedAt` — already parsed when the constructor sees it; the factory translates a parse defect to `'invalid_produced_at'` before construction.
- `array $observationPayload` — non-empty; every key is a non-empty string. Payload bytes are opaque to v1; no normalization or interpretation.

The tenant slot is `TenantClaim`, not `string`. Downstream pipeline components consume `TenantScope` (server-asserted, resolved against the enrollment binding) from ingress onward; this directory only handles the CLAIM end.

## Closed reason-code set

`EnvelopeFactory::create` throws `EnvelopeRejected` with one of six lowercase pre-construction reason codes:

- `'missing_required_field'` — at least one key in the closed `REQUIRED_KEYS` set is absent from the input array.
- `'unexpected_field'` — the input contains a key not in `REQUIRED_KEYS`.
- `'wrong_type'` — a required key's value does not match its declared expected type (`string` for six keys, `array` for `observation_payload`).
- `'empty_field'` — a required string-typed key is the empty string. Excludes `tenant_claim` (validated by `TenantClaim`) and `observation_payload` (validated by `Envelope`'s constructor).
- `'invalid_tenant_claim'` — `TenantClaim`'s constructor rejected the supplied value; raised by the factory's narrow `catch (InvalidTenantReference $e)`.
- `'invalid_produced_at'` — `\DateTimeImmutable`'s constructor rejected the supplied value; raised by the factory's narrow `catch (\Exception $e)`.

`Envelope`'s constructor, invoked at the end of the factory, raises `EnvelopeRejected` with uppercase `REASON_*` constants for post-shape semantic defects: `REASON_UNSUPPORTED_CONTRACT_VERSION`, `REASON_UNSUPPORTED_PRINCIPAL_CLASS`, `REASON_MALFORMED_ENVELOPE_ID`, `REASON_MALFORMED_SOURCE_TYPE`, `REASON_MALFORMED_PAYLOAD`. The full set of `REASON_*` constants is declared on `EnvelopeRejected`; `Envelope` uses a subset, and the factory uses the six lowercase codes above for its own pre-checks.

This is the closed contract downstream callers depend on. New reason codes — at either layer — require a Strategist-authorized contract change.

## Boundary discipline

- The factory does NOT parse, normalize, or interpret the observation payload's bytes (per `connector-agent-charter.md` §3 and `product-boundaries.md`). The payload is opaque to v1; the factory checks structural shape only, and the constructor checks that keys are non-empty strings.
- The tenant value carried by `Envelope` is a CLAIM authored by the Agent. It is re-verified at ingress by `IngressVerifier` against the enrollment binding (per `v1-foundation-scope.md` §3). `EnvelopeFactory` performs the structural CLAIM wrap via `TenantClaim`; it never asserts authority.
- `EnvelopeFactory::create` performs NO logging, NO env reads, NO normalization, NO factories beyond itself.
- Narrow catches only. The factory's two `try/catch` blocks target exactly `InvalidTenantReference` (around `new TenantClaim(...)`) and `\Exception` (around `new \DateTimeImmutable(...)`); no broader catch shape exists.

This directory must remain free of:

- Transport, serialization, or wire-format logic.
- Storage, persistence, or repository code.
- Authentication, authorization, or session logic.
- Audit, logging, metrics, or tracing.
- Cryptographic operations (signing, encryption, key handling).
- Any reference to pilot code under `src/`, `modules/`, `core/`, etc.

The companion contract the ingress consults to resolve scope is `EnrollmentBinding`, in `/v1/contract/enrollment/`.

## Manifest discipline

Every `.php` file in this directory is listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by `StructuralChecks::checkI_manifestVsDisk` on each harness run: every manifest entry MUST exist on disk, and every `.php` file on disk under `/v1/contract/Sdc/` MUST appear in the manifest. Adding a contract file (a new exception type, a new helper) requires adding its manifest path in the same change; removing one requires removing its path. Drift between the manifest and the file tree surfaces immediately at `php v1/Verify/run.php`.

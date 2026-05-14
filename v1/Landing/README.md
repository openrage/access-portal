# V1 Landing

Landing boundary. Holds the request/receipt value objects, the substrate contract for the lander, the coordinator that orchestrates landing-side verification + invocation + receipt-cross-check, and the application-layer failure shape. Adapter implementations (in-memory and persisted) live under `/v1/Adapter/Landing/`.

## Inventory

- `LandingRequest.php` — readonly request carrier. Carries `TenantScope $tenant` (from upstream `AcceptedHandoff`), authenticated principal identity, principal class (Agent literal), and the envelope. Construction fail-closes on sentinel-tenant and on principal-class violations.
- `LandedReceipt.php` — readonly receipt produced by an `EnvelopeLander`. Carries `TenantScope $tenant` (must equal the request's tenant — the coordinator cross-checks), the envelope id, and a landed-at timestamp. Construction fail-closes on malformed inputs.
- `EnvelopeLander.php` — single-method substrate contract `land(LandingRequest): LandedReceipt`. PHPDoc `@throws LandingRejected` documents the application-layer failure shape. The lander MUST persist inside `$request->tenant` and nowhere else; MUST NOT normalize, parse, or interpret the observation payload.
- `LandingCoordinator.php` — boundary verifier. Re-asserts principal class, constructs the `LandingRequest`, invokes `EnvelopeLander::land`, verifies the receipt's tenant equals the request's tenant, and emits exactly one `BoundaryAuditRecord` per call. The catch is **narrow to `LandingRejected`**; substrate exceptions (`StorageFailed`, `\RuntimeException`, etc.) propagate untouched without an audit record by design.
- `LandingRejected.php` — fail-closed rejection shape; `final class LandingRejected extends \RuntimeException`. Reason-code constants include `empty_field`, `principal_class_not_agent`, `tenant_is_sentinel`, `malformed_landed_receipt`; the coordinator also emits literal codes such as `principal_class_mismatch_at_landing`, `no_tenant_context_at_landing`, and `receipt_tenant_mismatch` (the constructor accepts any non-empty reason-code string).

## Type discipline

Holds `LandingRequest::tenant` (`TenantScope`) and `LandedReceipt::tenant` (`TenantScope`). The coordinator cross-checks `$receipt->tenant->equals($request->tenant)` via the `TenantScope::equals(TenantScope)` form (Step 32), guarding against a lander implementation that quietly resolves into a different scope. The receipt's tenant is the only tenant ever surfaced through the landing boundary; the request's tenant is the authoritative input.

## Charter contracts

**Payload opacity** (proved by `LA-P3` in the harness): the lander stores and reconstructs the observation payload byte-for-byte; no parsing, no normalization, no transformation, no identity reasoning, no hashing. Substrate failures propagate as `StorageFailed` (the coordinator's narrow `LandingRejected` catch does NOT match — the exception escapes without an audit record, by design). Application-layer failures propagate as `LandingRejected` and ARE audited at the binding's `TenantScope` before re-throwing. The audit writer is contractually fail-closed; the coordinator does NOT catch a write failure — an audit failure is a boundary failure and MUST propagate.

## Behavioral coverage

`L`-series (LandingCoordinator verifier happy and rejection paths — eight cases). `LE`-series (Step 85 substrate-failure edges: `StorageFailed` escape with no landing audit, `LandingRejected` audit-then-rethrow with a three-record shape, unexpected-`\RuntimeException` escape). `LR` (LandingRequest construction). `LD` (LandedReceipt construction). Adapter-level coverage at `/v1/Adapter/Landing/`: `AL` (InMemoryEnvelopeLander), `LAP` (PersistedEnvelopeLander byte-equal JSON round-trip), `AL-INT` (lander-through-pipeline integration). See `/v1/Verify/BehavioralChecks.php`.

## Manifest discipline

Every .php file in this directory is listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by `StructuralChecks::checkI_manifestVsDisk`. Adding a boundary-source file requires adding its path to the manifest; removing one requires removing the path. Drift in either direction surfaces immediately as a Check I failure.

# V1 Handoff

Internal-handoff boundary between Ingress and Landing. Holds the parcel/carrier value objects, the integrity binder/verifier contracts, the producer that binds outgoing parcels, and the receiver that re-verifies on inbound. Adapter implementations (HMAC binder/verifier, in-memory key holder) live under `/v1/Adapter/Handoff/`.

## Inventory

- `HandoffParcel.php` — readonly outbound parcel. Carries `TenantScope $tenant` (the binding's server-asserted scope from upstream `VerifiedIngress`), authenticated principal identity, principal class (Agent literal), the envelope, and an opaque integrity-binding string. Constructor fail-closes on sentinel tenant, empty/trimmed-mismatch fields, and non-Agent principal class.
- `AcceptedHandoff.php` — readonly inbound carrier produced by `HandoffReceiver` after re-verification. Carries `TenantScope $tenant` (re-resolved at receipt, never inherited), authenticated principal identity, and the envelope.
- `HandoffProducer.php` — produces a `HandoffParcel` from a `VerifiedIngress` by invoking the injected `HandoffIntegrityBinder` over the (tenant, principal, envelope-id) tuple.
- `HandoffReceiver.php` — re-verifies the parcel: integrity binding via `HandoffIntegrityVerifier` (step 0), enrollment binding re-resolved against current SaaS-held records (step 1), principal class (step 2), tenant equality (step 3). Emits exactly one `BoundaryAuditRecord` per call.
- `HandoffIntegrityBinder.php` — single-method interface; binds the (tenant, principal, envelope-id) tuple to an opaque string.
- `HandoffIntegrityVerifier.php` — single-method interface; re-asserts the binding void-or-throws (booleans forbidden by contract).
- `HandoffRejected.php` — fail-closed rejection shape; `final class HandoffRejected extends \RuntimeException`. Reason codes include `tenant_is_sentinel`, `empty_field`, `principal_class_not_agent`, `enrollment_not_found_on_receipt`, `principal_class_mismatch_on_receipt`, `tenant_binding_mismatch_on_receipt`; the receiver's step 0 also throws the literal `'integrity_binding_invalid'` (the constructor accepts any non-empty reason-code string).

## Type discipline

Holds `HandoffParcel::tenant` (`TenantScope`) and `AcceptedHandoff::tenant` (`TenantScope`). The parcel's tenant is a CLAIM at the receiver — server-asserted upstream but re-resolved against current records at receipt, never inherited (per `auth-mechanisms.md` §3.3). The integrity binder/verifier pair signs and verifies parcels per-tenant key per Step 37's HMAC-SHA-256 contract; cross-tenant key material is unreachable by construction in the matched key holder.

## Charter contracts

Integrity binding signs the (tenant, principal, envelope-id) tuple per-tenant; receiver verifies BEFORE emitting acceptance audit. Tampered parcels and mismatched/missing keys fail closed via `HandoffRejected('integrity_binding_invalid')`. The receiver's step 0 catches `\Throwable` from the verifier (narrow to that single call) and emits audit at the parcel's CARRIED tenant — not the binding's, because enrollment has not been re-resolved at that point; subsequent steps emit at the binding's tenant once resolved. The envelope's `observation_payload` is NEVER incorporated into the integrity binding — the binding is over identity and scope, not over content (per Step 37 contract).

## Behavioral coverage

`H`-series (HandoffReceiver verifier happy path + step-by-step rejection paths — five cases). `HI`-series (HI1 key mismatch via distinct holders, HI2 missing key, HI3 tampered parcel via constructor-injection of a mismatched signature — Steps 83 / 87). `HP` (HandoffParcel construction). `AH1` (AcceptedHandoff construction). Adapter-level coverage at `/v1/Adapter/Handoff/`: `AHK`, `AHB`, `AHV`, `AHINT` (Hmac key holder, binder, verifier, integration). See `/v1/Verify/BehavioralChecks.php`.

## Manifest discipline

Every .php file in this directory is listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by `StructuralChecks::checkI_manifestVsDisk`. Adding a boundary-source file requires adding its path to the manifest; removing one requires removing the path. Drift in either direction surfaces immediately as a Check I failure.

# V1 Ingress

Server-asserted tenant binding boundary. Consumes Agent-authored envelopes, re-verifies the tenant claim against the enrollment binding, and produces a `VerifiedIngress` carrying a `TenantScope`. Emits exactly one tenant-local `BoundaryAuditRecord` per call — at the binding's scope on resolved paths, at the no-tenant-context sentinel on pre-resolution rejections.

## Inventory

- `IngressVerifier.php` — the boundary verifier. Resolves an authenticated Agent identity to a `TenantScope` via `EnrollmentBindingStore::resolveForAgent`, re-checks principal class, and matches the envelope's `TenantClaim` against the binding's `TenantScope`. Emits audit before throwing or returning.
- `IngressRejected.php` — fail-closed rejection shape; `final class IngressRejected extends \RuntimeException`. Closed reason-code constants: `'unauthenticated_agent'`, `'enrollment_not_found'`, `'principal_class_mismatch'`, `'tenant_binding_mismatch'`, `'malformed_verified_ingress'`.
- `VerifiedIngress.php` — readonly carrier value object produced by the accepted path. Carries `TenantScope $tenant` (the binding's scope, never the envelope's claim), the authenticated Agent identity, and the envelope.

## Type discipline

Consumes `Envelope::tenantClaim` (`TenantClaim`). Produces `VerifiedIngress::tenant` (`TenantScope`). The verifier is the SOLE point at which an Agent-authored CLAIM becomes a server-asserted SCOPE — per Step 27's contract — by consulting the enrollment binding via `EnrollmentBindingStore::resolveForAgent`. The cross-type comparison at verifier step 4 routes through `->value` on both sides; `TenantClaim` and `TenantScope` remain deliberately incomparable through their public surfaces.

## Charter contracts

Server-asserted tenant binding: claim → scope ONLY via the enrollment binding. Fail-closed on `unauthenticated_agent`, `enrollment_not_found`, `principal_class_mismatch`, and `tenant_binding_mismatch`. Emits tenant-local audit at the binding's `TenantScope` for every outcome where the binding has been resolved; pre-resolution paths (unauthenticated agent, enrollment-not-found) audit at the `NO_TENANT_CONTEXT` sentinel slot per Step 33's discriminated audit-record design. The audit writer is contractually fail-closed; the verifier does NOT catch a write failure — an audit failure is a boundary failure and MUST propagate.

## Behavioral coverage

`I`-series (Step 5/27 happy path, principal-class mismatch, tenant-binding-mismatch — six cases). `IE`-series (Step 83 enrollment-not-found edge: sentinel-slot audit + `IngressRejected('enrollment_not_found')`). `VI` (`VerifiedIngress` carrier construction). See `/v1/Verify/BehavioralChecks.php`.

## Manifest discipline

Every .php file in this directory is listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by `StructuralChecks::checkI_manifestVsDisk`. Adding a boundary-source file requires adding its path to the manifest; removing one requires removing the path. Drift in either direction surfaces immediately as a Check I failure.

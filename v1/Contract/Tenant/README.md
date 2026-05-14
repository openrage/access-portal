# v1 Tenant-Reference Contracts

This directory codifies v1's two-class tenant-reference type discipline. Two value objects represent two structurally distinct kinds of tenant identifier — a **claim** authored by an Agent and a **scope** asserted by the SaaS — plus one shared construction-failure shape.

## Inventory

- `TenantClaim.php` — readonly value object wrapping an Agent-authored tenant identifier as a CLAIM. Carries no authority. Used inside `Envelope::$tenantClaim` (the only tenant slot in v1 that is a claim). Validates non-empty / no-surrounding-whitespace at construction; throws `InvalidTenantReference` on defect.
- `TenantScope.php` — readonly value object representing a server-asserted tenant scope. Bears authority. Used in every authority-bearing slot in v1: `EnrollmentBinding::$tenant`, `VerifiedIngress::$tenant`, `HandoffParcel::$tenant`, `AcceptedHandoff::$tenant`, `LandingRequest::$tenant`, `LandedReceipt::$tenant`, and the discriminated tenant slot of `BoundaryAuditRecord` (typed `TenantScope|string` — the string is exclusively the `BoundaryAuditVocabulary::NO_TENANT_CONTEXT` sentinel for pre-resolution rejection paths). Same on-the-wire shape as `TenantClaim` but a different class.
- `InvalidTenantReference.php` — construction-failure shape used by both value objects. `final class InvalidTenantReference extends \RuntimeException`; one-argument `__construct(string $reasonCode)`; reason code is the only payload (passed through to the parent message). No additional methods.

## Type discipline

`TenantClaim` and `TenantScope` are **deliberately incomparable** through their public surfaces:

- Neither class declares `__toString`, `jsonSerialize`, `ArrayAccess`, `Countable`, `IteratorAggregate`, or any setter / factory that accepts the other tenant-reference type. These surfaces are forbidden because any one of them would let a `TenantClaim` (Agent-authored) be silently substituted for a `TenantScope` (server-asserted) at a downstream call site — exactly the property the type discipline exists to prevent.
- There is no cross-type `equals`. `TenantClaim::equals(TenantClaim): bool` accepts only a `TenantClaim`; `TenantScope::equals(TenantScope): bool` accepts only a `TenantScope`. The type system rejects any cross-type call.
- Same-type comparison is done via `equals(self): bool`, and only that method. There is no `isSame`, no `is`, no other named comparison.

The single permissible route to compare a `TenantClaim` against a `TenantScope` is through the `->value` accessor at the call site:

```
if ($envelope->tenantClaim->value !== $binding->tenant->value) { ... }
```

This idiom is the structural articulation of v1's ingress check: "the claim must be re-verified against the server-asserted scope — they are not the same kind of thing." The explicit `->value` bridge is visible at every call site by inspection. `IngressVerifier::verify()` step 4 is the canonical example.

NO authority flows from `TenantClaim` to v1 code paths. Authority lives in `TenantScope` only. `IngressVerifier` constructs the post-verification carrier (`VerifiedIngress`) from the binding's `TenantScope`, never from the envelope's `TenantClaim` — the structural promotion is done by consulting `EnrollmentBindingStore`, not by converting the claim.

## Boundary discipline

Both value objects are deliberately minimal. Constructively forbidden surfaces:

- No methods beyond the readonly `value` property and `equals(self): bool`.
- No coercion. No serialization. No iteration. No string-cast or array-cast operator.
- No "promote claim to scope" helper. The structural promotion is done explicitly by `IngressVerifier`, which constructs a `TenantScope` from the enrollment binding it has just consulted (never from the envelope's claim).
- No subclassing. Both value objects are `final`.

This directory must remain free of:

- Transport, serialization, or wire-format logic.
- Storage, persistence, or repository code.
- Authentication, authorization, or session logic.
- Audit, logging, metrics, or tracing.
- Cryptographic operations.
- Any reference to pilot code under `src/`, `modules/`, `core/`, etc.

## Validation surface

Both constructors validate the same way, symmetrically across the two types:

- Reject empty string — `TenantClaim` throws `InvalidTenantReference('empty_tenant_claim')`; `TenantScope` throws `InvalidTenantReference('empty_tenant_scope')`.
- Reject whitespace-padded input (`trim($value) !== $value`) — `TenantClaim` throws `InvalidTenantReference('whitespace_tenant_claim')`; `TenantScope` throws `InvalidTenantReference('whitespace_tenant_scope')`.

The single failure shape is `InvalidTenantReference`. The four lowercase reason codes above are the closed set thrown from this directory; new reason codes require a Strategist-authorized contract change. Whitespace is REJECTED, not trimmed — the original value is what the Agent authored or the SaaS resolved, and the type preserves it exactly.

## Where each value object is consumed

`TenantClaim` is consumed in exactly one v1 surface:

- `Envelope::$tenantClaim` — the SDC v1 envelope's Agent-authored tenant slot. This is the only `TenantClaim` field anywhere in v1.

`TenantScope` is consumed everywhere authority is held:

- `EnrollmentBinding::$tenant` — the SaaS-held authority on which tenant an Agent identity belongs to.
- `VerifiedIngress::$tenant` — the post-ingress carrier (the binding's scope, not the envelope's claim).
- `HandoffParcel::$tenant` and `AcceptedHandoff::$tenant` — the internal-handoff carriers (parcel produced from `VerifiedIngress`; receipt re-resolved against the binding at the receiver).
- `LandingRequest::$tenant` and `LandedReceipt::$tenant` — the landing-boundary carriers; the receipt's scope is cross-checked against the request's scope via `TenantScope::equals`.
- `BoundaryAuditRecord::$tenant` (discriminated `TenantScope|string`) — a `TenantScope` for boundaries where scope has been resolved; the `BoundaryAuditVocabulary::NO_TENANT_CONTEXT` sentinel string ONLY for the three pre-resolution rejection paths (unauthenticated, enrollment-not-found, enrollment-not-found-on-receipt).
- `TenantPartitionedStorage` contract methods (`put`, `get`, `keys`) — every substrate operation takes a `TenantScope` as its required first parameter; the substrate adapters under `/v1/Adapter/Storage/` (`InMemoryTenantPartitionedStorage`, `PostgresTenantPartitionedStorage`) realize that contract.
- Tenant-scoped readbacks on dev/test adapters: `InMemoryBoundaryAuditWriter::recordsForTenant(TenantScope)`, `PersistedBoundaryAuditWriter::recordsForTenant(TenantScope)`, `InMemoryEnvelopeLander::landingsForTenant(TenantScope)`. Each typed parameter rejects a bare string argument at the type-system level.

This map is the reviewer's structural answer to "where authority lives in v1": every authority slot is `TenantScope`-typed, and the only `TenantClaim` field is the envelope's Agent-authored slot.

## Manifest discipline

Every `.php` file in this directory is listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by `StructuralChecks::checkI_manifestVsDisk` on each harness run: every manifest entry MUST exist on disk, and every `.php` file on disk under `/v1/contract/Tenant/` MUST appear in the manifest. Adding a contract file (a new exception type, a new helper) requires adding its manifest path in the same change; removing one requires removing its path. Per-directory `README.md` files are out of scope for the manifest (Step 74). Drift between the manifest and the file tree surfaces immediately at `php v1/Verify/run.php`.

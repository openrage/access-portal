# v1 Acceptance Invariants — Enforcement Sites

This document maps every acceptance invariant from `v1-foundation-scope.md` §3 to the specific file(s) and method(s)/constructor(s) inside `/v1/` where the invariant is enforced. Order follows the charter.

Where an invariant is enforced only **structurally** (by the absence of code rather than by an active check), this is stated explicitly. Where an invariant depends on a **deferred contract** (an interface awaiting implementation), the contract is named and the deferral is flagged.

---

## 1. Fail-closed on absent tenant context

*Any v1 code path that touches tenant data is unreachable without a server-asserted tenant context, and absence causes rejection at the boundary that detected it — not a default-scoped read.*

Type-level enforcement (rejects malformed scope at construction, before any boundary check sees it):

- `/v1/contract/Tenant/TenantScope.php::__construct()` — rejects empty (`InvalidTenantReference('empty_tenant_scope')`) and whitespace-padded (`('whitespace_tenant_scope')`) values. A `TenantScope` instance cannot exist with absent or ambiguous tenant content; every production tenant slot that should be server-asserted is `TenantScope`-typed and therefore inherits this enforcement transitively.

Active enforcement sites:

- `/v1/ingress/IngressVerifier.php::verify()` step 1 (`unauthenticated_agent`) and step 2 (`enrollment_not_found`).
- `/v1/handoff/HandoffParcel.php::__construct()` — rejects `BoundaryAuditVocabulary::NO_TENANT_CONTEXT` as tenant (`REASON_TENANT_IS_SENTINEL`).
- `/v1/handoff/HandoffProducer.php::produce()` step 2 (`no_tenant_context_at_production`).
- `/v1/handoff/HandoffReceiver.php::receive()` step 1 (`enrollment_not_found_on_receipt`).
- `/v1/landing/LandingRequest.php::__construct()` — rejects the sentinel (`REASON_TENANT_IS_SENTINEL`).
- `/v1/landing/LandingCoordinator.php::coordinate()` step 1b (`no_tenant_context_at_landing`).

Adapter-level propagation (dev/test adapters preserve the same fail-closed discipline at construction):

- `/v1/Adapter/Enrollment/InMemoryEnrollmentBindingStore.php::__construct()` — rejects non-binding elements and duplicate Agent identities via `\InvalidArgumentException` before any lookup can return.
- `/v1/Adapter/Handoff/InMemoryIntegrityKeyHolder.php::__construct()` — rejects empty / whitespace-padded / sub-32-byte / malformed key material via `\InvalidArgumentException`; no Hmac binder or verifier can construct over a holder that would later fail to resolve a tenant key cleanly.

The sentinel `BoundaryAuditVocabulary::NO_TENANT_CONTEXT` exists only for audit records emitted at a boundary BEFORE any binding has been resolved (ingress unauthenticated/enrollment-not-found; handoff enrollment-not-found-on-receipt). It remains a `string` constant — deliberately, because `TenantScope`'s empty/whitespace rejection would make it impossible to represent "no server-asserted tenant" inside a `TenantScope`. It is forbidden as a real tenant by construction at every value object that carries scope (`HandoffParcel`, `LandingRequest`).

---

## 2. Fail-closed on ambiguous tenant context

*A v1 unit of work carries exactly one tenant context for its duration; multiple candidates or unresolvable contexts cause rejection rather than picking.*

Type-level enforcement (the value type itself forbids the ambiguous case):

- `/v1/contract/Tenant/TenantScope.php::__construct()` — rejects empty and whitespace-padded inputs; a `TenantScope` cannot exist with ambiguous content.

Structural single-valued tenant per unit of work — each carrier holds exactly one `TenantScope` field:

- `/v1/ingress/VerifiedIngress.php` — single `TenantScope $tenant`.
- `/v1/handoff/HandoffParcel.php`, `/v1/handoff/AcceptedHandoff.php` — single `TenantScope $tenant` each.
- `/v1/landing/LandingRequest.php`, `/v1/landing/LandedReceipt.php` — single `TenantScope $tenant` each.

Active mismatch-rejection sites:

- `/v1/ingress/IngressVerifier.php::verify()` step 4 — rejects when `$envelope->tenantClaim->value !== $binding->tenant->value` (`tenant_binding_mismatch`). The cross-type bridge via `->value` on both sides is deliberate: `TenantClaim` and `TenantScope` have no cross-type equality through their public surfaces.
- `/v1/handoff/HandoffReceiver.php::receive()` step 3 — rejects when `!$parcel->tenant->equals($binding->tenant)` (`tenant_binding_mismatch_on_receipt`). Both sides are `TenantScope`; the type-clean form is `TenantScope::equals(TenantScope): bool`.
- `/v1/landing/LandingCoordinator.php::coordinate()` step 4 — rejects when `!$receipt->tenant->equals($request->tenant)` (`receipt_tenant_mismatch`). Both sides are `TenantScope`; same `equals` form as above.

Adapter-level propagation:

- `/v1/Adapter/Enrollment/InMemoryEnrollmentBindingStore.php::__construct()` enforces one-Agent-one-tenant on the Agent side (duplicate Agent identities throw `\InvalidArgumentException('duplicate_agent_identity')` at construction); the store cannot later return ambiguous bindings.
- `/v1/Adapter/Handoff/InMemoryIntegrityKeyHolder.php::__construct()` rejects malformed entries; the holder cannot later return ambiguous key material.

---

## 3. Server-asserted tenant binding at every v1 boundary

*No v1 boundary derives tenant scope from envelope content, headers, queue payload, prior session state, or row content; scope is resolved against SaaS-held enrollment, or propagated explicitly and re-asserted at receipt.*

Type-level enforcement — server-asserted scope is carried as `TenantScope` end-to-end through the pipeline value chain:

`EnrollmentBinding::$tenant` → `VerifiedIngress::$tenant` → `HandoffParcel::$tenant` → `AcceptedHandoff::$tenant` → `LandingRequest::$tenant` → `LandedReceipt::$tenant`.

`TenantScope` and `TenantClaim` are deliberately incomparable through their public surfaces (no cross-type `equals`, no `__toString`, no `jsonSerialize`). Where the envelope's `TenantClaim` must be compared against the binding's `TenantScope` (ingress step 4), the comparison is routed through `->value` on both sides — the explicit boundary between the two tenant-reference kinds, visible at every call site by inspection.

Active enforcement sites:

- `/v1/ingress/IngressVerifier.php::verify()` step 5 — `VerifiedIngress` carries `$binding->tenant` (a `TenantScope`), not `$envelope->tenantClaim`.
- `/v1/handoff/HandoffProducer.php::produce()` step 4 — parcel tenant is sourced from `$verified->tenant` only; the producer never reads `$verified->envelope->tenantClaim`.
- `/v1/handoff/HandoffReceiver.php::receive()` step 4 — `AcceptedHandoff` carries `$binding->tenant` (re-resolved at receipt, a `TenantScope`), not the parcel's carried tenant.
- `/v1/landing/LandingCoordinator.php::coordinate()` step 2 — `LandingRequest` tenant is `$handoff->tenant` (the server-asserted `TenantScope`); step 4 cross-checks the receipt's `TenantScope` against this value via `TenantScope::equals`.

Contract-level reinforcement: `/v1/contract/sdc/Envelope.php` documents `$tenantClaim` as a *claim*, never authority, and `/v1/contract/sdc/README.md` states scope is resolved against the enrollment binding.

Composition-level reinforcement (dev/test): `/v1/Composition/DevPipelineFactory.php` is the only composition root that wires the four boundary components, and it sources server-asserted scope strictly from the `InMemoryEnrollmentBindingStore` — no adapter or wired component accepts a tenant value from outside its declared inputs.

Resolution of scope against SaaS-held records depends on **deferred** production substrate. The dev/test adapter `/v1/Adapter/Enrollment/InMemoryEnrollmentBindingStore.php` satisfies the `EnrollmentBindingStore` contract for development and CI; a persistent, SaaS-grade substrate remains deferred.

Substrate-level reinforcement (Step 41): the `TenantPartitionedStorage` contract at `/v1/contract/Storage/TenantPartitionedStorage.php` makes a `TenantScope` the REQUIRED FIRST PARAMETER on every storage operation (`put`, `get`, `keys`); no method spans more than one `TenantScope` and no method enumerates partitions. The substrate adapters — `/v1/Adapter/Storage/InMemoryTenantPartitionedStorage.php` (partition map by `TenantScope` value) and `/v1/Adapter/Storage/PostgresTenantPartitionedStorage.php` (schema-per-tenant with the `^[a-z0-9_-]{1,64}$` whitelist, `v1_t_<tenant>` schema discipline) — enforce that property at the substrate layer (per multi-tenancy-foundation §4 defense in depth).

Transport-boundary reinforcement (Steps 56 / 71): `/v1/Contract/Transport/AgentRequest.php` carries a server-authenticated Agent identity (provided by the transport layer) alongside the raw envelope payload; `/v1/EntryPoint/PipelineEntryPoint.php::accept()` forwards both directly into `V1Pipeline::process(...)` without consulting, deriving, or pre-authorizing tenant scope. The envelope's `TenantClaim` remains a CLAIM across the transport boundary; `IngressVerifier` is the only surface that resolves it to a `TenantScope` against the `EnrollmentBinding`.

Production-composition reinforcement (Step 55): `/v1/Composition/ProductionComposition.php::buildProduction(...)` is a second composition root (alongside `DevPipelineFactory`); it sources server-asserted scope exclusively from `PersistedEnrollmentBindingStore` over a caller-supplied Postgres PDO, and no wired component accepts a tenant value from outside its declared inputs.

---

## 4. Enrollment-bound, re-verified-per-envelope Agent tenant binding

*Every accepted envelope's tenant matches the enrollment-bound tenant for its authenticated Agent identity, verified at every envelope and not once at session start.*

Active enforcement sites:

- `/v1/ingress/IngressVerifier.php::verify()` step 2 (resolve binding via store) + step 4 (compare envelope claim to binding scope via `$envelope->tenantClaim->value === $binding->tenant->value` — `TenantClaim` vs. `TenantScope` is routed through `->value` because the two types are deliberately incomparable through their public surfaces).
- `/v1/handoff/HandoffReceiver.php::receive()` step 1 (re-resolve binding) + step 3 (compare parcel scope to binding scope via `$parcel->tenant->equals($binding->tenant)` — both sides are `TenantScope`, so the type-clean `TenantScope::equals` form is used).

Both call `EnrollmentBindingStore::resolveForAgent(...)` per call — there is no session cache, no memoization, no per-Agent state held inside the verifier or receiver. Depends on **deferred** production `EnrollmentBindingStore` substrate; the dev/test adapter `/v1/Adapter/Enrollment/InMemoryEnrollmentBindingStore.php` satisfies the contract for development and CI.

End-to-end observable: the behavioral case `AL-INT2` in `/v1/Verify/BehavioralChecks.php` and the CLI smoke entrypoint `/v1/Composition/smoke.php` exercise this invariant under the real adapters — one resolve at ingress, a second resolve at handoff receipt, against an `InMemoryEnrollmentBindingStore` whose state never mutates between the two.

---

## 5. No client-asserted or Agent-asserted scope honored as authority

*No v1 code path treats a tenant, organization, corporate-parent, role, or audit-metadata claim originating from the Agent or any client as authoritative without being re-stamped against SaaS-held records.*

Type-level enforcement (TenantClaim and TenantScope are deliberately incomparable as types):

- `/v1/contract/Tenant/TenantClaim.php` and `/v1/contract/Tenant/TenantScope.php` expose no cross-type `equals`, no `__toString`, no `jsonSerialize`, and no factory that accepts the other type — a reviewer can verify by inspection that a `TenantClaim` (claim-by-Agent) is never silently promoted to a `TenantScope` (server-asserted) at any call site. Downstream pipeline components consume `TenantScope` only; the only place `TenantClaim` is even read is the ingress envelope-claim-vs-binding comparison at `IngressVerifier::verify()` step 4 (and that comparison routes through `->value` on both sides).

Active enforcement sites:

- `/v1/ingress/IngressVerifier.php::verify()` step 5 — the returned `VerifiedIngress` carries the binding's `TenantScope`.
- `/v1/handoff/HandoffProducer.php::produce()` step 4 — the parcel's tenant comes from `$verified->tenant` (server-asserted `TenantScope`), not from `$verified->envelope->tenantClaim`.
- `/v1/handoff/HandoffReceiver.php::receive()` step 4 — the returned `AcceptedHandoff` carries the binding's `TenantScope` resolved at receipt, not the parcel's carried tenant.
- `/v1/landing/LandingCoordinator.php::coordinate()` — the `LandingRequest` is built from `$handoff->tenant` (`TenantScope`); the envelope's tenant claim is never read at landing.

Contract-level reinforcement: `/v1/contract/sdc/Envelope.php` PHPDoc explicitly labels `$tenantClaim` as a claim; `/v1/handoff/HandoffIntegrityBinder.php` and `HandoffIntegrityVerifier.php` PHPDoc forbid incorporating envelope payload content; `/v1/audit/BoundaryAuditRecord.php` PHPDoc forbids client/Agent re-stamping of audit content.

Transport-boundary reinforcement (Steps 56 / 71): `/v1/EntryPoint/PipelineEntryPoint.php::accept()` forwards the envelope's `TenantClaim` untouched into `V1Pipeline::process(...)` — it does NOT consult the claim, derive scope from it, or pre-authorize the request against it. The claim remains a claim across the transport boundary; ingress is the only surface that re-stamps it.

---

## 6. Principal-class verifiers do not cross-accept

*The v1 Agent-ingress verifier rejects anything that is not an Agent envelope; class confusion is malformed.*

Active enforcement sites:

- `/v1/contract/sdc/Envelope.php::__construct()` — rejects any `$principalClass` other than `PRINCIPAL_CLASS_AGENT` (`REASON_UNSUPPORTED_PRINCIPAL_CLASS`).
- `/v1/contract/enrollment/EnrollmentBinding.php::__construct()` — rejects non-Agent principal class (`REASON_PRINCIPAL_CLASS_MISMATCH`).
- `/v1/ingress/IngressVerifier.php::verify()` step 3 — both sides must be `Envelope::PRINCIPAL_CLASS_AGENT` AND identical.
- `/v1/handoff/HandoffParcel.php::__construct()` — rejects non-Agent (`REASON_PRINCIPAL_CLASS_NOT_AGENT`).
- `/v1/handoff/HandoffProducer.php::produce()` step 1 — re-asserts via `$verified->envelope->principalClass`.
- `/v1/handoff/HandoffReceiver.php::receive()` step 2 — both sides Agent literal AND identical.
- `/v1/landing/LandingRequest.php::__construct()` — rejects non-Agent (`REASON_PRINCIPAL_CLASS_NOT_AGENT`).
- `/v1/landing/LandingCoordinator.php::coordinate()` step 1 — re-asserts before building the request.

All comparisons are by constant identity against the same `Envelope::PRINCIPAL_CLASS_AGENT` literal (also exposed as `BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT` for audit-site use, defined as an alias of the envelope constant). No string parsing, no normalization, no cross-accept path.

---

## 7. Tenant-local audit at every v1 boundary, reconstructible without cross-tenant joins

*Every authentication outcome, envelope acceptance/rejection, internal-handoff acceptance/rejection, and landing acceptance/rejection lands inside exactly one tenant's audit, with enough metadata for a single-tenant reviewer to reconstruct who acted, in what class, against which binding, with what outcome.*

Active emission sites — exactly one `BoundaryAuditRecord` per call, against three boundary identifiers:

- `/v1/ingress/IngressVerifier.php::verify()` — emits at all five outcomes (unauthenticated, enrollment-not-found, principal-class-mismatch, tenant-binding-mismatch, accepted) against `BOUNDARY_INGRESS_ENVELOPE`.
- `/v1/handoff/HandoffReceiver.php::receive()` — emits at all five outcomes (integrity-binding-invalid, enrollment-not-found-on-receipt, principal-class-mismatch-on-receipt, tenant-binding-mismatch-on-receipt, accepted) against `BOUNDARY_INTERNAL_HANDOFF`.
- `/v1/landing/LandingCoordinator.php::coordinate()` — emits at every outcome (any `LandingRejected` caught and audited before re-throw; accepted audited before return) against `BOUNDARY_LANDING`.

Tenant-local-by-construction guarantees:

- `/v1/audit/BoundaryAuditRecord.php::__construct()` — the `$tenant` slot is a **discriminated** `TenantScope | string` union: a `TenantScope` instance for paths where server-asserted scope has been resolved, OR EXACTLY the `BoundaryAuditVocabulary::NO_TENANT_CONTEXT` sentinel string for the three pre-resolution rejection paths (unauthenticated, enrollment-not-found, enrollment-not-found-on-receipt). Any other string value, any other type, is rejected at construction (`malformed_audit_record`). Out-of-set boundary, outcome, principal-class, and accepted↔clean-acceptance coherence violations are likewise rejected.
- Consumers MUST type-switch over the slot; there is no implicit conversion. The behavioral harness's audit-tenant assertions encapsulate the type-switch in a single helper so production code never reads through it.
- `/v1/audit/BoundaryAuditWriter.php` PHPDoc — implementations MUST persist inside `$record->tenant` and only that tenant, MUST be reconstructible from inside that tenant alone, MUST fail-closed on storage failure.

Tenant-local persistence depends on **deferred** production `BoundaryAuditWriter` substrate. The active enforcement above guarantees the records are well-formed and tenant-scoped before they reach the writer; the writer's PHPDoc fixes the persistence contract.

Adapter-level observable (dev/test): `/v1/Adapter/Audit/InMemoryBoundaryAuditWriter.php` implements `write(BoundaryAuditRecord): void` append-only and exposes a single tenant-scoped readback `recordsForTenant(TenantScope): array` — typed by `TenantScope` (so the no-tenant sentinel cannot be supplied as an argument) and constructed to skip records whose discriminated tenant slot is the sentinel string. The composition smoke (`/v1/Composition/smoke.php`) observes exactly three records per happy-path run, in pipeline order: ingress-acceptance, internal-handoff-acceptance, landing-acceptance.

Layered persistence (dev/test, Steps 43–44): `/v1/Adapter/Audit/PersistedBoundaryAuditWriter.php` implements `BoundaryAuditWriter::write` by delegating to a `TenantPartitionedStorage` instance, preserving the discriminated tenant slot — it FAILS CLOSED on no-tenant-sentinel records (`'persisted_writer_rejects_sentinel'`) by design, because `TenantPartitionedStorage` has no partition for "no tenant" and persisting sentinel records would require a synthetic partition or a cross-tenant ledger (both forbidden). `/v1/Adapter/Audit/SplitBoundaryAuditWriter.php` fans tenant-scoped records to the persisted writer and sentinel-tagged records to the in-memory writer; routing is by record SHAPE (the discriminated tenant slot), one delegate per record, failures propagate untouched. The Step 50 `PG12` and Step 52 `smoke_postgres.php` cases exercise the persisted writer end-to-end on a real persistent substrate.

Production-composition reinforcement (Steps 55 / 99): `/v1/Composition/ProductionComposition.php::build(...)` wires `SplitBoundaryAuditWriter` to fan tenant-scoped audit records to `PersistedBoundaryAuditWriter` (over the audit Postgres PDO) and sentinel-tagged records to `PersistedSentinelBoundaryAuditWriter` (over `PostgresSentinelAuditStorage` against a fourth caller-supplied PDO; Step 99 graduated the sentinel substrate from deferred to production-shipped). The production composition cannot accidentally route sentinel audit through the persisted-tenant-scoped writer or vice versa because the split-by-shape contract is the construction shape, not a runtime branch — AND each layered writer rejects the wrong slot at its own boundary (the tenant-scoped writer throws on sentinel records via `'persisted_writer_rejects_sentinel'`; the sentinel writer throws on tenant-scoped records via `StorageFailed('cross_tenant_attempt')`). The symmetric-routing rule is pinned by `SA4` in the harness (Step 98).

---

## 8. No cross-tenant query path exists in v1

*No v1 read or write reaches rows belonging to more than one tenant in a single resolution.*

Structural enforcement (verifiable by absence):

- Every value object that carries scope (`VerifiedIngress`, `HandoffParcel`, `AcceptedHandoff`, `LandingRequest`, `LandedReceipt`, `BoundaryAuditRecord`) has exactly one `$tenant` field.
- `/v1/contract/enrollment/EnrollmentBindingStore.php` exposes exactly one method (`resolveForAgent`) returning exactly one binding — no `list`, no `search`, no `enumerate`.
- `/v1/audit/BoundaryAuditWriter.php` exposes exactly one method (`write`) — no `read`, no `query`, no `list`, no `search`, no `export`, no batch.
- `/v1/landing/EnvelopeLander.php` exposes exactly one method (`land`) returning a single `LandedReceipt` for a single `LandingRequest` — no `read`, no `query`, no `list`, no `search`, no batch.

Active enforcement at receipts:

- `/v1/landing/LandingCoordinator.php::coordinate()` step 4 — rejects if the receipt's tenant differs from the request's tenant, guarding against an implementation that quietly resolves into a different scope.

Contract-level reinforcement: `EnvelopeLander` PHPDoc forbids cross-tenant resolution and forbids the receipt describing any other tenant; `HandoffIntegrityBinder` and `HandoffIntegrityVerifier` PHPDoc forbid cross-tenant material.

Adapter-level reinforcement (dev/test): the two harness/CI readbacks introduced by the in-memory adapters — `/v1/Adapter/Audit/InMemoryBoundaryAuditWriter.php::recordsForTenant(TenantScope)` and `/v1/Adapter/Landing/InMemoryEnvelopeLander.php::landingsForTenant(TenantScope)` — both reject a bare `string` tenant argument at the type-system level (parameter type `TenantScope`), filter by exact `TenantScope::equals` on the per-record/per-landing slot, and never iterate across other tenants' records or entries. There is no cross-tenant readback method on any adapter under `/v1/Adapter/`.

Storage-contract reinforcement (Step 41): `/v1/contract/Storage/TenantPartitionedStorage.php` has NO method that takes more than one `TenantScope` and NO method that enumerates partitions; no substrate adapter under `/v1/Adapter/Storage/` exposes a list-all-tenants surface. The layered adapters' tenant-scoped readbacks (`recordsForTenant(TenantScope)`, `landingsForTenant(TenantScope)`) preserve the same type-system-level guard against bare-string tenant arguments. The cumulative pattern across the storage stack is "operations are scoped to exactly one tenant by the type system; cross-tenant calls are unrepresentable" — not "operations are filtered to one tenant after a broader scan."

Production-composition reinforcement (Step 55): `/v1/Composition/ProductionComposition.php::buildProduction(...)` wires each layered adapter (audit, enrollment, lander) to its own `PostgresTenantPartitionedStorage` instance over its own caller-supplied PDO; no PDO is shared across two adapter purposes, and the `TenantPartitionedStorage` contract guarantees no method takes more than one `TenantScope` at any substrate-adapter call site. The production composition therefore cannot construct a cross-tenant query path by accident or by configuration.

---

## 9. Confidentiality, integrity, and authenticity as boundary properties (not transport)

*The SaaS ↔ Agent boundary's cryptographic posture is established by the boundary itself, such that a reviewer can describe what it rejects, why, and where the rejection is recorded without reference to the network.*

Boundary-as-the-unit:

- `/v1/contract/sdc/Envelope.php` is the only thing that crosses; integrity binding is on the parcel that carries it across the internal boundary (`/v1/handoff/HandoffParcel.php::$integrityBinding`), not on the transport.
- `/v1/handoff/HandoffIntegrityBinder.php` and `/v1/handoff/HandoffIntegrityVerifier.php` are boundary-level contracts — the producer binds at production, the receiver verifies at receipt, neither references transport.
- `/v1/handoff/HandoffReceiver.php::receive()` step 0 — verifies the binding BEFORE any other check, so authenticity of the parcel's contents is established at the boundary.

Authenticity at every boundary:

- Principal-class identity comparison at `IngressVerifier` step 3, `HandoffReceiver` step 2, `HandoffProducer` step 1, `LandingCoordinator` step 1 (see Invariant 6).
- Enrollment-binding re-resolution at `IngressVerifier` step 2 and `HandoffReceiver` step 1 (see Invariant 4).

Confidentiality and integrity at-rest, and the cryptographic substrate of the boundary, depend on **deferred** production `HandoffIntegrityBinder`, `HandoffIntegrityVerifier`, `EnvelopeLander`, and `BoundaryAuditWriter` implementations. The active code above guarantees the boundary surface; the contracts fix the property requirements; the implementations realize them.

Adapter-level reinforcement (dev/test): the matched pair `/v1/Adapter/Handoff/HmacHandoffIntegrityBinder.php` and `/v1/Adapter/Handoff/HmacHandoffIntegrityVerifier.php` share one `/v1/Adapter/Handoff/InMemoryIntegrityKeyHolder.php` instance at construction; the holder enforces per-tenant key custody at construction; the binder is deterministic HMAC-SHA-256 over the `(tenant, principal, envelopeId)` tuple with a Unit-Separator delimiter; the verifier is void-or-throws with constant-time comparison via `hash_equals(...)`. The behavioral case `AH-V5` proves cross-tenant key isolation observationally — a binding produced under one tenant's key does NOT verify against another tenant's key under the same holder.

Type-discipline carve-out: `HandoffIntegrityBinder::bind(...)` and `HandoffIntegrityVerifier::verify(...)` still take `string $tenant` arguments — the type-discipline migration that produced `TenantScope` throughout the rest of v1 deliberately did not change those signatures, because their implementations are deferred and may need to operate on the underlying string form for cryptographic-material derivation. Call sites in `/v1/handoff/HandoffProducer.php` and `/v1/handoff/HandoffReceiver.php` hold a `TenantScope` and bridge via `->value` into the deferred-contract call. This is the only place in v1 where a tenant identifier crosses a contract boundary as a bare `string`.

Substrate confidentiality carve-out (deferred): the substrate adapters under `/v1/Adapter/Storage/` (in-memory and Postgres) are plain implementations without encryption at rest, KMS-backed key custody, or row-level-security policies. Substrate-level confidentiality is NOT a v1 foundation property; it is **deferred**. Any persistent substrate adapter that adds encryption at rest, RLS, or other confidentiality controls must do so in a future Strategist-authorized step.

---

## 10. Per-tenant cryptographic scope with no cross-tenant key

*No single cryptographic artifact in v1 grants confidentiality, integrity, or authenticity authority over more than one tenant's content.*

Contract-level enforcement:

- `/v1/handoff/HandoffIntegrityBinder.php` PHPDoc — implementations MUST NOT incorporate cross-tenant material.
- `/v1/handoff/HandoffIntegrityVerifier.php` PHPDoc — same constraint at receipt.
- `/v1/landing/EnvelopeLander.php` PHPDoc — landing into a scope other than `$request->tenant` is forbidden, and the receipt MUST describe only that tenant.
- `/v1/audit/BoundaryAuditWriter.php` PHPDoc — implementations MUST persist inside the record's tenant and only that tenant.

This invariant is **structural at the contract level** in v1. Cryptographic realization is deferred to the four interfaces named above.

Adapter-level reinforcement (dev/test): `/v1/Adapter/Handoff/InMemoryIntegrityKeyHolder.php` realizes per-tenant key custody for the Hmac pair; the holder's map is keyed by tenant value, and no cross-tenant key path exists by construction (the only lookup, `keyFor(string $tenant)`, fail-closes on absence). KMS-backed and persistent key-custody adapters remain deferred.

---

## 11. No writeback path is reachable in v1

*No v1 component — Agent, ingress, internal handoff, or landing — exposes a path by which a write, mutation, or remediation could reach any source system, regardless of how authenticated the request is.*

Structurally enforced by **absence**:

- `/v1/contract/`, `/v1/ingress/`, `/v1/handoff/`, `/v1/landing/`, `/v1/audit/`, `/v1/pipeline/` — none of these directories contain any class or interface exposing a write toward a source system, AD, HRIS, REST endpoint, file system, or database of record. A reviewer can verify this by inspection of every public method in every file.
- `/v1/landing/EnvelopeLander.php` PHPDoc explicitly forbids writeback by any path the landing surface might reach.
- `/v1/contract/enrollment/EnrollmentBindingStore.php`, `/v1/audit/BoundaryAuditWriter.php`, `/v1/handoff/HandoffIntegrityBinder.php`, `/v1/handoff/HandoffIntegrityVerifier.php` expose no mutation surfaces against source systems.

Adapter-level reinforcement (dev/test): the lander adapter `/v1/Adapter/Landing/InMemoryEnvelopeLander.php` PHPDoc explicitly forbids normalization, parsing, transformation, reconciliation, deduplication, identity resolution, and payload interpretation; the landed content is the envelope as received. The same prohibition is restated in `/v1/Adapter/Landing/README.md`. No adapter under `/v1/Adapter/` exposes a writeback path toward any source system, AD, HRIS, REST endpoint, file system, or database of record.

Structural-check narrowing (Step 51): Check G in `/v1/Verify/StructuralChecks.php` distinguishes PHP-method-call writeback shapes (`->save(`, `->persist(`) — forbidden everywhere under `/v1/` — from SQL-statement substrings (`INSERT INTO`, `UPDATE `, `DELETE FROM`), which are exempted ONLY inside `/v1/Adapter/Storage/`. SQL inside substrate adapters is the wire format for v1-internal writes to tenant-scoped substrates; it is NOT writeback toward a source system. The exemption is path-based and auditable: a reviewer asks "where does SQL live in v1?" and the answer is "only in `/v1/Adapter/Storage/`."

Transport-example reinforcement (Step 91): `/v1/TransportExamples/HttpEntryPointExample.php` performs no v1-side writes, holds no state beyond its readonly `AgentEntryPoint` dependency, and translates v1 exceptions to HTTP status codes via five narrow catches (one per v1 exception type — `InvalidTransportInput`, `EnvelopeRejected`, `IngressRejected`, `HandoffRejected`, `LandingRejected`). Reviewer-facing reference code by design; production transports live OUTSIDE `/v1/`.

Transport-example reinforcement (Step 94): `/v1/TransportExamples/CliEntryPointExample.php` similarly performs no v1-side writes, holds no state beyond its readonly `AgentEntryPoint` dependency, and uses the same five narrow catches to map v1 exceptions to BSD-sysexits exit codes (64 / 64 / 65 / 64 / 65 / 77 / 65 / 65) and reason codes on stderr.

Transport-example reinforcement (Step 96): `/v1/TransportExamples/QueueConsumerExample.php` similarly performs no v1-side writes, holds no state beyond its readonly `AgentEntryPoint` dependency, and uses narrow catches (one per v1 exception type) to map exceptions to a typed `QueueVerdict` — `LandingRejected` to `'retry'` (substrate-side failure may succeed on a later attempt), every other v1 exception to `'discard'` (permanent), and `LandedReceipt` to `'ack'`. All three examples confirm the no-writeback structural property at the transport-example layer.

---

## 12. The Agent holds no v1 surface beyond observation handoff

*The v1 Agent exposes no read API, no debugging console, no governance surface, no identity surface, and no cross-tenant awareness, and accepts policy from the SaaS without negotiating it.*

Structurally enforced by **absence**:

- `/v1/` is entirely the SaaS-side surface. There is no Agent-side code in this directory. The Agent skeleton itself (named in `v1-foundation-scope.md` §1) is not built here.
- The only Agent-facing contract in `/v1/` is `/v1/contract/sdc/` (the envelope shape that may cross). It defines what crosses, not a read or debug surface; there is no read, query, list, export, or introspection method on any contract in `/v1/`.

A reviewer verifies this invariant by confirming that no public method in `/v1/` returns tenant content to an Agent-side caller. The pipeline (`/v1/pipeline/V1Pipeline.php`) returns a `LandedReceipt` to its own caller; the receipt carries only `(tenant, envelopeId, landedAt)` and no source-system content.

---

## 13. Insertion-order discipline under interleaved producers

*Multiple layered-adapter instances sharing a single substrate preserve the exact interleaved order of appends in their readbacks. This holds for tenant-scoped audit (`PersistedBoundaryAuditWriter`), sentinel-tagged audit (`PersistedSentinelBoundaryAuditWriter`), and envelope landing (`PersistedEnvelopeLander`), on both in-memory and Postgres substrates.*

This property is the precondition for safe concurrent-producer access at the layered-adapter boundary: the writers hold no per-instance state that could reorder records across instances, so two adapter instances over one substrate observe one consistent insertion-ordered view through the substrate's own keys ordering.

Layered-adapter enforcement sites (no per-instance buffering; all state lives in the underlying substrate):

- `/v1/Adapter/Audit/PersistedBoundaryAuditWriter.php` — tenant-scoped audit writer over a `TenantPartitionedStorage`; each `write(...)` resolves its insertion key from `count($storage->keys($tenant)) + 1`, so two writer instances over the same substrate see one shared ordinal stream.
- `/v1/Adapter/Audit/PersistedSentinelBoundaryAuditWriter.php` — sentinel-tagged audit writer over a `SentinelAuditStorage`; every `write(...)` forwards directly to `$storage->append(...)`, holding no state of its own.
- `/v1/Adapter/Landing/PersistedEnvelopeLander.php` — envelope landing adapter over a `TenantPartitionedStorage`; same `count(keys)+1` strategy as the tenant-scoped audit writer.

Substrate enforcement sites (insertion order preserved at the substrate layer):

- `/v1/Adapter/Storage/InMemoryTenantPartitionedStorage.php` — partition map preserves insertion order by append-only put semantics.
- `/v1/Adapter/Storage/PostgresTenantPartitionedStorage.php` — `keys(...)` returns `ORDER BY ord ASC` over a per-row insertion ordinal under MVCC consistency.
- `/v1/Adapter/Storage/PostgresSentinelAuditStorage.php` — sentinel flat table ordered by the Postgres `SERIAL` id assigned at append.

Harness enforcement:

- `/v1/Verify/BehavioralChecks.php` — CO-series: `CO1`–`CO4` unconditional (in-memory substrates across all three layered adapters plus cross-substrate isolation), `CO-PG1`–`CO-PG4` env-gated by `V1_VERIFY_PG_DSN` (live-Postgres counterparts, including shared-PDO and disjoint-substrate variants).

This invariant proves the *structural* precondition for concurrent producers via interleaved sequential calls; it does NOT claim OS-level concurrency safety against true SQL-layer interleaving across PHP processes. The layered adapters' own PHPDoc retains the dev/test-grade caveat about `count(keys)+1` key derivation under such true concurrency; addressing that caveat (substrate-provided monotonic counter, or substrate-level serialization) remains a future Strategist-authorized step.

---

## 14. Failure isolation under substrate failures

*When a substrate call fails (e.g. `StorageFailed` propagated from the underlying storage), the layered adapter that initiated the call surfaces the failure to its caller without corrupting the substrate's prior or subsequent records. Multiple layered-adapter instances sharing the substrate remain independent — a failure observed by one instance does not propagate to or alter the operations of another. This holds for tenant-scoped audit (`PersistedBoundaryAuditWriter`), sentinel-tagged audit (`PersistedSentinelBoundaryAuditWriter`), and envelope landing (`PersistedEnvelopeLander`).*

This is the complement of Invariant 13's insertion-order property: that invariant pins the happy path under interleaved producers; this one pins the failure path. Together they describe the layered-adapter boundary's behavior whether all calls succeed or one in the middle fails.

Layered-adapter enforcement sites (substrate exceptions propagate untouched; no per-instance state):

- `/v1/Adapter/Audit/PersistedBoundaryAuditWriter.php` — substrate `StorageFailed` propagates from the `$storage->put(...)` site directly to the writer's caller; no swallow, no rewrite, no partial buffering.
- `/v1/Adapter/Audit/PersistedSentinelBoundaryAuditWriter.php` — substrate `StorageFailed` from `$storage->append(...)` propagates to the writer's caller; the writer holds no state of its own beyond the symmetric tenant-scoped-record rejection guard.
- `/v1/Adapter/Landing/PersistedEnvelopeLander.php` — substrate `StorageFailed` propagates from the `$storage->put(...)` site to the lander's caller; substrate-layer failures keep their substrate-layer exception type, distinct from application-layer `LandingRejected`.

Harness enforcement:

- `/v1/Verify/BehavioralChecks.php` — FR-series: `FR1` (tenant-scoped audit, failure on the 3rd write), `FR2` (sentinel audit, failure on the 2nd write), `FR3` (envelope landing, failure on the 3rd land), `FR4` (interleaved producers across two adapter instances sharing a failing substrate). All unconditional; deterministic failure injection on the in-memory substrate.

Live-Postgres failure injection (broken connections, revoked permissions, dropped tables mid-run) uses mechanically different injection paths and remains a future Strategist-authorized step. The current FR-series pins the layered-adapter boundary's invariant; the deferred work would prove the same property holds end-to-end at the substrate-implementation layer for live Postgres.

---

## 15. Four-PDO failure-domain isolation

*The production composition partitions substrate access across four distinct Postgres PDOs (audit, enrollment, landing, sentinel). Failure observed through one PDO surfaces as `StorageFailed` (or the boundary-layer rejection type appropriate to the affected boundary) without contaminating operations conducted through the other three PDOs. This invariant is the production-composition-level counterpart to the layered-adapter-level failure-isolation invariant (§14): layered adapters isolate failures across instances sharing a substrate; the four-PDO partition isolates failures across substrates within one composition.*

Production-composition enforcement sites (each PDO is wired into exactly one substrate; no PDO is shared across substrate types):

- `/v1/Composition/ProductionPipelineConfig.php` — holds four `readonly PDO` fields (`$auditPdo`, `$enrollmentPdo`, `$landingPdo`, `$sentinelPdo`), each validated independently at construction via `ATTR_DRIVER_NAME === 'pgsql'`; any one mismatch throws `\InvalidArgumentException('invalid_pdo_driver')` (the validator iterates all four — PC8 pins the sentinel slot's reachability).
- `/v1/Composition/ProductionComposition.php` — `build(ProductionPipelineConfig)` wires `$auditPdo` → `PostgresTenantPartitionedStorage` → `PersistedBoundaryAuditWriter`; `$enrollmentPdo` → `PostgresTenantPartitionedStorage` → `PersistedEnrollmentBindingStore`; `$landingPdo` → `PostgresTenantPartitionedStorage` → `PersistedEnvelopeLander`; `$sentinelPdo` → `PostgresSentinelAuditStorage` → `PersistedSentinelBoundaryAuditWriter`. No PDO appears in two of these slots; each substrate's I/O is confined to its own PDO.

Substrate-localization enforcement sites (each substrate's `\PDOException` catch collapses failures to its own `StorageFailed`; failures cannot leak across substrate types):

- `/v1/Adapter/Storage/PostgresTenantPartitionedStorage.php` — `put`/`get`/`keys` each wrap their PDO calls in a narrow `catch (PDOException) { throw new StorageFailed('storage_substrate_failure'); }`. A `PDOException` raised through one PDO stays inside that adapter instance and is reported via the substrate's exception vocabulary; no other substrate's PDO is consulted.
- `/v1/Adapter/Storage/PostgresSentinelAuditStorage.php` — same localization shape for the sentinel substrate's `append`/`readAll`.

Harness enforcement:

- `/v1/Verify/BehavioralChecks.php` — PD-series: `PD1` (audit PDO failing), `PD2` (enrollment PDO failing), `PD3` (landing PDO failing), `PD4` (sentinel PDO failing — composition succeeds, and driving a rejection envelope surfaces `StorageFailed('storage_substrate_failure')` from the sentinel substrate), `PD5` (multi-PDO failure: audit + enrollment). All unconditional, via an in-file PDO double. PD1–PD3 and PD5 assert construction-time failure-domain isolation only; PD4 additionally exercises the one runtime path observable through PDO doubles, where the sentinel substrate's narrow `catch (PDOException)` converts the injected failure cleanly to `StorageFailed`.

Live-Postgres failure-injection (broken sockets, revoked permissions, dropped tables / schemas mid-run) and full runtime PD coverage against working substrates remain a future Strategist-authorized step; end-to-end runtime exercise of the four-PDO production composition against real Postgres lives in `SA-PG6` (Step 101) and `EP7` (Step 82), gated by `V1_VERIFY_PG_DSN`.

---

## Type-discipline summary

The post-migration shape of tenant-bearing surfaces, for quick reviewer reference:

- **`TenantClaim` fields (claim-by-Agent, never authority):** `Envelope::$tenantClaim`.
- **`TenantScope` fields (server-asserted, the authority shape downstream):** `EnrollmentBinding::$tenant`, `VerifiedIngress::$tenant`, `HandoffParcel::$tenant`, `AcceptedHandoff::$tenant`, `LandingRequest::$tenant`, `LandedReceipt::$tenant`.
- **Discriminated tenant slot (`TenantScope | string`):** `BoundaryAuditRecord::$tenant` — a `TenantScope` for boundaries where scope is resolved, OR exactly `BoundaryAuditVocabulary::NO_TENANT_CONTEXT` (a `string` constant) for the three pre-resolution rejection paths.
- **Remaining `string` tenant arguments:** the `HandoffIntegrityBinder::bind(string $tenant, ...)` and `HandoffIntegrityVerifier::verify(string $tenant, ...)` signatures, deliberately preserved while those interfaces remain deferred. Producer/Receiver call sites hold a `TenantScope` and bridge via `->value` at the deferred-contract boundary.
- **No implicit conversion or cross-type equality:** neither `TenantClaim` nor `TenantScope` defines `__toString`, `jsonSerialize`, a public static factory, or any method whose parameter type is the other tenant-reference type. The two types are incomparable through their public surfaces by design — verifiable by inspection (the `TX1`/`TX2`/`TX3` behavioral cases pin this).

---

## Adapter coverage

Each deferred contract in v1 now has at least one **dev/test** adapter satisfying it. These adapters are NOT production-grade; persistent, KMS-backed, and database-backed substrates for each contract remain deferred until a Strategist step explicitly authorizes one.

Direct adapters (in-memory, dev/test):

- `EnrollmentBindingStore` — `/v1/Adapter/Enrollment/InMemoryEnrollmentBindingStore.php`
- `BoundaryAuditWriter` — `/v1/Adapter/Audit/InMemoryBoundaryAuditWriter.php`
- `HandoffIntegrityBinder` — `/v1/Adapter/Handoff/HmacHandoffIntegrityBinder.php` (paired with the verifier below, sharing `/v1/Adapter/Handoff/InMemoryIntegrityKeyHolder.php`)
- `HandoffIntegrityVerifier` — `/v1/Adapter/Handoff/HmacHandoffIntegrityVerifier.php`
- `EnvelopeLander` — `/v1/Adapter/Landing/InMemoryEnvelopeLander.php`

Layered adapters (Steps 43–47, on `TenantPartitionedStorage`):

- `BoundaryAuditWriter` — `/v1/Adapter/Audit/PersistedBoundaryAuditWriter.php` (rejects no-tenant-sentinel records by design).
- `BoundaryAuditWriter` fan-out — `/v1/Adapter/Audit/SplitBoundaryAuditWriter.php` (routes tenant-scoped → persisted sink, sentinel-tagged → in-memory sink, by discriminated tenant slot).
- `EnrollmentBindingStore` — `/v1/Adapter/Enrollment/PersistedEnrollmentBindingStore.php` (frozen authorized-tenant list at construction; per-tenant point lookups in declared order; first-hit-wins under the asymmetric "one Agent, one tenant" rule).
- `EnvelopeLander` — `/v1/Adapter/Landing/PersistedEnvelopeLander.php` (envelope round-trips byte-equal; no normalization).

Storage substrate (Step 41 contract + Steps 42, 50 adapters):

- `TenantPartitionedStorage` contract — `/v1/contract/Storage/TenantPartitionedStorage.php` — three-method surface (`put`, `get`, `keys`); every operation takes a `TenantScope` as first parameter; no method spans more than one tenant; reserved `StorageFailed` reason-code vocabulary (`storage_substrate_failure`, `missing_key`, `cross_tenant_attempt`, `empty_key`, `empty_value`).
- `/v1/Adapter/Storage/InMemoryTenantPartitionedStorage.php` — dev/test reference; partition map keyed by `TenantScope::$value`; cross-tenant reads/writes structurally impossible because no method accepts more than one `TenantScope`.
- `/v1/Adapter/Storage/PostgresTenantPartitionedStorage.php` — production-track; schema-per-tenant (`v1_t_<tenant>` with a `kv` table per schema); tenant-value whitelist `^[a-z0-9_-]{1,64}$` enforced as substrate-layer defense-in-depth; failures collapse to `StorageFailed` (`PDOException` never escapes).

A SQLite-backed substrate was named in earlier step plans but never landed; if and when a dev-environment-persistent substrate is wanted it joins this list under a future Strategist-authorized step.

The substrate adapters are mutually drop-in compatible from the layered adapters' perspective: none of `PersistedBoundaryAuditWriter`, `PersistedEnrollmentBindingStore`, or `PersistedEnvelopeLander` needs modification to switch substrates.

Transport contract and entry point (Steps 56 / 71):

- `Throughline\V1\Contract\Transport\AgentRequest` — `/v1/Contract/Transport/AgentRequest.php` — value object: raw envelope payload (`array`) plus server-authenticated Agent identity (`string`).
- `Throughline\V1\Contract\Transport\AgentEntryPoint` — `/v1/Contract/Transport/AgentEntryPoint.php` — single-method contract `accept(AgentRequest): LandedReceipt`.
- `Throughline\V1\Contract\Transport\InvalidTransportInput` — `/v1/Contract/Transport/InvalidTransportInput.php` — transport-side rejection vocabulary.
- `Throughline\V1\EntryPoint\PipelineEntryPoint` — `/v1/EntryPoint/PipelineEntryPoint.php` — first `AgentEntryPoint` implementation; constructs the SDC envelope via `EnvelopeFactory::create(...)` and hands the authenticated Agent identity + envelope to `V1Pipeline::process(...)`. Transport-side wire-format parsing and authentication live OUTSIDE `/v1/`.

---

## Transport examples

`/v1/TransportExamples/` holds reviewer-facing reference adapters that demonstrate the composition idiom for transport implementations. Examples are explicitly NOT production transports; they are inspection-grade reference code. Three examples currently ship — one HTTP shape, one CLI shape, one async queue shape — proving the composition idiom is genuinely transport-agnostic across both synchronous (request/response) and asynchronous (message/verdict) wire models.

- `Throughline\V1\TransportExamples\HttpEntryPointExample` — `/v1/TransportExamples/HttpEntryPointExample.php` (Step 91). Demonstrates header-based agent authentication (`HTTP_X_AGENT_IDENTITY`), JSON wire parsing (`json_decode`), `AgentEntryPoint` invocation, exception-to-status mapping (one HTTP status per v1 exception type, all narrow catches), and the `LandedReceipt` success-body shape (`{tenant, envelope_id, landed_at}` with the timestamp formatted via `\DateTimeInterface::ATOM`). Inventory and behavior are documented at `/v1/TransportExamples/README.md`; the exception-to-status mapping and the happy-path body shape are pinned by `HE1`–`HE9` + `HE-INT` in `/v1/Verify/BehavioralChecks.php` (Step 92).
- `Throughline\V1\TransportExamples\CliEntryPointExample` — `/v1/TransportExamples/CliEntryPointExample.php` (Step 94). Demonstrates argv-based agent authentication (`$argv[1]`), stdin-based wire parsing (`json_decode`), `AgentEntryPoint` invocation, exception-to-exit-code mapping (BSD sysexits — 64 / 64 / 65 / 64 / 65 / 77 / 65 / 65; all narrow catches), and a single-line success stdout (`landed: <tenant>/<envelope_id> @ <iso-timestamp>` formatted via `\DateTimeInterface::ATOM`). Inventory and behavior are documented at `/v1/TransportExamples/README.md`; the exception-to-exit-code mapping and the happy-path stdout shape are pinned by `CL1`–`CL10` + `CL-INT` in `/v1/Verify/BehavioralChecks.php` (Step 94).
- `Throughline\V1\TransportExamples\QueueConsumerExample` — `/v1/TransportExamples/QueueConsumerExample.php` (Step 96), with paired reference fixtures `QueueMessage` (inbound) and `QueueVerdict` (outbound) in the same file. Demonstrates queue-driven agent authentication (the transport above the example has already authenticated the message's producer into `QueueMessage::$authenticatedAgentIdentity`), pre-parsed payload acceptance (no wire decoding inside the example), `AgentEntryPoint` invocation, and exception-to-verdict mapping with the unique retry-vs-discard split (all narrow catches). Inventory and behavior are documented at `/v1/TransportExamples/README.md`; the exception-to-verdict mapping and the `'ack'` receipt-snapshot shape are pinned by `QU1`–`QU6` + `QU-INT` in `/v1/Verify/BehavioralChecks.php` (Step 96).

The three examples' behavioral contracts are pinned by the HE-series, CL-series, and QU-series in `/v1/Verify/BehavioralChecks.php`; the directory's `.php` files are listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by `StructuralChecks::checkI_manifestVsDisk`; adding an example file requires registering its path. Production transports (HTTP frameworks, queue consumers, gRPC services) live OUTSIDE `/v1/` and consume the entry point that examples illustrate.

The QU-series additionally pins the retry-vs-discard distinction: `LandingRejected` (substrate-side failure) maps to `'retry'`; every other v1 exception (`InvalidTransportInput`, `EnvelopeRejected`, `IngressRejected`, `HandoffRejected`) maps to `'discard'`.

---

## End-to-end demonstrability

v1 is now exercisable end-to-end through `V1Pipeline` against the five real dev/test adapters, with no in-file harness double in the critical path:

- **In-suite proof** — the behavioral case `AL-INT2` in `/v1/Verify/BehavioralChecks.php` composes all five adapters via the harness's `buildPipeline(...)` and observes the expected three-record audit sequence plus the single landing entry; cross-tenant readbacks are asserted empty.
- **Out-of-suite proof** — the CLI entrypoint `/v1/Composition/smoke.php` does the same outside the harness, wired by `/v1/Composition/DevPipelineFactory.php` (the only composition root in v1) and exposing observable state through `/v1/Composition/DevPipelineHandles.php`'s two tenant-scoped readbacks. Exit 0 = `v1 smoke: OK`; exit 1 = invariant miss; exit 2 = environmental failure.
- **Split-audit composition** — `/v1/Composition/smoke_split.php` (Step 45) drives `buildWithSplitAudit`, routing tenant-scoped audit to `PersistedBoundaryAuditWriter` and sentinel audit to `InMemoryBoundaryAuditWriter`.
- **Fully-persisted composition** — `/v1/Composition/smoke_full.php` (Step 48) drives `buildFullyPersisted`, composing all three layered adapters on three independent in-memory `TenantPartitionedStorage` instances.
- **Postgres composition** — `/v1/Composition/smoke_postgres.php` (Step 52) drives `buildOnPostgres` with three caller-supplied PDOs; gated by the `V1_VERIFY_PG_DSN` env var (matching the Step 50 PG-block discipline); on the env-skip path it prints `pg_skipped: <reason>` and exits 0; on a real run it prints `v1 smoke (postgres): OK` and the schema name it created so the operator can clean up.
- **Transport-entry composition** — `/v1/EntryPoint/PipelineEntryPoint.php` (Step 71) is the first `AgentEntryPoint` implementation; it builds an `Envelope` from `AgentRequest::$rawEnvelopePayload` via `EnvelopeFactory::create(...)` and invokes `V1Pipeline::process(...)`. The class is composable from any transport (HTTP, queue, gRPC, CLI ingest); no transport-specific code lives inside `/v1/`.
- **Transport-example composition (HTTP shape)** — `/v1/TransportExamples/HttpEntryPointExample.php` (Step 91) demonstrates how an HTTP transport would compose `PipelineEntryPoint` over a network boundary (header-based auth, JSON wire parsing, exception-to-status mapping, JSON success-body shape). `HE-INT` in the harness (Step 92) proves the example composes cleanly against a real `DevPipelineFactory::buildWithRecorders` build, observing the same three-record audit shape and one-landing-entry invariants that `EP2` / `CT1` pin at the pipeline level.
- **Transport-example composition (CLI shape)** — `/v1/TransportExamples/CliEntryPointExample.php` (Step 94) similarly demonstrates the CLI shape (argv/stdin/stdout/stderr with BSD-sysexits-style exit codes), with `CL-INT` proving end-to-end composition against the same `DevPipelineFactory::buildWithRecorders` build.
- **Transport-example composition (async queue shape)** — `/v1/TransportExamples/QueueConsumerExample.php` (Step 96) demonstrates the async queue-consumer shape (one message per invocation, returning an ack/retry/discard verdict), with `QU-INT` proving end-to-end composition against `DevPipelineFactory::buildWithRecorders`. The HTTP, CLI, and queue examples together confirm the entry-point contract is genuinely transport-agnostic across both synchronous request/response and asynchronous message/verdict wire models; the same `PipelineEntryPoint` instance can be composed against any of the three shapes unchanged.

Neither path touches the pilot. The in-memory paths persist no state; the Postgres path creates one schema per run and leaves it for the caller to drop (in-script DDL would trip Check G's narrowing, which exempts `/v1/Adapter/Storage/` only). Insertion-order discipline under interleaved-producer access is proven by the CO-series (CO1–CO4 unconditional, CO-PG1–CO-PG4 env-gated by `V1_VERIFY_PG_DSN`). Failure isolation under substrate failures is proven by the FR-series (FR1–FR4 unconditional, in-memory substrate). Four-PDO failure-domain isolation is proven by the PD-series (PD1–PD5 unconditional, via in-file PDO double); live-Postgres counterparts via real connection-failure mechanisms remain deferred.

---

## Substrate coverage

Two `TenantPartitionedStorage` adapters exist in v1 today:

- **`InMemoryTenantPartitionedStorage`** — dev/test reference; non-persistent.
- **`PostgresTenantPartitionedStorage`** — production-track; schema-per-tenant; persistent.

A SQLite-backed substrate is named in earlier step plans (as a dev-environment persistent option) but is **not yet implemented**; it remains deferred until a Strategist step explicitly authorizes one.

Substrate-level encryption at rest, row-level security policies, KMS-backed key custody for the substrate, and connection-pool management are all **deferred** and are NOT v1 foundation properties. Any future substrate adapter that adds them must do so in a future Strategist-authorized step.

The `TenantPartitionedStorage` contract reserves a fixed `StorageFailed` reason-code vocabulary (`storage_substrate_failure`, `missing_key`, `cross_tenant_attempt`, `empty_key`, `empty_value`); substrate adapters MUST reuse it and SHOULD NOT introduce new failure modes unless a new mode is structurally distinct.

---

## Production composition surface

A second composition root exists alongside `DevPipelineFactory` for runnable production wiring (Step 55):

- `/v1/Composition/ProductionPipelineConfig.php` — immutable, typed configuration: four caller-supplied PDO handles (audit, enrollment, landing, sentinel — Step 99 added the sentinel PDO), the HMAC integrity-key map, and the bytewise-deterministic JSON encoder/decoder pair. The constructor validates every PDO has driver `'pgsql'` (`'invalid_pdo_driver'`), every binding is an `EnrollmentBinding` instance (`'invalid_enrollment_bindings'`), and every integrity-keys entry is a non-empty-string key with ≥ 32-byte string value (`'invalid_integrity_keys'`). `PC1`–`PC8` in the harness pin the four-PDO validation contract; PC8 specifically proves the sentinel PDO is reachable by the validator's foreach iteration.
- `/v1/Composition/ProductionComposition.php::build(ProductionPipelineConfig)` — returns a `V1Pipeline` wired against `PersistedBoundaryAuditWriter` (via `SplitBoundaryAuditWriter`, sentinel sink routed to `PersistedSentinelBoundaryAuditWriter` over `PostgresSentinelAuditStorage`), `PersistedEnrollmentBindingStore`, the matched HMAC integrity binder/verifier pair over `InMemoryIntegrityKeyHolder`, and `PersistedEnvelopeLander`. The three tenant-scoped substrates each sit on their own caller-supplied `PostgresTenantPartitionedStorage` instance; the sentinel substrate is `PostgresSentinelAuditStorage` (flat-table, no schema-per-tenant — sentinel records carry no tenant by construction).

The production composition has no global state, no static singletons, and no environment reads inside `/v1/`; the caller owns PDO construction and integrity-key custody. The dev/test composition root (`DevPipelineFactory`) remains canonical for in-suite proofs and CLI smokes. Both composition roots share the same v1 invariant surface — server-asserted scope from the enrollment binding, discriminated audit slot, fail-closed at every boundary — because they wire the same boundary components. The Step 99 sentinel-substrate productionization is the only material difference between the two composition roots' audit handling: dev/test continues to use `InMemoryBoundaryAuditWriter` for sentinel (correct for non-durable test contexts), production uses the durable Postgres-backed sentinel writer.

---

## Structural file-set guard

`/v1/Verify/PRODUCTION_MANIFEST.php` (Step 74) is the canonical list of v1 production files that MUST be present on disk; `StructuralChecks::checkI_manifestVsDisk` (executed by `php v1/Verify/run.php`) asserts the manifest and the on-disk file tree under `/v1/` agree in both directions:

- Every manifest entry MUST exist on disk; a missing file fails with the exact manifest path.
- Every production `.php` file under `/v1/` MUST appear in the manifest, excluding `/v1/Verify/` harness files and per-directory `README.md`; an unlisted file fails with the file's path.

Adding or removing a v1 production file requires updating the manifest in the same change. Check I closes the silently-green-despite-missing-files failure mode by making the file set itself a structural invariant; the manifest is the structural truth, and any disagreement with the file tree is surfaced on the next harness run.

# V1 Audit

Tenant-local boundary audit contracts. Holds the audit-record value object with its discriminated tenant slot, the closed vocabulary of boundary identifiers, and the writer contract every boundary verifier emits through. Adapter implementations of the writer live under `/v1/Adapter/Audit/`.

## Inventory

- `BoundaryAuditRecord.php` — readonly audit-record value object. Holds a **discriminated** tenant slot typed `TenantScope | string` — a `TenantScope` for boundaries where scope has been resolved, the `BoundaryAuditVocabulary::NO_TENANT_CONTEXT` sentinel string for the three pre-resolution rejection paths. Construction fail-closes on any other string value, any other type, or out-of-set boundary / outcome / principal-class / accept-vs-clean-acceptance coherence violations.
- `BoundaryAuditVocabulary.php` — closed vocabulary of boundary identifiers (`BOUNDARY_INGRESS_ENVELOPE`, `BOUNDARY_INTERNAL_HANDOFF`, `BOUNDARY_LANDING`, plus `BOUNDARY_AGENT_AUTHENTICATION` as a placeholder for a future Agent-authentication boundary), outcomes (`OUTCOME_ACCEPTED`, `OUTCOME_REJECTED`), the clean-acceptance reason constant, the Agent principal-class constant, and the `NO_TENANT_CONTEXT` sentinel string.
- `BoundaryAuditWriter.php` — single-method interface `write(BoundaryAuditRecord): void`. No read, no query, no enumerate, no batch — per `v1-foundation-scope.md` §3 "no cross-tenant query path." Adapter readbacks (where they exist) are harness/CI conveniences, typed by `TenantScope` so the no-tenant sentinel cannot be supplied as a readback argument.

## Type discipline

`BoundaryAuditRecord` carries the discriminated `TenantScope | string` tenant slot (Step 33). Tenant-scoped records land under a `TenantScope`; cross-cutting / not-yet-attributable records use the no-tenant sentinel string. Consumers MUST type-switch over the slot; no implicit conversion is permitted. The two carrier types are deliberately incomparable through their public surfaces — the only route to compare the sentinel string against a `TenantScope` is to access `->value` on the scope explicitly.

## Charter contracts

Discriminated tenant slot per Step 33; closed vocabulary of boundary identifiers per Step 11 (writers MUST NOT introduce new identifiers; Check D in `/v1/Verify/StructuralChecks.php` enforces vocabulary closure on every harness run). `PersistedBoundaryAuditWriter` REJECTS sentinel records by design (`'persisted_writer_rejects_sentinel'`) because `TenantPartitionedStorage` has no partition for "no tenant" and persisting a sentinel record would require either a synthetic partition or a cross-tenant ledger — both forbidden. The writer is contractually fail-closed; an audit failure is a boundary failure and MUST propagate untouched through the verifier and the pipeline.

## Behavioral coverage

`BAR`-series (BoundaryAuditRecord construction and shape — three cases). `AS`-series (audit-slot discriminated-union discipline — six cases). Adapter-level coverage at `/v1/Adapter/Audit/`: `AW` (InMemoryBoundaryAuditWriter), `AWP` (PersistedBoundaryAuditWriter — rejects sentinel by design), `SP` (SplitBoundaryAuditWriter — routes by discriminated tenant slot). See `/v1/Verify/BehavioralChecks.php`.

## Manifest discipline

Every .php file in this directory is listed in `/v1/Verify/PRODUCTION_MANIFEST.php` and verified by `StructuralChecks::checkI_manifestVsDisk`. Adding a boundary-source file requires adding its path to the manifest; removing one requires removing the path. Drift in either direction surfaces immediately as a Check I failure.

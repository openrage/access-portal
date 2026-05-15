# Step 115 — Storage README PostgresSentinelAuditStorage entry expansion

**Date:** 2026-05-14
**Directive source:** ai-workflow/engineer/outbox/step-115-storage-readme-expand.md

## What Changed
- v1/Adapter/Storage/README.md: expanded the existing thin one-liner `PostgresSentinelAuditStorage` inventory entry (line 11) in place. Replaced with a multi-line dense entry matching the voice and structure of the two sibling `TenantPartitionedStorage` entries (`InMemoryTenantPartitionedStorage`, `PostgresTenantPartitionedStorage`). The expanded entry: names the implemented contract `SentinelAuditStorage` (defined in `/v1/Contract/Audit/`); names the flat `v1_sentinel_audit` table and states the deliberate distinction from schema-per-tenant (no-tenant-sentinel slot of `BoundaryAuditRecord`, anchored at v1-foundation-scope.md §3); cites `multi-tenancy-foundation.md §4` defense-in-depth grounding for why no tenant-value whitelist is needed (the only string reaching the tenant slot is `BoundaryAuditVocabulary::NO_TENANT_CONTEXT`, a compile-time constant); names the `cross_tenant_attempt` rejection guard for tenant-scoped records; names the `storage_substrate_failure` failure collapse covering PDO, JSON, and driver-mismatch paths and that `PDOException` never escapes; references insertion-order preservation via Postgres `SERIAL` id (INVARIANTS.md §13); references production-composition wiring via `PersistedSentinelBoundaryAuditWriter` under `SplitBoundaryAuditWriter` in `ProductionComposition::build` (INVARIANTS.md §7; Step 99 graduation). Entry position unchanged — still the last entry in the inventory list. No other section, file, or vocabulary touched.

## Verification
- `php v1/Verify/all.php`: exit 0, ends with `v1 verify: ALL OK`.
- `php v1/Composition/smoke.php`: exit 0.
- `php v1/Composition/smoke_split.php`: exit 0.
- `php v1/Composition/smoke_full.php`: exit 0.
- `php v1/Composition/smoke_postgres.php`: exit 0 (env-skipped: `V1_VERIFY_PG_DSN not set`).
- `php v1/Composition/smoke_sentinel.php`: exit 0 (env-skipped: `V1_SENTINEL_SMOKE_DSN not set`).
- File integrity: UTF-8, no trailing whitespace runs, five `##` sections preserved (Inventory, Adapter charter, Layering, Production-track substrate, Manifest discipline).

## Notes for Verifier
- The expanded `PostgresSentinelAuditStorage` entry is the last entry in the Inventory list and matches the position the directive specified (line 11 pre-edit; lines re-flow as one long Markdown line per the sibling pattern).
- The "Adapter charter" section was NOT modified — it remains TPS-only by directive design (`put`, `get`, `keys` runtime surface; tenant-value whitelist, structurally-incapable-of-cross-tenant-reads language). This asymmetry is load-bearing and was preserved.
- The expanded entry's content stays within what the source PHPDoc on `PostgresSentinelAuditStorage.php` and INVARIANTS.md §7 / §13 / §15 already establish. No new vocabulary, no new file, no new interface, no new exception, no new value object.
- The entry does NOT mention encryption at rest, KMS key custody, or row-level security — these are explicitly deferred per directive constraints and per INVARIANTS.md §9 substrate confidentiality carve-out.
- No deferred property was promoted to "proven." The entry describes the persistent adapter realization and its rejection/collapse discipline, matching sibling entry density.
- The PRODUCTION_MANIFEST.php Adapters: storage substrates block matched the directive's pre-flight expectation exactly: three `.php` paths, no `README.md`. Doc-only edit has no manifest implication; Check I is unaffected.
- No production source file, no harness file, no other README, no composer.json, no autoloader change. Pilot untouched.

## Next
Awaiting Verifier.

# Step 114 — Audit README PersistedSentinelBoundaryAuditWriter entry expansion

**Date:** 2026-05-14
**Directive source:** ai-workflow/engineer/outbox/step-114-audit-readme-expand.md

## What Changed
- v1/Adapter/Audit/README.md: expanded the existing thin one-liner `PersistedSentinelBoundaryAuditWriter` inventory entry (line 10) in place. Replaced with a multi-line dense entry matching the voice and structure of the three sibling entries (InMemoryBoundaryAuditWriter, PersistedBoundaryAuditWriter, SplitBoundaryAuditWriter). The expanded entry: cites `BoundaryAuditWriter::write` as the implemented interface; cites `PostgresSentinelAuditStorage` as the concrete production substrate; states the flat sentinel-tagged table vs schema-per-tenant distinction with the v1-foundation-scope.md §3 grounding; uses the bold-uppercase **REJECTS tenant-scoped records by design** callout with the `'cross_tenant_attempt'` rejection key (paralleling sibling line 8's `'persisted_writer_rejects_sentinel'` quote); cross-references SplitBoundaryAuditWriter and ProductionComposition::build for the production routing pairing (paralleling sibling line 9). Entry position unchanged — still the last entry in the inventory list. No other section, file, or vocabulary touched.

## Verification
- `php v1/Verify/all.php`: exit 0, ends with `v1 verify: ALL OK`.
- `php v1/Composition/smoke.php`: exit 0.
- `php v1/Composition/smoke_split.php`: exit 0.
- `php v1/Composition/smoke_full.php`: exit 0.
- `php v1/Composition/smoke_postgres.php`: exit 0.
- `php v1/Composition/smoke_sentinel.php`: exit 0.
- File integrity: UTF-8, no trailing whitespace runs, five `##` sections preserved (Inventory, Adapter charter, Layered persistence pattern, Cross-substrate compatibility, Manifest discipline).

## Notes for Verifier
- The directive notes the path `v1/composition/` (lowercase). On disk the directory is `v1/Composition/` (capitalized). Smokes were run from the actual on-disk path; all five exited 0.
- The expanded entry's cross-reference to `SplitBoundaryAuditWriter` and `ProductionComposition::build` mirrors the existing cross-referencing pattern: sibling line 8 already names PersistedSentinelBoundaryAuditWriter via the symmetric-rejection prose, and sibling line 9 already names PersistedSentinelBoundaryAuditWriter explicitly as the production sentinelSink. This is not a new cross-referencing pattern; it completes the existing one.
- The expanded entry does not promote any deferred property to "proven"; it describes the layered adapter realization and its symmetric guard, matching sibling-entry density.
- PostgresSentinelAuditStorage is referenced by name and substrate-type only; the detailed description (table name, columns, failure collapsing) lives at /v1/Adapter/Storage/PostgresSentinelAuditStorage.php and is not duplicated here.
- The three sibling entries, the "Layered persistence pattern" section (lines 22-25 inclusive of the cross-reference to PersistedSentinelBoundaryAuditWriter), and all other sections are untouched.
- No production source file, no harness file, no other README, no composer.json, no autoloader change. Pilot untouched.

## Next
Awaiting Verifier.

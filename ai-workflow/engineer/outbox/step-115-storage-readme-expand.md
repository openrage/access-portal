SESSION: Post-V1 Hygiene — Step 115 — Expand existing PostgresSentinelAuditStorage entry in /v1/Adapter/Storage/README.md

CONTEXT

- V1 foundation is closed (see docs/V1_COMPLETE.md and docs/ARCHITECTURE_CHECKPOINT.md Section 9). This is post-v1 documentation hygiene running in parallel with Step 114 (which expanded the PersistedSentinelBoundaryAuditWriter entry in /v1/Adapter/Audit/README.md and shipped cleanly at commit 242cffd).

- The actual on-disk problem: the existing `/v1/Adapter/Storage/README.md` inventory entry for `PostgresSentinelAuditStorage` (line 11) is a thin one-liner — "Postgres-backed substrate for `SentinelAuditStorage`; persists sentinel-tagged audit records to a flat table." The two sibling `TenantPartitionedStorage` entries (`InMemoryTenantPartitionedStorage`, `PostgresTenantPartitionedStorage`) run 3–5 dense Markdown lines each carrying structural details, behavioral callouts, and cross-references. The `PostgresSentinelAuditStorage` entry must be expanded in place to match that voice and density.

- The "Adapter charter" section of `/v1/Adapter/Storage/README.md` is explicitly scoped to `TenantPartitionedStorage` methods (`put`, `get`, `keys`) — it does NOT cover `SentinelAuditStorage`. This asymmetry is intentional and load-bearing per the Strategist's directive. The Executor must not edit the charter section to "complete" it.

- `PRODUCTION_MANIFEST.php` lists all three `.php` files under the Storage adapter section (`InMemoryTenantPartitionedStorage.php`, `PostgresSentinelAuditStorage.php`, `PostgresTenantPartitionedStorage.php`). It does NOT list `README.md` files. This doc-only edit has NO manifest implication; Check I will not be affected.

- Pilot is untouched. Files in /src/, /modules/, /core/, /templates/, /public/, /migrations/ (excluding /migrations/saas/), /bin/, /config/ MUST NOT be touched, imported from, or referenced.

THIS STEP: expand the existing `PostgresSentinelAuditStorage` inventory entry at `/v1/Adapter/Storage/README.md` line 11 in place. Match the voice, length, and density of the two sibling adapter entries (`InMemoryTenantPartitionedStorage`, `PostgresTenantPartitionedStorage`). Documentation only. No code, no new vocabulary, no new files. The verify suite stays green throughout.

DO EXACTLY THIS, AND STOP:

1. Pre-flight (read-only). Capture verbatim:

   a) `cat v1/Adapter/Storage/README.md` — full current contents. Confirm:
      - Two sibling `TenantPartitionedStorage` inventory entries exist (`InMemoryTenantPartitionedStorage`, `PostgresTenantPartitionedStorage`) with multi-line descriptions running roughly 3–5 lines each in dense Markdown.
      - The existing `PostgresSentinelAuditStorage` entry at approximately line 11 (the last entry in the inventory list) is a one-liner reading: "**`PostgresSentinelAuditStorage`** — Postgres-backed substrate for `SentinelAuditStorage`; persists sentinel-tagged audit records to a flat table."
      - The five sections present are: "Inventory," "Adapter charter," "Layering," "Production-track substrate," and "Manifest discipline."
      - If the `PostgresSentinelAuditStorage` entry is already multi-line (3 or more dense Markdown lines), STOP and surface — the premise of this step is contradicted.

   b) `ls v1/Adapter/Storage/` — confirm exactly three `.php` files are present: `InMemoryTenantPartitionedStorage.php`, `PostgresSentinelAuditStorage.php`, `PostgresTenantPartitionedStorage.php`, plus `README.md`. If any file is absent or an unexpected file is present, STOP and surface.

   c) Verify the "Adapters: storage substrates" block of `v1/Verify/PRODUCTION_MANIFEST.php` lists exactly:
      - `'v1/Adapter/Storage/InMemoryTenantPartitionedStorage.php'`
      - `'v1/Adapter/Storage/PostgresSentinelAuditStorage.php'`
      - `'v1/Adapter/Storage/PostgresTenantPartitionedStorage.php'`
      Confirm `README.md` is NOT listed. If the manifest diverges from these three entries, STOP and surface.

   d) `php v1/Verify/all.php` — capture exit code and full output. Baseline must be green (`v1 verify: ALL OK`). If not green, STOP and surface before making any change.

2. Modification. Edit ONLY this file: /v1/Adapter/Storage/README.md.

   Replace the existing thin `PostgresSentinelAuditStorage` inventory entry (the last entry in the inventory list, confirmed at pre-flight step 1a) with an expanded entry in the same position. The expanded entry must:

   - Stay in its current position as the last entry in the inventory. Do NOT move it adjacent to `PostgresTenantPartitionedStorage`. Do NOT delete-and-reinsert.
   - Match the voice and density of the two sibling entries — roughly 3–5 lines of dense Markdown, parallel bold-name lead and em-dash structure matching siblings.
   - Name the implemented contract: `SentinelAuditStorage` (defined in `/v1/Contract/Audit/`).
   - Name the flat table: `v1_sentinel_audit` (no schema-per-tenant). State that this is a deliberate distinction from `TenantPartitionedStorage`'s schema-per-tenant design — the sentinel surface holds records that carry no tenant by construction (the no-tenant-sentinel slot of `BoundaryAuditRecord`).
   - Cite the `multi-tenancy-foundation.md §4` defense-in-depth grounding for WHY no tenant-value whitelist is needed here: no tenant value reaches SQL — the only string in the tenant slot is `BoundaryAuditVocabulary::NO_TENANT_CONTEXT`, a compile-time constant.
   - Name the `cross_tenant_attempt` rejection guard: a tenant-scoped record offered to this substrate (i.e., `$record->tenant instanceof TenantScope`) is rejected via `StorageFailed('cross_tenant_attempt')`.
   - Name the `storage_substrate_failure` failure collapse: PDO failures, JSON serialization failures, and constructor driver mismatches all collapse to `StorageFailed('storage_substrate_failure')`; `PDOException` never escapes this adapter.
   - Reference insertion-order preservation via the Postgres `SERIAL` id (consistent with INVARIANTS.md §13, which names this substrate explicitly).
   - Reference the production-composition wiring: `PostgresSentinelAuditStorage` is wired via `PersistedSentinelBoundaryAuditWriter` under `SplitBoundaryAuditWriter` in `ProductionComposition::build` (consistent with INVARIANTS.md §7's production-composition reinforcement block, which names Step 99 as the graduation step).
   - Cite `v1-foundation-scope.md §3` as the grounding for the no-synthetic-partition, no-cross-tenant-ledger design (matching the pattern used by sibling entries and the Step 114 Audit README expansion for the same §3 anchor). Note: `v1-foundation-scope.md` is a conventional cross-reference throughout this codebase's PHPDoc and READMEs; cite it as-is in the same style.

   Do NOT:
   - Edit the existing two sibling entries.
   - Edit the "Adapter charter," "Layering," "Production-track substrate," or "Manifest discipline" sections. Only the `PostgresSentinelAuditStorage` inventory entry expands.
   - Broaden the "Adapter charter" section to cover `SentinelAuditStorage` — it is TPS-only by design.
   - Move the entry's position.
   - Add a CHANGELOG.
   - Describe `PostgresSentinelAuditStorage` beyond what its own PHPDoc and INVARIANTS.md §7, §13, §15 already establish. Do not duplicate column-level schema detail beyond what belongs in an inventory summary.
   - Introduce or imply encryption at rest, KMS key custody, or row-level security policies — these are explicitly deferred and must not be implied as present or planned in this step.
   - Introduce any new vocabulary term not already present in the file or in the source PHPDoc.

3. Hard constraints during the edit:

   - Do NOT modify any production v1 source file.
   - Do NOT modify the harness: any file under /v1/Verify/.
   - Do NOT modify any other README. Only /v1/Adapter/Storage/README.md.
   - Do NOT modify composer.json or the autoloader.
   - Do NOT touch any pilot path.
   - Do NOT modify PRODUCTION_MANIFEST.php — this doc-only edit has no manifest implication.
   - Do NOT introduce any new file, interface, value object, exception, or vocabulary term.
   - Do NOT promote any deferred property to "proven" — this step expands an inventory entry, not a property graduation.
   - Do NOT describe confidentiality, integrity controls, or encryption properties of the sentinel substrate — per INVARIANTS.md §9 substrate confidentiality carve-out, these are deferred.

4. Verify after the edit:

   - `php v1/Verify/all.php` exits 0 and ends with `v1 verify: ALL OK`.
   - `php v1/Composition/smoke.php`, `php v1/Composition/smoke_split.php`, `php v1/Composition/smoke_full.php` all exit 0. `php v1/Composition/smoke_postgres.php` and `php v1/Composition/smoke_sentinel.php` exit 0 — run or env-skip (the step-114 executor summary confirmed these are at `v1/Composition/`, capitalized, on disk).
   - Confirm the edited markdown file is valid UTF-8, has no trailing whitespace runs, and preserves all five sections (`Inventory`, `Adapter charter`, `Layering`, `Production-track substrate`, `Manifest discipline`) and all entries outside the explicitly-directed expansion.
   - Confirm the `PostgresSentinelAuditStorage` entry is still the last entry in the inventory list.
   - If `all.php` is NOT green OR any smoke regresses, the executor has touched code despite the constraints — STOP and surface immediately.

OUTPUT
- The path to the summary file at ai-workflow/executor/summaries/step-115-storage-readme-expand.md
- The verify suite result (one line)
- The path to the updated WHERE_I_AM.md
- Nothing else.

RULES
- Pilot is untouched. Changed paths at the end: exactly /v1/Adapter/Storage/README.md.
- Charter wins over convenience. The "Adapter charter" section's TPS-only scope is intentional — do not extend it. Match the voice and density of sibling entries; do not invent a new style.
- Documentation only. No code, no tests, no vocabulary.
- Entry stays in its current position. The expansion is in place, not a reposition.
- The expansion makes the entry match its siblings; it does not add content beyond what the siblings' style supports and what the source PHPDoc and INVARIANTS.md already establish.
- Stop after the verification block. Wait for the Verifier.

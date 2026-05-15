SESSION: Post-V1 Hygiene — Step 114 (Refresh /v1/adapter/Audit/README.md for sentinel substrate adapters)

CONTEXT
- V1 foundation is closed (see docs/V1_COMPLETE.md and docs/ARCHITECTURE_CHECKPOINT.md Section 9). This is post-v1 documentation hygiene flagged in the Completion Assessment.
- /v1/adapter/Audit/README.md was last refreshed at Step 81. Since then, Step 98 introduced PersistedSentinelBoundaryAuditWriter as a new audit adapter. The README predates that adapter and does not acknowledge it.
- The Audit adapter directory currently contains five adapter implementations:
  - InMemoryBoundaryAuditWriter
  - PersistedBoundaryAuditWriter
  - PersistedSentinelBoundaryAuditWriter (added Step 98 — not in README)
  - SplitBoundaryAuditWriter
  - All implement /v1/Audit/BoundaryAuditWriter.php
- The PersistedSentinelBoundaryAuditWriter writes to a flat sentinel-tagged audit table (PostgresSentinelAuditStorage), distinct from the schema-per-tenant PersistedBoundaryAuditWriter. It is used in the production composition for sentinel-class audit emission.
- Pilot is untouched. Files in /src/, /modules/, /core/, /templates/, /public/, /migrations/ (excluding /migrations/saas/), /bin/, /config/ MUST NOT be touched, imported from, or referenced.

THIS STEP: refresh /v1/adapter/Audit/README.md to acknowledge PersistedSentinelBoundaryAuditWriter alongside the existing adapters. Documentation only. No code, no new vocabulary. The verify suite stays green throughout.

DO EXACTLY THIS, AND STOP:

1. Pre-flight (read-only). Capture verbatim:

   a) `cat v1/adapter/Audit/README.md` — full current contents. Identify how the existing adapters (InMemoryBoundaryAuditWriter, PersistedBoundaryAuditWriter, SplitBoundaryAuditWriter) are described so PersistedSentinelBoundaryAuditWriter inherits the existing format.

   b) `ls v1/adapter/Audit/` — confirm the five files (InMemoryBoundaryAuditWriter.php, PersistedBoundaryAuditWriter.php, PersistedSentinelBoundaryAuditWriter.php, README.md, SplitBoundaryAuditWriter.php) are present.

   c) `php v1/Verify/all.php` — exit code + full output. Baseline must be green; if not, STOP and surface.

2. Modification. Edit ONLY this file: /v1/adapter/Audit/README.md.

   Preserve every existing section. Preserve the existing description format for the three already-documented adapters (InMemoryBoundaryAuditWriter, PersistedBoundaryAuditWriter, SplitBoundaryAuditWriter).

   Add ONE new entry for PersistedSentinelBoundaryAuditWriter in the same format and position the existing adapters use. Place it adjacent to PersistedBoundaryAuditWriter in the README — sentinel-tagged audit is the persisted counterpart for sentinel-class records, mirroring the relationship the production composition encodes.

   The entry should describe:
   - That it is the persisted writer for sentinel-class audit records
   - That it writes to a flat sentinel-tagged table via PostgresSentinelAuditStorage (NOT to schema-per-tenant storage)
   - That it implements /v1/Audit/BoundaryAuditWriter.php like the other adapters
   - Match the voice, length, and structure of the existing entries

   Do NOT:
   - Add a CHANGELOG
   - Renumber or reorder existing entries
   - Restructure the document beyond inserting the new entry
   - Describe sentinel substrate work beyond what the existing README's level of detail establishes

3. Hard constraints during the edit:

   - Do NOT modify any production v1 source file.
   - Do NOT modify the harness: any file under /v1/Verify/.
   - Do NOT modify any other README. Only /v1/adapter/Audit/README.md.
   - Do NOT modify composer.json or the autoloader.
   - Do NOT touch any pilot path.
   - Do NOT introduce any new file, interface, value object, exception, or vocabulary term.
   - Do NOT promote any deferred property to "proven" — this step documents an adapter that has been on disk since Step 98, not a property graduation.
   - Do NOT describe PostgresSentinelAuditStorage in detail; it has its own location at /v1/adapter/Storage/ (which has its own stale README, separately tracked).
   - Do NOT add cross-references to /v1/adapter/Storage/README.md unless they already exist for the other adapters in this README.

4. Verify after the edit:

   - `php v1/Verify/all.php` exits 0 and ends with `v1 verify: ALL OK`.
   - `php v1/composition/smoke.php`, `php v1/composition/smoke_split.php`, `php v1/composition/smoke_full.php` all exit 0. `php v1/composition/smoke_postgres.php` and `php v1/composition/smoke_sentinel.php` exit 0 — run or env-skip.
   - Confirm the edited markdown file is valid UTF-8, has no trailing whitespace runs, and preserves existing section order outside the explicitly-directed insertion.
   - If `all.php` is NOT green OR any smoke regresses, the executor has touched code despite the constraints — STOP and surface immediately.

OUTPUT
- The path to the summary file at ai-workflow/executor/summaries/step-114-audit-readme-refresh.md
- The verify suite result (one line)
- The path to the updated WHERE_I_AM.md
- Nothing else.

RULES
- Pilot is untouched. Changed paths at the end: exactly /v1/adapter/Audit/README.md.
- Charter wins over convenience. Document only the adapter that exists on disk; do not anticipate /v1/adapter/Storage/README.md's refresh.
- Documentation only. No code, no tests, no vocabulary.
- The new entry sits alongside the existing adapter entries in matching format.
- Stop after the verification block. Wait for the Verifier.
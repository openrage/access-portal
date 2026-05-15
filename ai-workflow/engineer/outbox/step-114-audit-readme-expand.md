SESSION: Post-V1 Hygiene — Step 114 (Re-issued) — Expand existing PersistedSentinelBoundaryAuditWriter entry in /v1/Adapter/Audit/README.md

CONTEXT

- V1 foundation is closed (see docs/V1_COMPLETE.md and docs/ARCHITECTURE_CHECKPOINT.md Section 9). This is post-v1 documentation hygiene flagged in the Completion Assessment.

- Prior Step 114 directive was halted by the Executor at pre-flight: the directive's premise ("README does not acknowledge PersistedSentinelBoundaryAuditWriter") was contradicted by on-disk state. The adapter IS acknowledged at /v1/Adapter/Audit/README.md line 10, plus two passing mentions in surrounding sections. The decision document is at ai-workflow/executor/outbox/decision-step-114-audit-readme.md.

- The actual on-disk problem is narrower than the prior directive assumed: the existing line-10 entry is a thin one-liner, while the three sibling adapter entries (InMemoryBoundaryAuditWriter, PersistedBoundaryAuditWriter, SplitBoundaryAuditWriter) run 3-6 dense Markdown lines each. The line-10 entry is also missing two specific details the other entries' style would include: the concrete substrate name (PostgresSentinelAuditStorage) and the flat-table vs schema-per-tenant distinction.

- Per the Executor's analysis (Option 2 in the decision document), the right move is to expand the line-10 entry in place, preserving its position at the end of the inventory list. Do NOT move it adjacent to PersistedBoundaryAuditWriter. Do NOT delete-and-reinsert. Position stays as line 10.

- Pilot is untouched. Files in /src/, /modules/, /core/, /templates/, /public/, /migrations/ (excluding /migrations/saas/), /bin/, /config/ MUST NOT be touched, imported from, or referenced.

THIS STEP: expand the existing PersistedSentinelBoundaryAuditWriter inventory entry at /v1/Adapter/Audit/README.md line 10 in place. Match the voice, length, and density of the sibling adapter entries (InMemoryBoundaryAuditWriter, PersistedBoundaryAuditWriter, SplitBoundaryAuditWriter). Documentation only. No code, no new vocabulary. The verify suite stays green throughout.

DO EXACTLY THIS, AND STOP:

1. Pre-flight (read-only). Capture verbatim:

   a) `cat v1/Adapter/Audit/README.md` — full current contents. Confirm:
      - Three sibling adapter inventory entries exist (InMemoryBoundaryAuditWriter, PersistedBoundaryAuditWriter, SplitBoundaryAuditWriter) with multi-line descriptions running roughly 3-6 lines each in dense Markdown.
      - The existing PersistedSentinelBoundaryAuditWriter entry at line 10 (or wherever the inventory's final entry currently sits) is a one-liner.
      - The "Layered persistence pattern" section exists and mentions PersistedSentinelBoundaryAuditWriter.

   b) `ls v1/Adapter/Audit/` — confirm the five files (InMemoryBoundaryAuditWriter.php, PersistedBoundaryAuditWriter.php, PersistedSentinelBoundaryAuditWriter.php, README.md, SplitBoundaryAuditWriter.php) are present.

   c) `php v1/Verify/all.php` — exit code + full output. Baseline must be green; if not, STOP and surface.

2. Modification. Edit ONLY this file: /v1/Adapter/Audit/README.md.

   Replace the existing thin PersistedSentinelBoundaryAuditWriter inventory entry (currently approximately line 10, the last entry in the inventory list) with an expanded entry in the same position. The expanded entry must:

   - Stay in its current position (the last entry in the inventory). Do NOT move it adjacent to PersistedBoundaryAuditWriter.
   - Match the voice and density of the three sibling entries — roughly 3-6 lines of dense Markdown, parallel sentence structure to siblings.
   - Reference PostgresSentinelAuditStorage as the concrete substrate it writes to.
   - State the distinction that PersistedSentinelBoundaryAuditWriter writes to a flat sentinel-tagged table, NOT to schema-per-tenant storage (this is the key structural difference between sentinel and tenant-scoped audit).
   - Reference /v1/Audit/BoundaryAuditWriter.php as the implemented interface (consistent with how sibling entries cite this interface).
   - Reference SplitBoundaryAuditWriter as the production-composition orchestrator that routes records to PersistedSentinelBoundaryAuditWriter vs PersistedBoundaryAuditWriter (if and only if the sibling entries make analogous cross-references; do not invent new cross-referencing patterns).

   Do NOT:
   - Edit the existing three sibling entries.
   - Edit the "Layered persistence pattern" section or any other section beyond the inventory entry.
   - Move the entry's position.
   - Add a CHANGELOG.
   - Describe PostgresSentinelAuditStorage in detail; it has its own location at /v1/Adapter/Storage/.

3. Hard constraints during the edit:

   - Do NOT modify any production v1 source file.
   - Do NOT modify the harness: any file under /v1/Verify/.
   - Do NOT modify any other README. Only /v1/Adapter/Audit/README.md.
   - Do NOT modify composer.json or the autoloader.
   - Do NOT touch any pilot path.
   - Do NOT introduce any new file, interface, value object, exception, or vocabulary term.
   - Do NOT promote any deferred property to "proven" — this step expands an inventory entry, not a property graduation.
   - Do NOT describe PostgresSentinelAuditStorage in detail; reference its existence and substrate type only.

4. Verify after the edit:

   - `php v1/Verify/all.php` exits 0 and ends with `v1 verify: ALL OK`.
   - `php v1/composition/smoke.php`, `php v1/composition/smoke_split.php`, `php v1/composition/smoke_full.php` all exit 0. `php v1/composition/smoke_postgres.php` and `php v1/composition/smoke_sentinel.php` exit 0 — run or env-skip.
   - Confirm the edited markdown file is valid UTF-8, has no trailing whitespace runs, and preserves all sections and entries outside the explicitly-directed expansion.
   - If `all.php` is NOT green OR any smoke regresses, the executor has touched code despite the constraints — STOP and surface immediately.

OUTPUT
- The path to the summary file at ai-workflow/executor/summaries/step-114-audit-readme-expand.md
- The verify suite result (one line)
- The path to the updated WHERE_I_AM.md
- Nothing else.

RULES
- Pilot is untouched. Changed paths at the end: exactly /v1/Adapter/Audit/README.md.
- Charter wins over convenience. Match the voice and density of sibling entries; do not invent a new style.
- Documentation only. No code, no tests, no vocabulary.
- Entry stays in its current position. The expand is in place, not a reposition.
- The expansion makes the entry match its siblings; it does not add content beyond what the siblings' style supports.
- Stop after the verification block. Wait for the Verifier.
# Strategist Directive — Step 115 — Storage README PostgresSentinelAuditStorage entry expansion

## Workstream
Post-v1 documentation hygiene. V1 foundation is closed; this is a doc-only refresh of the closed foundation's documentation surface, parallel to Step 114 (Audit README expansion).

## Goal
Expand the existing thin `PostgresSentinelAuditStorage` inventory entry in `/v1/Adapter/Storage/README.md` in place. The current entry (line 11) is a one-liner that names the adapter and says it "persists sentinel-tagged audit records to a flat table." The two sibling `TenantPartitionedStorage` entries (`InMemoryTenantPartitionedStorage`, `PostgresTenantPartitionedStorage`) run 3–5 dense Markdown lines each and carry structural details, behavioral callouts, and cross-references. The expanded entry must match that voice and density — naming the implemented contract (`SentinelAuditStorage`), the flat `v1_sentinel_audit` table (no schema-per-tenant), the `multi-tenancy-foundation.md §4` rationale for why no tenant-value whitelist is needed, the `cross_tenant_attempt` rejection guard on tenant-scoped records offered, the `storage_substrate_failure` collapse for PDO/JSON/driver-mismatch failures, and the production-composition wiring (via `PersistedSentinelBoundaryAuditWriter` under `SplitBoundaryAuditWriter` in `ProductionComposition::build`). The entry stays in its current position (last in the inventory list). No other section, file, or vocabulary is touched. Done when the expanded entry is indistinguishable in voice and density from its siblings and the verify suite remains green.

## Applicable Charters and Invariants
- `docs/v1-foundation-scope.md §3`: the "no synthetic system partition, no cross-tenant ledger" rule is the rationale anchor for the flat-table design — the README expansion must cite or mirror this grounding (as Step 114's Audit README expansion did for the same §3 rationale).
- `docs/multi-tenancy-foundation.md §4`: the defense-in-depth framing that justifies why no tenant-value whitelist is needed on the sentinel substrate (no tenant value reaches SQL — the only value in the tenant slot is `BoundaryAuditVocabulary::NO_TENANT_CONTEXT`, a compile-time constant). This is explicitly stated in `PostgresSentinelAuditStorage.php`'s own PHPDoc and must be reflected in the README entry's characterization of the guard's basis.
- `/v1/INVARIANTS.md §7`: the production-composition reinforcement block names `PostgresSentinelAuditStorage` as the Step 98–99 production substrate; the README entry must be consistent with this framing (Step 99 graduated sentinel substrate from deferred to production-shipped).
- `/v1/INVARIANTS.md §13`: `PostgresSentinelAuditStorage` is named as a substrate enforcement site for insertion-order discipline (sentinel flat table ordered by Postgres SERIAL id). The README entry should acknowledge ordered readback if the sibling entries' style supports it.
- `/v1/INVARIANTS.md §15`: `PostgresSentinelAuditStorage` is named as a substrate-localization enforcement site for four-PDO failure-domain isolation. Not required in the README entry itself, but constrains framing: the Storage README must not characterize failure behavior in a way inconsistent with §15.

## Out-of-Scope Charters
- `docs/security-charter.md`: encryption at rest, KMS, row-level security are all deferred and not part of this entry's scope — do not introduce or imply them.
- `docs/saas-readiness-charter.md`: SaaS readiness properties are not being claimed here; this is a doc refresh of shipped code.
- `docs/connector-agent-charter.md`: agent-side scope is not relevant to this storage substrate entry.
- `docs/governance-model.md`, `docs/product-boundaries.md`: not relevant to this doc-only storage README expansion.
- `docs/auth-charter.md`, `docs/auth-mechanisms.md`: no authentication scope in this entry.
- `docs/usage-awareness-charter.md`: no telemetry scope in this entry.

## Premises (Engineer should encode as pre-flight)
- `/v1/Adapter/Storage/README.md` exists on disk and contains three adapter inventory entries, with `PostgresSentinelAuditStorage` as the last entry — currently a one-liner at approximately line 11. Verify exact line and text before editing.
- The two sibling entries (`InMemoryTenantPartitionedStorage`, `PostgresTenantPartitionedStorage`) are multi-line and dense — confirm their current shape (roughly 3–5 lines each) so the expanded entry can match voice and density precisely.
- `/v1/Adapter/Storage/` contains exactly three `.php` files: `InMemoryTenantPartitionedStorage.php`, `PostgresTenantPartitionedStorage.php`, `PostgresSentinelAuditStorage.php`. No additions or removals.
- `PRODUCTION_MANIFEST.php` lists all three `.php` files in the Storage adapter section. It does NOT list `README.md` files (READMEs are explicitly excluded from manifest scope). Therefore this doc-only edit has NO manifest implication — Check I will not be affected. Verify the manifest's "Adapters: storage substrates" block before proceeding.
- Step 114 shipped cleanly (commit `242cffd`); verify suite was green at that baseline. Confirm `php v1/Verify/all.php` exits 0 before making any change.
- The "Adapter charter" section of `/v1/Adapter/Storage/README.md` currently addresses `TenantPartitionedStorage` methods (`put`, `get`, `keys`); it does not cover `SentinelAuditStorage`. The expansion must NOT broaden or edit the charter section — it is scoped to `TenantPartitionedStorage` adapters by design. The Executor must not be tempted to "fix" the charter section's TenantPartitionedStorage-only scope.

## Constraints
- Tier: Tier 1 — templated parallel of Step 114. Same workstream, same doc-only pattern, same voice/density standard, same verify discipline.
- Surgical scope: exactly 1 file — `/v1/Adapter/Storage/README.md`.
- Documentation-only. No code changes. No new invariants. No vocabulary introduction.
- Verify suite stays green throughout: yes. `php v1/Verify/all.php` must remain green; doc-only edits do not touch source files, but the baseline must be confirmed before and after.
- Standing constraints from CLAUDE.md apply: pilot untouched, v1 foundation closed, charter wins.
- Entry stays in its current position (last in the inventory list). Do NOT move it adjacent to `PostgresTenantPartitionedStorage`. Do NOT delete-and-reinsert.
- Do NOT edit the "Adapter charter," "Layering," "Production-track substrate," or "Manifest discipline" sections. Only the `PostgresSentinelAuditStorage` inventory entry expands.
- Do NOT introduce hardening-workstream content (encryption, RLS, KMS, connection pooling) — those are deferred and must not be implied as present.
- Do NOT describe `PostgresSentinelAuditStorage` beyond what its own PHPDoc and INVARIANTS.md already establish; do not duplicate column-level detail that belongs in the source file, not in the README.

## Risks and Tradeoffs
- **Charter-section scope trap**: the "Adapter charter" section of the Storage README is explicitly scoped to `TenantPartitionedStorage` methods (`put`, `get`, `keys`). The Executor may notice `SentinelAuditStorage` is not covered and be tempted to "complete" the charter. This is out of scope — the charter's TPS-only framing is intentional and must not be broadened in this step.
- **Hardening creep**: `PostgresSentinelAuditStorage` has explicit PHPDoc noting substrate-level confidentiality, KMS, and RLS are deferred. The README entry must not promote those deferred properties to "present" or "planned in this step." The deferred properties belong to the hardening workstream, not this hygiene step.
- **Verify suite**: doc-only edits cannot break the verify suite mechanically, but the pre-flight baseline check is load-bearing — if the suite is already non-green for unrelated reasons, the Executor must STOP and surface before editing.
- No notable charter conflicts found. The sentinel substrate's no-tenant-whitelist framing (multi-tenancy-foundation §4) and the flat-table design (v1-foundation-scope §3) are well-documented in INVARIANTS.md and the source PHPDoc; the README expansion is an acknowledgment of shipped code, not a design decision.

## Pattern References
This step matches the Step 114 "thin one-liner expanded in place to match sibling voice and density" pattern. The Engineer should read both the Step 114 executor prompt at `ai-workflow/engineer/outbox/step-114-audit-readme-expand.md` and the executor summary at `ai-workflow/executor/summaries/step-114-audit-readme-expand.md` before rendering the executor prompt for this step — they are the structural template.

Key differences from Step 114:
- Target file: `/v1/Adapter/Storage/README.md` (not Audit README).
- Target entry: `PostgresSentinelAuditStorage` (storage substrate adapter, not the audit writer adapter).
- Sibling entries are `TenantPartitionedStorage` implementations — the expanded entry is the sole `SentinelAuditStorage` implementation. Voice and density must match; framing naturally differs (no `TenantScope` scoping, flat table, no-tenant-sentinel guard rather than sentinel rejection).
- The "Adapter charter" section covers only `TenantPartitionedStorage` — this asymmetry is intentional and must not be corrected in this step.

## Open Decisions
No open decisions. Directive is complete.

The charter-section asymmetry (TPS-only charter in a directory that now also holds a `SentinelAuditStorage` adapter) is a known structural artifact, not a decision to resolve here. Resolving it would require editing the charter section, which is out of scope for a one-liner expansion step. If Bryan wants the charter section updated to cover `SentinelAuditStorage` adapters, that is a separate Strategist-authorized step.

# Strategist Directive — Step 116 — PD-PG live-Postgres failure-domain cases

## Workstream
Post-v1 hardening (first step). Deferred property promotion: closing the
live-Postgres PD coverage carve-out named in `/v1/INVARIANTS.md §15` (line 340
and line 422).

## Goal

Add four env-gated behavioral cases — `PD-PG1` through `PD-PG4` — to
`/v1/Verify/BehavioralChecks.php`, each exercising one of the four production
PDOs under a real Postgres connection-failure mechanism. Add a `PD-PG` sub-entry
to the PD-series block in `/v1/Verify/README.md`'s behavioral-series section.
Both changes ship in this step; the verify suite must remain green (env-skip is
green).

When the step is done:
- `BehavioralChecks.php` contains four new `casePDPG*()` methods registered in
  the dispatch array, each returning `[]` when `V1_VERIFY_PG_DSN` is absent.
- `/v1/Verify/README.md` carries a `PD-PG` sub-entry under the PD bullet that
  names the four cases and their failure-injection modes.
- `php v1/Verify/all.php` exits 0 without `V1_VERIFY_PG_DSN`.
- No production file outside `/v1/Verify/` is modified.
- No manifest update is required (harness files are excluded from
  `PRODUCTION_MANIFEST.php` by design; Check I does not examine them).

This closes the deferred-property carve-out. Step 113 (documentation refresh of
`/v1/INVARIANTS.md` and `/v1/Verify/README.md` deferral text) is downstream and
is NOT part of this step; it is re-issuable after this step's verify is green.

## Applicable Charters and Invariants

- `/v1/INVARIANTS.md §15`: The target deferred property. Lines 340 and 422 each
  carry the explicit deferral sentence ("Live-Postgres failure-injection … remains
  a future Strategist-authorized step"). This directive IS that authorization. The
  four-PDO partition property being proven is fully described there.
- `/v1/INVARIANTS.md §14`: The layered-adapter failure-isolation invariant that
  the PD-PG cases are the substrate-level proof of. PD-PG is to §15 what FR-PG is
  to §14.
- `/v1/Verify/README.md` (PD-series entry and environmental-gates section): The
  existing PD-series block and the env-gate description are the editorial targets
  for the README sub-entry. Match established voice.
- `docs/security-charter.md §5`: Fail-closed posture. PD-PG proves the property
  holds at real Postgres connections, not only in-file doubles.
- `docs/multi-tenancy-foundation.md §4`: Defense-in-depth for substrate failure
  isolation. PD-PG is the substrate-layer proof.
- `docs/V1_COMPLETE.md`: Closure record that names live-Postgres PD coverage as
  post-v1-hardening territory. Closing it does not reopen v1.

## Out-of-Scope Charters

- `docs/v1-foundation-scope.md`: v1 foundation scope. This work is hardening, not
  foundation work. Do not import scope from here to constrain the harness.
- `docs/governance-model.md`, `docs/connector-agent-charter.md`,
  `docs/auth-charter.md`, `docs/auth-mechanisms.md`,
  `docs/usage-awareness-charter.md`, `docs/saas-readiness-charter.md`: Not
  relevant to harness-only work.
- `docs/product-boundaries.md`: Not directly relevant; these cases are internal
  proof artifacts, not product features.

## Premises (Engineer should encode as pre-flight)

1. `grep -cE '\bcasePDPG[0-9]\b' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
   returns 0 — no PD-PG cases exist yet.
2. `grep -cE '\bPD-?PG\b' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
   returns 0 — no PD-PG references in the harness.
3. `grep -c 'casePD5' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
   returns >= 1 — the existing PD5 case is present (anchor point for dispatch
   insertion).
4. `php /var/www/access-portal-dev/v1/Verify/all.php` exits 0 before the edit
   (verify suite is green at baseline).
5. `grep -c 'PD-PG' /var/www/access-portal-dev/v1/Verify/README.md` returns 0 —
   no PD-PG sub-entry in the README yet.
6. The dispatch array in `BehavioralChecks.php` lists `'casePD5'` as the last
   PD-prefixed entry (before `'caseLE1'`) — confirm position for insertion.
7. The `frPgFreshPdo()` helper exists in `BehavioralChecks.php` (used by FR-PG
   series). PD-PG cases MUST use the same private-fresh-PDO pattern (NOT the
   shared `pgConnect()` cache), for the same reason FR-PG does (PD-PG2 kills a
   session and would damage a shared connection).

## Constraints

- Tier: Tier 2
- Surgical scope: 2 files — `/v1/Verify/BehavioralChecks.php` and
  `/v1/Verify/README.md`
- Code + doc (harness PHP + README markdown)
- Verify suite stays green throughout: yes (env-skip is green)
- Standing constraints from CLAUDE.md apply: pilot untouched, v1 production files
  untouched, no manifest update needed for harness-only changes
- No new production file introduced; no manifest change required

## Risks and Tradeoffs

- **OkayPdo / PD_FailingPdo double constraint**: The existing PD-series
  explicitly documents (lines 7713–7749) that OkayPdo throws `\Error` (not
  `\PDOException`) on prepare/exec/query, and that this prevents end-to-end
  pipeline exercise against PDO doubles. PD-PG BYPASSES this constraint entirely
  by using real Postgres connections — the cases live in the env-gated path and
  must use a fresh real PDO via `frPgFreshPdo()`. The Engineer should confirm the
  executor prompt makes this explicit so the Executor doesn't try to reuse
  OkayPdo / PD_FailingPdo in the PD-PG cases.

- **Connection-kill isolation**: PD-PG2 (the session-kill case, parallel to
  FR-PG2) deliberately damages a test PDO via `pg_terminate_backend(pg_backend_pid())`.
  Each PD-PG case MUST open its own fresh PDO via the private helper (not the
  shared pgConnect() cache). Cleanup blocks must open a SECOND fresh PDO so
  cleanup runs even when the test PDO is dead. The Engineer should specify this
  in the executor prompt explicitly.

- **Case scope for PD-PG**: Unlike FR-PG (which tests layered-adapter failure
  isolation), PD-PG tests production-composition four-PDO partition isolation at
  the substrate layer under real connections. The four cases should parallel PD1–
  PD4 in PROPERTY (each case exercises one PDO slot in isolation), but use real
  connection failure mechanisms (session kill, revoked privileges, or dropped
  table — whichever is portable across test Postgres instances) rather than
  PD_FailingPdo. PD-PG4 (sentinel PDO failure) should drive a full envelope to
  exercise the runtime path through `SplitBoundaryAuditWriter` → `PostgresSentinelAuditStorage`,
  paralleling how PD4 is the one case with observable runtime behavior. The
  Engineer should determine the precise failure-injection mechanism for each case
  (session kill is guaranteed portable; privilege revocation depends on the test
  database role; dropped table is portable and is what FR-PG1/FR-PG3 use). The
  pattern from FR-PG2 (session kill via `pg_terminate_backend`) is the safest
  portable choice for the connection-kill case.

- **No manifest change required**: Harness files (`/v1/Verify/`) are excluded
  from `PRODUCTION_MANIFEST.php` by the manifest discipline. The Executor must
  NOT touch `PRODUCTION_MANIFEST.php`. The Engineer should encode this as an
  explicit constraint.

- **Verify README catalog sub-entry**: The README addition is a sub-entry under
  the existing PD bullet in the behavioral-series section. It does NOT go in the
  environmental-gates section (env-gate prose already covers `V1_VERIFY_PG_DSN`
  generically). Match FR-PG's editorial pattern for sub-entry placement relative
  to the unconditional series entry.

## Pattern References

This step is structurally parallel to **Step 111 (FR → FR-PG promotion)**:
- FR1–FR4 (unconditional, in-memory substrate) → FR-PG1–FR-PG4 (env-gated,
  live-Postgres substrate).
- PD1–PD5 (unconditional, in-file PDO double) → PD-PG1–PD-PG4 (env-gated,
  live-Postgres substrate).

The FR-PG cases in `BehavioralChecks.php` are the implementation template:
- `frPgFreshPdo()` private helper pattern (lines 7322–7343)
- `caseFRPG1()` through `caseFRPG4()` method bodies
- Dispatch-array registration immediately after `caseFR4` (for FR-PG); PD-PG
  cases register immediately after `casePD5`

The README sub-entry for FR-PG (wherever it lives under the FR bullet) is the
editorial template for the PD-PG sub-entry.

Step 113 (documentation refresh: deferral-text removal from `/v1/INVARIANTS.md`
and `/v1/Verify/README.md`) is the downstream step; it was previously halted
(decision doc: `ai-workflow/executor/outbox/decision-step-113-pd-pg-cases-absent.md`)
and is re-issuable after this step's verify suite is green.

## Open Decisions

The precise connection-failure mechanism for each of the four PD-PG cases is left
for the Engineer to specify in the executor prompt, with the following guidance:
- Session kill via `pg_terminate_backend(pg_backend_pid())` (FR-PG2 pattern) is
  guaranteed portable across test Postgres instances and should be the default for
  the connection-kill case.
- Dropped-table via `DROP TABLE` (FR-PG1/FR-PG3 pattern) is portable and
  appropriate for the substrate-table-destruction case.
- Revoked privileges require the test database user to hold `GRANT OPTION` or
  superuser — the Engineer should choose dropped-table as the fallback if
  privilege revocation is not guaranteed portable.
- PD-PG4 (sentinel slot) MUST drive a full envelope through the production
  composition so the runtime `SplitBoundaryAuditWriter` routing to
  `PostgresSentinelAuditStorage` is exercised under the real failure path. This
  matches PD4's design (the one case with observable runtime behavior).

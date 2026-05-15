SESSION: Post-V1 Hardening — Step 116 — Live-Postgres PD-PG behavioral cases

CONTEXT

- V1 foundation is closed (docs/V1_COMPLETE.md; docs/ARCHITECTURE_CHECKPOINT.md Section 9). This is the first implementation step of the post-v1 hardening workstream. The explicit authorization for this work is in /v1/INVARIANTS.md at line 340 (§15 PD-series harness enforcement block) and line 422 (§end-to-end demonstrability block), both of which carry the deferral sentence: "Live-Postgres failure-injection…remains a future Strategist-authorized step." That deferral is hereby authorized by the Strategist directive at ai-workflow/strategist/outbox/step-116-pd-pg-cases.md.

- The structural template is the FR → FR-PG promotion from Step 111. caseFRPG1–caseFRPG4 in BehavioralChecks.php are the exact pattern: private fresh-PDO helper (`frPgFreshPdo()`), env-gate via `V1_VERIFY_PG_DSN`, try/finally cleanup, early `return []` on null PDO (silent env-skip), real failure injection (dropped tables, `pg_terminate_backend()`). The new PD-PG cases must follow this pattern exactly. The FR-PG and PD-PG cases are registered in the dispatch list inside `run()` alongside their unconditional counterparts.

- The README pattern for inline sub-series descriptions: the `CO` entry (README line 76) integrates its CO-PG env-gated sub-series inline within the same bullet. The `FR` entry (README line 77) does NOT currently have an FR-PG sub-entry — the Strategist's directive cited a "FR-PG sub-entry" as the reference, but inspection confirms it is absent. The CO inline-extension pattern is therefore the correct model for the PD-PG README sub-entry. The executor must extend the existing `PD` bullet in place to add the PD-PG sub-series description, matching the CO entry's style (naming the env-gated cases inline, referencing the env-gate and skip discipline).

- Pilot is untouched. Files in /src/, /modules/, /core/, /templates/, /public/, /migrations/ (excluding /migrations/saas/), /bin/, /config/ MUST NOT be touched, imported from, or referenced.

- Step 113 (documentation refresh of /v1/INVARIANTS.md and /v1/Verify/README.md acknowledging the PD-PG series) was halted at pre-flight because the PD-PG cases were absent. The decision document is at ai-workflow/executor/outbox/decision-step-113-pd-pg-cases-absent.md. Step 113 is downstream of this step and is NOT in scope here.

THIS STEP: add five env-gated `PD-PG`-prefixed behavioral case methods (`casePDPG1` through `casePDPG5`) to `/v1/Verify/BehavioralChecks.php` — proving four-PDO failure-domain isolation at the real-Postgres level — and register them in the `run()` dispatch list immediately after `casePD5`. Add a PD-PG sub-series description inline within the existing `PD` bullet in `/v1/Verify/README.md`, matching the CO entry's inline sub-series style. Code + doc surgical (one code file, one doc file). No production source touched. No manifest change. `php v1/Verify/all.php` must remain green both with and without `V1_VERIFY_PG_DSN` set.

DO EXACTLY THIS, AND STOP:

1. Pre-flight (read-only). Capture verbatim:

   a) `grep -cE '\bPD-?PG[0-9]\b' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Must return 0. If non-zero, PD-PG cases already exist; STOP and surface — do not overwrite existing work.

   b) `grep -n 'casePD[0-9]' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Must match exactly five entries (`casePD1`, `casePD2`, `casePD3`, `casePD4`, `casePD5`) in the dispatch list AND five corresponding method definitions. Capture the line numbers of both the dispatch list entries and the method definitions. If any is absent, STOP and surface.

   c) `grep -n 'caseFRPG[0-9]' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Must match exactly four entries in the dispatch list (`caseFRPG1`–`caseFRPG4`) and four method definitions. Capture the line numbers. The last dispatch entry (`caseFRPG4`) must immediately precede `casePD1` in the dispatch list — confirm this adjacency. If `frPgFreshPdo` is absent, STOP and surface.

   d) `grep -n 'private function frPgFreshPdo' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Must return exactly one match. Capture the line number. This is the helper the PD-PG series will parallel with its own `pdPgFreshPdo()`.

   e) `grep -n 'FR-PG' /var/www/access-portal-dev/v1/Verify/README.md`
      Expected result: zero matches. If FR-PG IS present in the README, capture its exact location and treat the CO entry (line 76) as secondary reference; the FR-PG sub-entry structure is then the primary model. If FR-PG is absent (expected), use the CO entry as the reference pattern for the PD-PG inline sub-entry, as stated in CONTEXT above.

   f) `grep -n '^- .PD.' /var/www/access-portal-dev/v1/Verify/README.md`
      Locate the existing PD bullet. Capture its full current text verbatim (it spans one line ending with "Production-composition-level counterpart to the layered-adapter-level FR-series (Step 107)."). The PD-PG description must be added inline as a continuation of this same bullet, not as a separate bullet.

   g) `grep -cE '^- .PD-PG' /var/www/access-portal-dev/v1/Verify/README.md`
      Must return 0. If non-zero, a standalone PD-PG bullet already exists; STOP and surface — determine whether it was placed correctly before proceeding.

   h) `php /var/www/access-portal-dev/v1/Verify/all.php`
      Capture exit code and last line. Must exit 0 and end with `v1 verify: ALL OK`. If not green, STOP and surface before any edit.

   i) `grep -c 'v1/Verify/' /var/www/access-portal-dev/v1/Verify/PRODUCTION_MANIFEST.php`
      Must return 0. Confirms that harness files are not enumerated in the manifest, so adding cases to BehavioralChecks.php has no manifest implication. If non-zero, STOP and surface.

2. Modification. Edit ONLY these two files: `/var/www/access-portal-dev/v1/Verify/BehavioralChecks.php` and `/var/www/access-portal-dev/v1/Verify/README.md`.

   === BehavioralChecks.php — part A: register new cases in dispatch list ===

   In the `run()` dispatch array, immediately after the line containing `'casePD5'` (identified in pre-flight 1b), insert exactly five new entries in this order:

   ```
   'casePDPG1',
   'casePDPG2',
   'casePDPG3',
   'casePDPG4',
   'casePDPG5',
   ```

   These entries must sit between `'casePD5'` and whatever follows it (pre-flight 1b confirmed what follows `casePD5` — preserve that adjacency). Do NOT reorder any existing entries.

   === BehavioralChecks.php — part B: add pdPgFreshPdo() helper ===

   Immediately after the closing brace of `casePD5()` (identified in pre-flight 1b) and before the section comment that follows it (the `// ===== Landing-edge checks` block), insert a section comment block and the new helper function. The section comment block must read:

   ```php
   // ===== Per-PDO failure-domain checks — live-Postgres (Step 116) =====
   //
   // PD-PG-series proves that the four-PDO failure-domain isolation
   // property demonstrated unconditionally by PD1–PD5 (via in-file PDO
   // doubles) holds against real Postgres connection-failure mechanisms.
   // Each case uses `pdPgFreshPdo()` — a parallel to `frPgFreshPdo()` —
   // to open a dedicated PDO that is NOT the shared `pgConnect()` cache.
   // A terminated or damaged test PDO must not pollute the shared PDO
   // used by PG, SA-PG, CO-PG, and EP7 cases.
   //
   // Gate discipline: each case calls `pdPgFreshPdo()` at entry; if it
   // returns null (env absent or system database), the case returns []
   // immediately — silent env-skip, green. The once-emitted skip line
   // from pgConnect() (printed earlier in the run) covers all env-gated
   // series; PD-PG must not emit a second skip line.
   //
   // Failure mechanisms used:
   //   - pg_terminate_backend(pg_backend_pid()): terminates the session;
   //     the substrate's narrow catch (PDOException) converts the dead-
   //     connection error to StorageFailed('storage_substrate_failure').
   //   - DROP TABLE / DROP SCHEMA: destructive mid-sequence; surfaces as
   //     StorageFailed on the next write; idempotent ensureSchema/
   //     ensureTable re-creates on the subsequent write attempt.
   //
   // Each of the four PDO slots (audit, enrollment, landing, sentinel)
   // is exercised with at least one real-connection failure mechanism.
   // PD-PG5 exercises multi-PDO failure (audit + landing slots) to
   // confirm the production composition's four-PDO partition property
   // is not sensitive to which subset of PDOs fail.
   //
   // Cleanup: every case uses try/finally; cleanup always opens a FRESH
   // PDO via pdPgFreshPdo() so cleanup runs even when the test PDO is
   // dead.
   ```

   Immediately after the section comment, add the helper function:

   ```php
   private function pdPgFreshPdo(): ?\PDO
   {
       $dsn = getenv('V1_VERIFY_PG_DSN');
       if (!is_string($dsn) || $dsn === '') {
           return null;
       }
       $forbiddenDbs = ['postgres', 'template0', 'template1'];
       if (preg_match('/dbname=([^;\s]+)/', $dsn, $m) === 1) {
           if (in_array(strtolower($m[1]), $forbiddenDbs, true)) {
               return null;
           }
       } else {
           return null;
       }
       $user = getenv('V1_VERIFY_PG_USER') ?: null;
       $pass = getenv('V1_VERIFY_PG_PASSWORD') ?: null;
       try {
           return new \PDO($dsn, $user, $pass);
       } catch (\Throwable) {
           return null;
       }
   }
   ```

   This is a PRIVATE method, identical in structure and guard logic to `frPgFreshPdo()` (identified in pre-flight 1d). It is separate by design so that FR-PG and PD-PG cases each own their own fresh-PDO surface — renaming or extracting `frPgFreshPdo()` is explicitly prohibited.

   === BehavioralChecks.php — part C: add the five case methods ===

   After `pdPgFreshPdo()`, add the five case methods in order. The methods use `ProductionComposition`, `ProductionPipelineConfig`, `PostgresTenantPartitionedStorage`, `PostgresSentinelAuditStorage`, `PersistedBoundaryAuditWriter`, `PersistedSentinelBoundaryAuditWriter`, `PersistedEnvelopeLander`, `PersistedEnrollmentBindingStore`, `V1Pipeline`, `BoundaryAuditVocabulary`, `BoundaryAuditRecord`, `TenantScope`, `TenantClaim`, `StorageFailed`, and `DateTimeImmutable` — all of which are already imported at the top of `BehavioralChecks.php`. Do NOT add any new `use` statements. Do NOT introduce any new exception class, interface, vocabulary constant, or adapter.

   **casePDPG1() — audit PDO failure via pg_terminate_backend:**
   Proves that terminating the audit-slot PDO mid-sequence surfaces `StorageFailed('storage_substrate_failure')` from the audit substrate without affecting composition or the other three PDO slots. Approach: build `ProductionComposition` with a fresh PDO as the audit PDO (and three other fresh PDOs for enrollment, landing, sentinel via separate `pdPgFreshPdo()` calls). Drive a valid envelope with one real `EnrollmentBinding` and a matching integrity key so the pipeline reaches the audit-write path on the tenant-scoped substrate. Terminate the audit PDO via `$auditPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())')`. Drive a second envelope; assert `StorageFailed('storage_substrate_failure')` is raised. The first envelope's prior audit write must be durable (verify via a fresh PDO readback). Cleanup: drop the test tenant schema in a finally block via a fresh PDO.

   The case comment must explain: "PD-PG1 — audit PDO terminated mid-sequence. Proves that the audit substrate's narrow catch (PDOException) converts the dead-connection to StorageFailed without contaminating the enrollment, landing, or sentinel substrates. Uses pdPgFreshPdo() to keep the test audit PDO separate from the shared pgConnect() cache."

   **casePDPG2() — enrollment PDO failure via pg_terminate_backend (with real bindings):**
   Proves that the enrollment PDO failing at runtime (not just at construction time) surfaces cleanly as `StorageFailed` from the enrollment substrate. Design rationale: unlike PD2 (which used empty bindings because PDO doubles cannot handle real seeding-loop I/O), PD-PG2 uses a real Postgres PDO, so the seeding loop succeeds during `build()`. The case builds the composition with one real `EnrollmentBinding` (same `EnrollmentBinding` helper used elsewhere in the file) and a matching integrity key, then terminates the enrollment-slot PDO via `$enrollmentPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())')`. Drive an envelope that is for an agent NOT in the enrollment store (so the enrollment lookup path is exercised and hits the terminated PDO during a lookup). Assert `StorageFailed('storage_substrate_failure')` from the enrollment substrate. The case comment must state: "PD-PG2 uses real bindings (unlike PD2's empty-bindings approach) because the real Postgres substrate allows seeding to succeed before failure is injected; this mode proves the enrollment PDO failure-domain isolation property at runtime, not only at construction time."

   Cleanup: drop test tenant schema in a finally block via a fresh PDO.

   **casePDPG3() — landing PDO failure via dropped schema:**
   Proves that the landing-slot PDO's substrate surfaces `StorageFailed` when the landing schema is dropped mid-sequence, without affecting audit, enrollment, or sentinel. Approach: build `ProductionComposition` with one real `EnrollmentBinding` and a matching integrity key; drive a valid envelope to landing-success; then DROP the landing tenant schema via `$landingPdo->exec('DROP SCHEMA IF EXISTS "v1_t_<tenant>" CASCADE')`; drive a second envelope; assert `StorageFailed('storage_substrate_failure')` from the landing substrate. The case comment must explain the drop mechanism: "The landing substrate's ensureSchema (CREATE SCHEMA IF NOT EXISTS) is not invoked by the lander on every write; instead the schema is created at first write. Dropping it mid-sequence causes the next INSERT to fail because the schema no longer exists. The substrate's narrow catch (PDOException) converts this to StorageFailed."

   Cleanup: DROP SCHEMA IF EXISTS for the test tenant in a finally block via a fresh PDO.

   **casePDPG4() — sentinel PDO failure via dropped table:**
   Proves that the sentinel-slot PDO's substrate surfaces `StorageFailed` when `v1_sentinel_audit` is dropped mid-sequence, matching FR-PG3's shape at the production-composition level. Approach: build `ProductionComposition` with empty bindings and empty integrity keys (so the seeding loop is a no-op and composition succeeds cleanly). Drive an empty-agent envelope (no matching binding) so the rejection path routes the audit record to the sentinel substrate. Then DROP `v1_sentinel_audit` via `$sentinelPdo->exec('DROP TABLE "v1_sentinel_audit"')`. Drive a second empty-agent envelope; assert `StorageFailed('storage_substrate_failure')` from the sentinel substrate (the table is gone; the substrate's narrow catch converts the PDOException). The case comment must state: "PD-PG4 mirrors PD4's runtime path (sentinel-slot failure via envelope rejection) but uses a live Postgres PDO with a dropped table rather than a PDO double."

   Cleanup: `DROP TABLE IF EXISTS "v1_sentinel_audit"` in a finally block via a fresh PDO.

   **casePDPG5() — multi-PDO failure (audit + landing slots):**
   Proves that the four-PDO partition property holds when two PDO slots fail simultaneously. Approach: build `ProductionComposition` with one real `EnrollmentBinding` and a matching integrity key using four fresh PDOs; terminate both the audit-slot PDO and the landing-slot PDO via `pg_terminate_backend`. Drive an envelope; assert that a `StorageFailed('storage_substrate_failure')` is raised (the exact slot that fires first depends on pipeline order; asserting any `StorageFailed` with the correct reason code is sufficient). The enrollment and sentinel PDOs remain alive — the enrollment lookup succeeds (binding found), and if the sentinel PDO is reached, it must not raise. Assert that no PHP `Error` or `Throwable` other than `StorageFailed` escapes. The case comment must explain: "PD-PG5 mirrors PD5's multi-PDO-failure property at the Postgres level. Two slots (audit and landing) fail; the pipeline surfaces the first StorageFailed it encounters. Enrollment and sentinel remain operational."

   Cleanup: drop test tenant schemas in a finally block via a fresh PDO.

   Method signature for all five cases: `private function casePDPG1(): array` through `private function casePDPG5(): array`, returning `$failures` (empty on pass, non-empty strings on assertion failure), exactly matching the pattern of caseFRPG1–caseFRPG4.

   === README.md modification ===

   Locate the existing `PD` bullet (confirmed at pre-flight 1f). It currently ends with: "Production-composition-level counterpart to the layered-adapter-level FR-series (Step 107)."

   Extend the bullet inline — do NOT create a new bullet — by appending after the closing period the following text (matching the CO entry's inline-sub-series style):

   " Unconditional `PD1`–`PD5`, via in-file PDO double. Env-gated `PD-PG1`–`PD-PG5` promote the same coverage to real Postgres: each of the four PDO slots (audit, enrollment, landing, sentinel) is exercised with a live connection-failure mechanism (`pg_terminate_backend()` or mid-sequence schema/table drop), and `PD-PG5` covers a simultaneous two-slot failure (audit + landing). Gated by `V1_VERIFY_PG_DSN`; env-skip is silent and green, matching the gate discipline of the PG, SA-PG, CO-PG, and FR-PG series."

   Do NOT add a new bullet. Do NOT change any other bullet. Do NOT change the section headings, the Environmental gates section, or the Manifest-as-truth section.

   Do NOT:
   - Rename or extract `frPgFreshPdo()`. It stays exactly as it is.
   - Touch caseFRPG1–caseFRPG4 or any other existing case.
   - Add any new `use` statement, exception class, interface, vocabulary constant, or adapter to BehavioralChecks.php.
   - Add a `PD-PG` listing to the Environmental gates section of README.md — the existing gate discipline paragraph covers all env-gated series; PD-PG conforms to it without needing its own sentence there.
   - Emit a skip line from any PD-PG case — the once-emitted line from `pgConnect()` covers all env-gated cases for the run.
   - Add a CHANGELOG entry.
   - Edit any section of README.md other than the PD bullet.
   - Reorder the PD bullet relative to the PC bullet or any other bullet.
   - Introduce new vocabulary (no new reason codes, no new exception types, no new subsystem names).
   - Touch /v1/INVARIANTS.md — that is Step 113, which is downstream.
   - Create a new helper file; all doubles and helpers live only inside BehavioralChecks.php.

3. Hard constraints during the edit:

   - Do NOT modify any production v1 source file under /v1/Contract/, /v1/Ingress/, /v1/Audit/, /v1/Handoff/, /v1/Landing/, /v1/Pipeline/, /v1/Adapter/, /v1/Composition/, or /v1/EntryPoint/.
   - Do NOT modify PRODUCTION_MANIFEST.php. BehavioralChecks.php is a harness file and is not manifest-enumerated (pre-flight 1i confirms this).
   - Do NOT touch any pilot path: /src/, /modules/, /core/, /templates/, /public/, /migrations/ (excluding /migrations/saas/), /bin/, /config/.
   - Do NOT create a new file. All code goes into the existing BehavioralChecks.php.
   - Do NOT add any new import (`use` statement) to BehavioralChecks.php. Every class the PD-PG cases need is already imported.
   - If at any point the edit requires adding a new `use` statement or a new helper file, STOP and surface — do not improvise.
   - The env-skip path (null from `pdPgFreshPdo()`) must return `[]` immediately and silently, exactly as FR-PG cases do.
   - The dispatch list order is load-bearing (cases run in order). PD-PG entries must be inserted immediately after `casePD5` and before whatever currently follows it — do not insert elsewhere.

4. Verify after the edit:

   - `php /var/www/access-portal-dev/v1/Verify/all.php` exits 0 and ends with `v1 verify: ALL OK`.
   - `grep -cE 'casePDPG[0-9]' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php` returns 10 (five dispatch entries + five method definitions).
   - `grep -cE '\bPD-PG[0-9]\b' /var/www/access-portal-dev/v1/Verify/README.md` returns 2 (PD-PG1 and PD-PG5 cited in the extended PD bullet). If any PD-PG case number between 1 and 5 is absent from the bullet, STOP and surface.
   - `php /var/www/access-portal-dev/v1/Composition/smoke.php` exits 0.
   - `php /var/www/access-portal-dev/v1/Composition/smoke_split.php` exits 0.
   - `php /var/www/access-portal-dev/v1/Composition/smoke_full.php` exits 0.
   - `php /var/www/access-portal-dev/v1/Composition/smoke_postgres.php` exits 0 (run or env-skip).
   - `php /var/www/access-portal-dev/v1/Composition/smoke_sentinel.php` exits 0 (run or env-skip) — if the file does not exist, skip this check and note it in the summary.
   - Confirm BehavioralChecks.php is valid UTF-8 and has no trailing whitespace runs introduced by the edit.
   - Confirm README.md is valid UTF-8 and has no trailing whitespace runs introduced by the edit.
   - Confirm the README.md section order (Inventory → Suites → Checks → Behavioral series → Environmental gates → Manifest-as-truth → Interpreting failures → Doubles) is preserved.
   - If `all.php` is NOT green OR any smoke regresses, STOP and surface immediately — do not attempt to fix production source.

OUTPUT
- The path to the summary file at ai-workflow/executor/summaries/step-116-pd-pg-cases.md
- The verify suite result (one line)
- The path to the updated WHERE_I_AM.md
- Nothing else.

RULES
- Pilot is untouched. Changed paths at the end: exactly /v1/Verify/BehavioralChecks.php and /v1/Verify/README.md.
- Charter wins over convenience. INVARIANTS.md §15 line 340 and line 422 carry the deferred-carve-out this step closes — the cases prove the property at the Postgres substrate level. No production source is touched to make the cases pass.
- Code + doc surgical. One code file (BehavioralChecks.php), one doc file (README.md). No other files.
- Pattern fidelity: casePDPG1–casePDPG5 must structurally mirror caseFRPG1–caseFRPG4. The `pdPgFreshPdo()` helper is an exact parallel of `frPgFreshPdo()` — same guard logic, separate function. Dispatch order matches the FR-PG/PD relationship (FRPG then PD then PD-PG in the run() list, with no gaps inserted between adjacent series).
- Stop after the verification block. Wait for the Verifier.

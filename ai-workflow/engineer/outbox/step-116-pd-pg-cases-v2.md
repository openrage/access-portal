SESSION: Post-V1 Hardening — Step 116 v2 — Live-Postgres PD-PG behavioral cases (revised)

CONTEXT

- V1 foundation is closed (docs/V1_COMPLETE.md; docs/ARCHITECTURE_CHECKPOINT.md Section 9). This is the first implementation step of the post-v1 hardening workstream. The explicit authorization for this work is in /v1/INVARIANTS.md at line 340 (§15 PD-series harness enforcement block) and line 422 (§end-to-end demonstrability block), both of which carry the deferral sentence: "Live-Postgres failure-injection…remains a future Strategist-authorized step." That deferral is hereby authorized by the Strategist directive at ai-workflow/strategist/outbox/step-116-pd-pg-cases-v2.md.

- This is a kick-back resolution (v2) of Step 116. The Executor halted pre-flight on the v1 directive because PD-PG3 and PD-PG4 specified DROP SCHEMA / DROP TABLE as their failure injection mechanism. The substrates auto-heal both operations: `PostgresTenantPartitionedStorage::put()` calls `ensureSchema()` unconditionally at line 73 on every write; `PostgresSentinelAuditStorage::append()` calls `ensureTable()` unconditionally at line 73 on every append. Dropping the schema or table and then writing again produces a successful write, not `StorageFailed`. The v2 directive resolves this by switching ALL FIVE PD-PG cases to `pg_terminate_backend()` on the respective PDO slot. FR-PG1 and FR-PG3 (auto-heal pin-tests) are explicitly NOT the pattern for any PD-PG case; caseFRPG2 (lines 7439–7537 in BehavioralChecks.php) is the closest pattern for all five cases.

- The README pattern for inline sub-series descriptions: the `CO` entry (README line 76) integrates its CO-PG env-gated sub-series inline within the same bullet. The `FR` entry (README line 77) does NOT currently have an FR-PG sub-entry — confirmed by Executor pre-flight on the v1 directive. The CO inline-extension pattern is the correct model for the PD-PG README sub-entry. The executor must extend the existing `PD` bullet in place, matching the CO entry's style. The inline text must reference `pg_terminate_backend()` as the mechanism and must NOT reference DROP TABLE or DROP SCHEMA.

- Step 113 (documentation refresh of /v1/INVARIANTS.md acknowledging the PD-PG series) was halted at pre-flight because the PD-PG cases were absent. The decision document is at ai-workflow/executor/outbox/decision-step-113-pd-pg-cases-absent.md. Step 113 is downstream of this step and is NOT in scope here. Do NOT touch /v1/INVARIANTS.md.

- Pilot is untouched. Files in /src/, /modules/, /core/, /templates/, /public/, /migrations/ (excluding /migrations/saas/), /bin/, /config/ MUST NOT be touched, imported from, or referenced.

THIS STEP: add five env-gated `PD-PG`-prefixed behavioral case methods (`casePDPG1` through `casePDPG5`) to `/v1/Verify/BehavioralChecks.php` — proving four-PDO failure-domain isolation at the real-Postgres level via `pg_terminate_backend()` on each PDO slot — and register them in the `run()` dispatch list immediately after `casePD5`. Add a PD-PG sub-series description inline within the existing `PD` bullet in `/v1/Verify/README.md`, matching the CO entry's inline sub-series style and referencing `pg_terminate_backend()` as the mechanism. Code + doc surgical (one code file, one doc file). No production source touched. No manifest change. `php v1/Verify/all.php` must remain green both with and without `V1_VERIFY_PG_DSN` set.

DO EXACTLY THIS, AND STOP:

1. Pre-flight (read-only). Capture verbatim:

   a) `grep -cE '\bPD-?PG[0-9]\b' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Must return 0. If non-zero, PD-PG cases already exist — STOP and surface. Do not overwrite existing work.

   b) `grep -n 'casePD[0-9]' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Must match exactly five dispatch entries (`casePD1`–`casePD5`) at lines 238–242 AND five corresponding method definitions. Capture the line numbers of both the dispatch entries and the method definitions. The method for `casePD5` must end before the `// ===== Landing-edge checks` block at line 7884. If any entry or method is absent, STOP and surface.

   c) `grep -n 'caseFRPG[0-9]' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Must match exactly four dispatch entries (`caseFRPG1`–`caseFRPG4`) at lines 234–237 AND four method definitions. Confirm `caseFRPG2` is at line 7439 — this is the primary pattern for all five PD-PG cases. If any entry or method is absent, STOP and surface.

   d) `grep -n 'private function frPgFreshPdo' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Must return exactly one match (line 7322). Capture the line number. The new `pdPgFreshPdo()` will parallel this helper — do NOT rename, extract, or modify `frPgFreshPdo()`. If absent, STOP and surface.

   e) `grep -n 'FR-PG' /var/www/access-portal-dev/v1/Verify/README.md`
      Expected result: zero matches. If FR-PG IS present, capture its location and note it; the CO entry (line 76) remains the reference model regardless. If FR-PG is absent (expected), proceed with CO as the sole model.

   f) `grep -n '^- .PD.' /var/www/access-portal-dev/v1/Verify/README.md`
      Locate the existing PD bullet (currently at line 98). Capture its full current text verbatim — it ends with "Production-composition-level counterpart to the layered-adapter-level FR-series (Step 107)." The PD-PG sub-series description must be appended inline as a continuation of this bullet, not as a separate bullet.

   g) `grep -cE '^- .PD-PG' /var/www/access-portal-dev/v1/Verify/README.md`
      Must return 0. If non-zero, a standalone PD-PG bullet already exists — STOP and surface.

   h) `php /var/www/access-portal-dev/v1/Verify/all.php`
      Capture exit code and last line. Must exit 0 and end with `v1 verify: ALL OK`. If not green, STOP and surface before any edit.

   i) `grep -c 'v1/Verify/' /var/www/access-portal-dev/v1/Verify/PRODUCTION_MANIFEST.php`
      Must return 0. Confirms harness files are not manifest-enumerated, so adding cases to BehavioralChecks.php has no manifest implication. If non-zero, STOP and surface.

   j) `grep -n 'ensureSchema\|ensureTable' /var/www/access-portal-dev/v1/Adapter/Storage/PostgresTenantPartitionedStorage.php | head -5`
      Confirm `ensureSchema()` appears in `put()` at line 73. This verifies the auto-heal premise: DROP SCHEMA on the landing PDO is fully healed by the next `put()` call. If `ensureSchema` does NOT appear unconditionally in `put()`, STOP and surface — the substrate behavior has changed.

   k) `grep -n 'ensureTable' /var/www/access-portal-dev/v1/Adapter/Storage/PostgresSentinelAuditStorage.php | head -5`
      Confirm `ensureTable()` appears in `append()` at line 73. This verifies the auto-heal premise: DROP TABLE on the sentinel PDO is fully healed by the next `append()` call. If `ensureTable` does NOT appear unconditionally in `append()`, STOP and surface.

2. Modification. Edit ONLY these two files: `/var/www/access-portal-dev/v1/Verify/BehavioralChecks.php` and `/var/www/access-portal-dev/v1/Verify/README.md`.

   === BehavioralChecks.php — part A: register new cases in dispatch list ===

   In the `run()` dispatch array, immediately after the line containing `'casePD5'` (line 242, confirmed in pre-flight 1b), insert exactly five new entries in this order:

   ```
   'casePDPG1',
   'casePDPG2',
   'casePDPG3',
   'casePDPG4',
   'casePDPG5',
   ```

   These entries must sit between `'casePD5'` and whatever currently follows it (pre-flight 1b captures what follows — preserve that adjacency). Do NOT reorder any existing entries.

   === BehavioralChecks.php — part B: add pdPgFreshPdo() helper and section comment ===

   Immediately after the closing brace of `casePD5()` (line 7882, confirmed in pre-flight 1b) and immediately before the `// ===== Landing-edge checks (Step 85) =====` block (line 7884), insert the section comment block followed directly by the helper function.

   The section comment block must read exactly:

   ```php
   // ===== Per-PDO failure-domain checks — live-Postgres (Step 116) =====
   //
   // PD-PG-series proves that the four-PDO failure-domain isolation
   // property demonstrated unconditionally by PD1–PD5 (via in-file PDO
   // doubles) holds against real Postgres connection-failure mechanisms.
   // Each case uses `pdPgFreshPdo()` — a parallel to `frPgFreshPdo()` —
   // to open a dedicated PDO that is NOT the shared `pgConnect()` cache.
   // A terminated test PDO must not pollute the shared PDO used by PG,
   // SA-PG, CO-PG, and EP7 cases.
   //
   // Gate discipline: each case calls `pdPgFreshPdo()` at entry; if it
   // returns null (env absent or system database), the case returns []
   // immediately — silent env-skip, green. The once-emitted skip line
   // from pgConnect() (printed earlier in the run) covers all env-gated
   // series; PD-PG must not emit a second skip line.
   //
   // Failure mechanism used by ALL five cases:
   //   - pg_terminate_backend(pg_backend_pid()): terminates the session;
   //     the substrate's narrow catch (PDOException) converts the dead-
   //     connection error to StorageFailed('storage_substrate_failure').
   //   DROP TABLE / DROP SCHEMA are NOT used here — those operations are
   //   auto-healed on the very next write by ensureSchema() / ensureTable()
   //   (each called unconditionally in put() / append()), so they cannot
   //   produce StorageFailed on these substrates.
   //
   // Each of the four PDO slots (audit, enrollment, landing, sentinel)
   // is exercised with pg_terminate_backend to isolate it from the others.
   // PD-PG5 exercises multi-PDO failure (audit + landing slots) to confirm
   // the production composition's four-PDO partition property is not
   // sensitive to which subset of PDOs fail.
   //
   // Cleanup: every case uses try/finally; cleanup always opens a FRESH
   // PDO via pdPgFreshPdo() so cleanup runs even when the test PDO is dead.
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

   This is a PRIVATE method, identical in structure and guard logic to `frPgFreshPdo()` (line 7322). It is separate by design — renaming or extracting `frPgFreshPdo()` is explicitly prohibited.

   === BehavioralChecks.php — part C: add the five case methods ===

   After `pdPgFreshPdo()`, add the five case methods in order. The structural pattern for ALL five cases is `caseFRPG2` (lines 7439–7537): fresh PDO per slot, env-gate at entry, try/finally cleanup using a fresh PDO, `pg_terminate_backend` injection, `StorageFailed('storage_substrate_failure')` assertion. FR-PG1 and FR-PG3 (which assert auto-heal success, not StorageFailed) are NOT the pattern for any PD-PG case.

   All classes needed by these cases are already imported at the top of BehavioralChecks.php: `ProductionComposition`, `ProductionPipelineConfig`, `PostgresTenantPartitionedStorage`, `PostgresSentinelAuditStorage`, `PersistedBoundaryAuditWriter`, `PersistedSentinelBoundaryAuditWriter`, `PersistedEnvelopeLander`, `PersistedEnrollmentBindingStore`, `V1Pipeline`, `BoundaryAuditVocabulary`, `BoundaryAuditRecord`, `TenantScope`, `TenantClaim`, `StorageFailed`, `DateTimeImmutable`. Do NOT add any new `use` statements. If any required class is not already imported, STOP and surface — do not improvise.

   Method signatures: `private function casePDPG1(): array` through `private function casePDPG5(): array`, each returning `$failures` (empty array on pass, non-empty strings on assertion failure), exactly matching the pattern of `caseFRPG1`–`caseFRPG4`.

   **casePDPG1() — audit PDO terminated via pg_terminate_backend:**

   Case comment must state verbatim: "PD-PG1 — audit PDO terminated mid-sequence. `pg_terminate_backend` kills the session; `ensureSchema` cannot recover a terminated connection; the substrate's narrow PDOException catch converts the dead-connection error to `StorageFailed('storage_substrate_failure')`. Prior audit writes are durable (verified via fresh PDO). Other slots (enrollment, landing, sentinel) are unaffected."

   Structure:
   - Call `pdPgFreshPdo()` at entry; if null, return [] immediately (silent env-skip).
   - Open four fresh PDOs — one per slot — each via a separate `pdPgFreshPdo()` call. Assign them: `$auditPdo`, `$enrollmentPdo`, `$landingPdo`, `$sentinelPdo`. If any returns null, return []. The test PDOs must be separate from each other and from the shared `pgConnect()` cache.
   - Build `ProductionComposition` with one real `EnrollmentBinding` and a matching integrity key; pass the four fresh PDOs as the four slot PDOs in `ProductionPipelineConfig`.
   - Drive a valid envelope with the enrolled agent so the pipeline reaches the audit-write path on the audit-slot PDO.
   - Terminate the audit-slot PDO: `try { $auditPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())'); } catch (\PDOException) { /* expected */ }`.
   - Drive a second envelope; assert `StorageFailed('storage_substrate_failure')` is raised.
   - Open a fresh PDO and verify the first envelope's audit write is durable (readback via `PersistedBoundaryAuditWriter::recordsForTenant()`; expect count >= 1).
   - Cleanup in finally: drop the test tenant schema via `pdPgFreshPdo()` using `DROP SCHEMA IF EXISTS "v1_t_<tenant>" CASCADE`.

   **casePDPG2() — enrollment PDO terminated via pg_terminate_backend:**

   Case comment must state verbatim: "PD-PG2 uses real bindings (unlike PD2's empty-bindings approach) because the live Postgres substrate allows seeding to succeed before the failure is injected; this proves enrollment-PDO failure-domain isolation at runtime, not only at construction time."

   Structure:
   - Call `pdPgFreshPdo()` at entry; if null, return [] immediately.
   - Open four fresh PDOs — one per slot — each via a separate `pdPgFreshPdo()` call.
   - Build `ProductionComposition` with one real `EnrollmentBinding` and a matching integrity key; the seeding loop succeeds against the live Postgres substrate during `build()`.
   - Terminate the enrollment-slot PDO: `try { $enrollmentPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())'); } catch (\PDOException) { /* expected */ }`.
   - Drive an envelope whose agent is NOT in the enrollment store, so the enrollment lookup path is exercised and hits the terminated PDO.
   - Assert `StorageFailed('storage_substrate_failure')`.
   - Cleanup in finally: drop the test tenant schema via `pdPgFreshPdo()`.

   **casePDPG3() — landing PDO terminated via pg_terminate_backend:**

   Case comment must state verbatim: "PD-PG3 — landing PDO terminated mid-sequence. `DROP SCHEMA` is NOT used here because `PostgresTenantPartitionedStorage::put()` calls `ensureSchema()` unconditionally on every write, which auto-heals a dropped schema and prevents `StorageFailed` from surfacing. `pg_terminate_backend` terminates the session; the dead connection cannot be recovered; the substrate's narrow catch converts the resulting PDOException to `StorageFailed('storage_substrate_failure')`."

   Structure:
   - Call `pdPgFreshPdo()` at entry; if null, return [] immediately.
   - Open four fresh PDOs — one per slot — each via a separate `pdPgFreshPdo()` call.
   - Build `ProductionComposition` with one real `EnrollmentBinding` and a matching integrity key; four fresh PDOs.
   - Drive a valid envelope to landing-success.
   - Terminate the landing-slot PDO: `try { $landingPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())'); } catch (\PDOException) { /* expected */ }`.
   - Drive a second envelope; assert `StorageFailed('storage_substrate_failure')` from the landing substrate.
   - Cleanup in finally: drop the test tenant schema via `pdPgFreshPdo()` using `DROP SCHEMA IF EXISTS "v1_t_<tenant>" CASCADE`.
   - Do NOT use `DROP SCHEMA` or `DROP TABLE` as failure injection in this case under any circumstance.

   **casePDPG4() — sentinel PDO terminated via pg_terminate_backend:**

   Case comment must state verbatim: "PD-PG4 — sentinel PDO terminated mid-sequence. `DROP TABLE` is NOT used here because `PostgresSentinelAuditStorage::append()` calls `ensureTable()` unconditionally on every append, which auto-heals a dropped table and prevents `StorageFailed` from surfacing. `pg_terminate_backend` terminates the session; the substrate's narrow catch converts the resulting PDOException to `StorageFailed('storage_substrate_failure')`. Uses empty bindings (like PD4) so the seeding loop is a no-op."

   Structure:
   - Call `pdPgFreshPdo()` at entry; if null, return [] immediately.
   - Open four fresh PDOs — one per slot — each via a separate `pdPgFreshPdo()` call.
   - Build `ProductionComposition` with EMPTY bindings and EMPTY integrity keys (seeding loop is a no-op; composition succeeds cleanly).
   - Drive an empty-agent envelope (no matching binding) so the rejection path routes the audit record to the sentinel substrate via the sentinel-slot PDO.
   - Terminate the sentinel-slot PDO: `try { $sentinelPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())'); } catch (\PDOException) { /* expected */ }`.
   - Drive a second empty-agent envelope; assert `StorageFailed('storage_substrate_failure')` from the sentinel substrate.
   - Cleanup in finally: `DROP TABLE IF EXISTS "v1_sentinel_audit"` via a fresh PDO from `pdPgFreshPdo()`.
   - Do NOT use `DROP TABLE` or `DROP SCHEMA` as failure injection in this case under any circumstance.

   **casePDPG5() — multi-PDO failure: audit + landing slots terminated:**

   Case comment must state verbatim: "PD-PG5 mirrors PD5's multi-PDO-failure property at the Postgres level. Two slots (audit and landing) are terminated via `pg_terminate_backend`; the pipeline surfaces the first `StorageFailed` it encounters. Enrollment and sentinel remain operational."

   Structure:
   - Call `pdPgFreshPdo()` at entry; if null, return [] immediately.
   - Open four fresh PDOs — one per slot — each via a separate `pdPgFreshPdo()` call.
   - Build `ProductionComposition` with one real `EnrollmentBinding` and a matching integrity key; four fresh PDOs.
   - Terminate both the audit-slot PDO and the landing-slot PDO via `pg_terminate_backend` (each with a try/catch PDOException as above).
   - Drive an envelope; assert that `StorageFailed('storage_substrate_failure')` is raised. The exact slot that fires first depends on pipeline order; asserting any `StorageFailed` with the correct reason code is sufficient.
   - Assert no PHP `Error` or non-`StorageFailed` `Throwable` escapes.
   - Assert the enrollment and sentinel PDOs remain alive (enrollment lookup succeeds; sentinel does not raise unexpectedly).
   - Cleanup in finally: drop test tenant schemas via a fresh PDO from `pdPgFreshPdo()`.

   === README.md modification ===

   Locate the existing `PD` bullet (line 98, confirmed at pre-flight 1f). It currently ends with: "Production-composition-level counterpart to the layered-adapter-level FR-series (Step 107)."

   Extend the bullet inline — do NOT create a new bullet — by appending after the closing period the following text, matching the CO entry's inline-sub-series style:

   " Unconditional `PD1`–`PD5`, via in-file PDO doubles. Env-gated `PD-PG1`–`PD-PG5` promote the same coverage to real Postgres: each of the four PDO slots (audit, enrollment, landing, sentinel) is exercised by terminating the slot's session via `pg_terminate_backend()`, proving the substrate's narrow PDOException catch converts dead-connection errors to `StorageFailed('storage_substrate_failure')` without affecting the other slots; `PD-PG5` covers simultaneous two-slot failure (audit + landing). Gated by `V1_VERIFY_PG_DSN`; env-skip is silent and green, matching the gate discipline of the PG, SA-PG, CO-PG, and FR-PG series."

   Do NOT add a new bullet. Do NOT change any other bullet. Do NOT describe DROP TABLE or DROP SCHEMA as PD-PG mechanisms in the README. Do NOT change the section headings, the Environmental gates section, or the Manifest-as-truth section.

   Do NOT:
   - Rename or extract `frPgFreshPdo()`. It stays exactly as it is.
   - Touch `caseFRPG1`–`caseFRPG4` or any other existing case.
   - Add any new `use` statement, exception class, interface, vocabulary constant, or adapter to BehavioralChecks.php.
   - Add a `PD-PG` listing to the Environmental gates section of README.md — the existing gate discipline paragraph covers all env-gated series.
   - Emit a skip line from any PD-PG case — the once-emitted line from `pgConnect()` covers all env-gated cases for the run.
   - Add a CHANGELOG entry.
   - Edit any section of README.md other than the PD bullet.
   - Reorder the PD bullet relative to the PC bullet or any other bullet.
   - Introduce new vocabulary (no new reason codes, no new exception types, no new subsystem names).
   - Touch /v1/INVARIANTS.md — that is Step 113, which is downstream.
   - Create a new helper file; all doubles and helpers live only inside BehavioralChecks.php.
   - Use `DROP SCHEMA` or `DROP TABLE` as failure injection in any PD-PG case — those mechanisms auto-heal on the next write and cannot produce `StorageFailed` on these substrates.

3. Hard constraints during the edit:

   - Do NOT modify any production v1 source file under /v1/Contract/, /v1/Ingress/, /v1/Audit/, /v1/Handoff/, /v1/Landing/, /v1/Pipeline/, /v1/Adapter/, /v1/Composition/, or /v1/EntryPoint/.
   - Do NOT modify PRODUCTION_MANIFEST.php. BehavioralChecks.php is a harness file and is not manifest-enumerated (pre-flight 1i confirms this).
   - Do NOT touch any pilot path: /src/, /modules/, /core/, /templates/, /public/, /migrations/ (excluding /migrations/saas/), /bin/, /config/.
   - Do NOT create a new file. All code goes into the existing BehavioralChecks.php.
   - Do NOT add any new import (`use` statement) to BehavioralChecks.php. Every class the PD-PG cases need is already imported.
   - If at any point the edit requires adding a new `use` statement or a new helper file, STOP and surface — do not improvise.
   - The env-skip path (null from `pdPgFreshPdo()`) must return `[]` immediately and silently, exactly as caseFRPG2 does at lines 7449–7451.
   - The dispatch list order is load-bearing. PD-PG entries must be inserted immediately after `casePD5` (line 242) — do not insert elsewhere.
   - The section comment must NOT list "DROP TABLE" or "DROP SCHEMA" as failure mechanisms used by PD-PG. This claim was wrong in v1 and is explicitly prohibited in v2.
   - casePDPG3 must use `pg_terminate_backend` on `$landingPdo`. It must NOT use DROP SCHEMA. If any step in your reasoning says "drop the schema for PD-PG3" — STOP; that is the wrong v1 approach.
   - casePDPG4 must use `pg_terminate_backend` on `$sentinelPdo`. It must NOT use DROP TABLE. If any step in your reasoning says "drop the table for PD-PG4" — STOP; that is the wrong v1 approach.

4. Verify after the edit:

   - `php /var/www/access-portal-dev/v1/Verify/all.php` exits 0 and ends with `v1 verify: ALL OK`.
   - `grep -cE 'casePDPG[0-9]' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php` returns 10 (five dispatch entries + five method definitions).
   - `grep -cE '\bPD-PG[0-9]\b' /var/www/access-portal-dev/v1/Verify/README.md` returns at least 2 (PD-PG1 and PD-PG5 cited in the extended PD bullet).
   - `grep -c 'DROP SCHEMA\|DROP TABLE' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php` — count the occurrences in the NEW code only. The PD-PG case bodies and section comment must NOT contain DROP SCHEMA or DROP TABLE (only the finally-block cleanup for PD-PG1/PD-PG3 may use DROP SCHEMA IF EXISTS for tenant cleanup, and PD-PG4's finally may use DROP TABLE IF EXISTS for sentinel cleanup — these are cleanup paths, not failure injection). If DROP SCHEMA or DROP TABLE appears in any PD-PG case body as failure injection (i.e., before the StorageFailed assertion), STOP and surface.
   - `php /var/www/access-portal-dev/v1/Composition/smoke.php` exits 0.
   - `php /var/www/access-portal-dev/v1/Composition/smoke_split.php` exits 0.
   - `php /var/www/access-portal-dev/v1/Composition/smoke_full.php` exits 0.
   - `php /var/www/access-portal-dev/v1/Composition/smoke_postgres.php` exits 0 (run or env-skip).
   - `php /var/www/access-portal-dev/v1/Composition/smoke_sentinel.php` exits 0 (run or env-skip).
   - Confirm BehavioralChecks.php is valid UTF-8 and has no trailing whitespace runs introduced by the edit.
   - Confirm README.md is valid UTF-8 and has no trailing whitespace runs introduced by the edit.
   - Confirm the README.md section order (Inventory → Suites → Checks → Behavioral series → Environmental gates → Manifest-as-truth → Interpreting failures → Doubles) is preserved.
   - If `all.php` is NOT green OR any smoke regresses, STOP and surface immediately — do not attempt to fix production source.

OUTPUT
- The path to the summary file at ai-workflow/executor/summaries/step-116-pd-pg-cases-v2.md
- The verify suite result (one line)
- The path to the updated WHERE_I_AM.md
- Nothing else.

RULES
- Pilot is untouched. Changed paths at the end: exactly /v1/Verify/BehavioralChecks.php and /v1/Verify/README.md.
- Charter wins over convenience. INVARIANTS.md §15 line 340 and line 422 carry the deferred carve-out this step closes — the cases prove the property at the Postgres substrate level using `pg_terminate_backend`. No production source is touched to make the cases pass.
- Code + doc surgical. One code file (BehavioralChecks.php), one doc file (README.md). No other files.
- Pattern fidelity: casePDPG1–casePDPG5 must structurally mirror caseFRPG2 (lines 7439–7537). FR-PG1 and FR-PG3 (auto-heal pin-tests) are explicitly NOT the pattern for any PD-PG case. The `pdPgFreshPdo()` helper is an exact parallel of `frPgFreshPdo()` — same guard logic, separate function.
- Mechanism discipline: all five PD-PG cases use `pg_terminate_backend()`. DROP TABLE and DROP SCHEMA do not appear as failure injection in any PD-PG case body or section comment.
- Stop after the verification block. Wait for the Verifier.

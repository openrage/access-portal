SESSION: Post-V1 Hardening — Step 116 — Add PD-PG live-Postgres failure-domain cases to BehavioralChecks.php and README

CONTEXT

- This is the first step of the post-v1 hardening workstream. V1 foundation is closed (docs/V1_COMPLETE.md, docs/ARCHITECTURE_CHECKPOINT.md §9). Hardening is a separate authorized workstream; this step does not reopen v1 foundation work.

- The target deferred property is /v1/INVARIANTS.md §15: live-Postgres PD coverage. Lines 340 and 422 each carry an explicit deferral sentence ("Live-Postgres failure-injection … remains a future Strategist-authorized step"). The Strategist's directive IS that authorization.

- The structural template is Step 111 (FR → FR-PG promotion): PD1–PD5 (unconditional, in-file PDO doubles) are to PD-PG1–PD-PG4 (env-gated, live-Postgres) exactly as FR1–FR4 were to FR-PG1–FR-PG4. The private `frPgFreshPdo()` helper (BehavioralChecks.php lines 7322–7343) is the implementation template for the new parallel private `pdPgFreshPdo()` helper.

- Each PD-PG case opens its own fresh PDO via `pdPgFreshPdo()` — NOT the shared `pgConnect()` cache — because PD-PG2 deliberately kills its session and a damaged shared connection would corrupt subsequent cases. Every cleanup `finally` block MUST open a second fresh PDO so cleanup runs even when the test PDO is dead. This is the same discipline as FR-PG2.

- PD-PG cases MUST NOT use `OkayPdo` or `PD_FailingPdo`. Those in-file doubles throw `\Error` (not `\PDOException`) on `prepare`/`exec`/`query`, masking the failure-domain property. PD-PG bypasses the OkayPdo constraint entirely by using real Postgres connections.

- The README addition is a new `PD-PG` bullet immediately after the existing `PD` bullet in the "Production composition" section, modeled on the `SA-PG` bullet pattern (a dedicated env-gated bullet directly after its unconditional counterpart). FR-PG has no dedicated README bullet; SA-PG is the correct editorial template.

- Pilot is untouched. Files in /src/, /modules/, /core/, /templates/, /public/, /migrations/ (excluding /migrations/saas/), /bin/, /config/ MUST NOT be touched, imported from, or referenced.

THIS STEP: add four env-gated behavioral cases — `casePDPG1()` through `casePDPG4()` — to /v1/Verify/BehavioralChecks.php, a private `pdPgFreshPdo()` helper, dispatch-array registrations for all four cases, and a `PD-PG` bullet to the "Production composition" section of /v1/Verify/README.md. Two files only; code + doc (harness PHP + README markdown). The verify suite must remain green both with and without `V1_VERIFY_PG_DSN` set — env-skip (returning `[]`) is green.

DO EXACTLY THIS, AND STOP:

1. Pre-flight (read-only). Capture verbatim:

   a) `grep -cE '\bcasePDPG[0-9]\b' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Must return `0`. If non-zero, STOP and surface.

   b) `grep -cE '\bPD-?PG\b' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Must return `0`. If non-zero, STOP and surface.

   c) `grep -c 'casePD5' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Must return `>= 1`. If `0`, STOP and surface.

   d) `grep -n "'casePD5'\|'caseLE1'" /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Capture both line numbers. Confirm `'casePD5'` appears in the dispatch array immediately before `'caseLE1'`. The four PD-PG registrations insert between them.

   e) `grep -c 'frPgFreshPdo' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Must return `>= 1`. If `0`, STOP and surface.

   f) `grep -c 'PD-PG' /var/www/access-portal-dev/v1/Verify/README.md`
      Must return `0`. If non-zero, STOP and surface.

   g) `grep -n 'Production composition\|^- .PD.\|Environmental gates' /var/www/access-portal-dev/v1/Verify/README.md`
      Capture line numbers. Confirm the "Production composition" section exists with a `PD` bullet, and that the `PD` bullet is the last bullet in that section before `## Environmental gates`. The new `PD-PG` bullet inserts after `PD` and before `## Environmental gates`.

   h) Read the `casePD5()` method body (approximately lines 7861–7882 of BehavioralChecks.php) and the start of the Landing-edge comment that follows it. Capture the exact line number of the closing `}` of `casePD5()` and the `// ===== Landing-edge checks` comment line. The new section inserts between them.

   i) `grep -n 'private function makeLandingRequestFor\|PersistedEnvelopeLander\|->land(' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php | head -20`
      Capture the exact signature of `makeLandingRequestFor()` and the argument shape passed to `->land()` in existing LAP cases. This confirms the landing API to use in `casePDPG2()`.

   j) `php /var/www/access-portal-dev/v1/Verify/all.php`
      Must exit `0` and end with `v1 verify: ALL OK`. If not green, STOP and surface before making any change.

2. Modification. Edit ONLY these two files: /v1/Verify/BehavioralChecks.php and /v1/Verify/README.md.

   --- BehavioralChecks.php edits ---

   EDIT A — Dispatch-array insertion:
   In the dispatch array (pre-flight step 1d confirmed positions), insert four entries immediately after `'casePD5'` and before `'caseLE1'`:
   ```
               'casePDPG1',
               'casePDPG2',
               'casePDPG3',
               'casePDPG4',
   ```
   Match the indentation and quoting of the adjacent `'casePD5'` and `'caseLE1'` entries exactly.

   EDIT B — Method block insertion:
   Immediately after the closing `}` of `casePD5()` (and any trailing blank line), and before the `// ===== Landing-edge checks` comment block, insert the following in order:

   (i) Section-header comment block (match the style of `// ===== Live-Postgres Failure-Recovery checks (Step 111) =====`):
   ```
       // ===== Live-Postgres per-PDO failure-domain checks (Step 116) =====
       //
       // PD-PG-series proves the four-PDO production-composition failure-
       // domain isolation property (PD1–PD5) holds against real Postgres,
       // where failure-injection is operational: a session is killed via
       // pg_terminate_backend(pg_backend_pid()), or a substrate table is
       // dropped mid-sequence. In all cases the substrate's narrow
       // catch (PDOException) converts the failure to
       // StorageFailed('storage_substrate_failure') at the boundary
       // owning the failing PDO; the other three PDOs are unaffected.
       //
       // PD-PG4 (sentinel slot) drives a full envelope through
       // ProductionComposition so the SplitBoundaryAuditWriter →
       // PostgresSentinelAuditStorage runtime routing is exercised under
       // a real dead-connection failure. This mirrors PD4's design (the
       // one case with observable runtime behavior).
       //
       // Gate discipline: each case uses pdPgFreshPdo() (not the shared
       // pgConnect() cache) because PD-PG2 deliberately kills its
       // session. Cleanup always opens a second fresh PDO so it runs
       // even when the test PDO is dead. Env-skip returns []; the once-
       // emitted skip line from pgConnect() covers all env-gated cases.
       // Do NOT use OkayPdo or PD_FailingPdo — they throw \Error (not
       // \PDOException) and mask the failure-domain property.
   ```

   (ii) `pdPgFreshPdo()` private helper — body is IDENTICAL to `frPgFreshPdo()` lines 7322–7343; only the method name changes:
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

   (iii) `casePDPG1()` — audit PDO session kill. Pattern: FR-PG2 (session kill + durability check via fresh PDO), applied to the audit boundary in isolation. The other three PDOs are opened as fresh real PDOs but the composition is not fully exercised — only the audit writer is driven directly against the audit substrate. Failure surfaces as `StorageFailed('storage_substrate_failure')`. Prior writes are durable, verified via a fourth fresh PDO.

   The case MUST:
   - Open one fresh audit PDO via `pdPgFreshPdo()`. Return `[]` immediately if null.
   - Construct `PostgresTenantPartitionedStorage($auditPdo)` and `PersistedBoundaryAuditWriter($substrate)` directly (not through ProductionComposition, which is not needed to prove the audit boundary in isolation).
   - Use a `$runId = $this->pgRunId()` and `$tenantValue = "pd-pg1-{$runId}"` to avoid cross-case contamination.
   - Write two records using the `$mk` closure pattern from FR-PG1/FR-PG2 (named-argument BoundaryAuditRecord construction, tenant-scoped, OUTCOME_ACCEPTED, REASON_CLEAN_ACCEPTANCE).
   - Kill the session: `try { $auditPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())'); } catch (\PDOException) { }`.
   - Attempt a third write; assert `StorageFailed('storage_substrate_failure')` is caught.
   - Open a fresh durability-check PDO; verify the first two records are present.
   - Use a `finally` block that opens a cleanup fresh PDO and runs `DROP SCHEMA IF EXISTS "v1_t_{$tenantValue}" CASCADE`.

   Mirror `caseFRPG2()` structurally. Principal-identity tags: `"pd-pg1-a-{$runId}"`, `"pd-pg1-b-{$runId}"`, `"pd-pg1-c-{$runId}"`. Failure-message prefix: `PD-PG1`.

   (iv) `casePDPG2()` — landing PDO session kill. Pattern: FR-PG2 applied to the landing boundary. Use `PersistedEnvelopeLander` with `PostgresTenantPartitionedStorage` directly (not through ProductionComposition). The `->land()` method takes a `LandingRequest` object — use `$this->makeLandingRequestFor($tenantValue, $id)` (the helper confirmed at pre-flight step 1i) for the two pre-kill landings. Kill the landing PDO session, attempt a third landing, assert `StorageFailed('storage_substrate_failure')`. Verify the first two landings are durable via `$lander->landingsForTenant(new TenantScope($tenantValue))` on a fresh PDO + fresh lander.

   The case MUST:
   - Open one fresh landing PDO via `pdPgFreshPdo()`. Return `[]` immediately if null.
   - Use `$runId = $this->pgRunId()`, `$tenantValue = "pd-pg2-{$runId}"`.
   - Construct `PostgresTenantPartitionedStorage($landingPdo)` and `PersistedEnvelopeLander($landingSubstrate)` directly.
   - Call `$lander->land($this->makeLandingRequestFor($tenantValue, "pd-pg2-a-{$runId}"))` and `$lander->land($this->makeLandingRequestFor($tenantValue, "pd-pg2-b-{$runId}"))`.

     NOTE: If pre-flight step 1i shows `makeLandingRequestFor()` does NOT exist as a method in BehavioralChecks.php, or if it has a different signature than `(string $tenantValue, string $envelopeId)`, use whatever helper or inline construction is established in the existing LAP cases to create a `LandingRequest`. Match the pattern of the nearest LAP case exactly. Do not invent a new helper.

   - Kill the landing PDO session: `try { $landingPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())'); } catch (\PDOException) { }`.
   - Attempt a third land; assert `StorageFailed('storage_substrate_failure')`.
   - Open a fresh durability-check PDO; verify the first two landings are present via `$freshLander->landingsForTenant(new TenantScope($tenantValue))`.
   - Use a `finally` block that opens a cleanup fresh PDO and runs `DROP SCHEMA IF EXISTS "v1_t_{$tenantValue}" CASCADE`.
   - Failure-message prefix: `PD-PG2`.

   (v) `casePDPG3()` — sentinel PDO dropped-table. Pattern: FR-PG3 applied to the sentinel boundary at the production-composition level. Use `PostgresSentinelAuditStorage` and `PersistedSentinelBoundaryAuditWriter` directly.

   The case MUST:
   - Open one fresh sentinel PDO via `pdPgFreshPdo()`. Return `[]` immediately if null.
   - Use `$runId = $this->pgRunId()`.
   - Construct `PostgresSentinelAuditStorage($pdo)` and `PersistedSentinelBoundaryAuditWriter($substrate)` directly.
   - Write two sentinel records (NO_TENANT_CONTEXT, OUTCOME_REJECTED, reasonCode `'unauthenticated_agent'`) using the `$mk` closure pattern from FR-PG3.
   - Drop the table: `$pdo->exec('DROP TABLE "v1_sentinel_audit"')`.
   - Attempt a third write; assert `StorageFailed('storage_substrate_failure')` OR that the third write succeeds (the substrate re-creates the table via CREATE TABLE IF NOT EXISTS). Mirror FR-PG3's `$thirdSucceeded` branch logic exactly.
   - Read back via `$substrate->readAll()` and assert the expected count (1 if third succeeded, 0 if rejected).
   - Use a `finally` block that opens a cleanup fresh PDO and runs `DROP TABLE IF EXISTS "v1_sentinel_audit"`.
   - Failure-message prefix: `PD-PG3`.

   This is a near-verbatim copy of `caseFRPG3()` with method/prefix naming changed to PD-PG3.

   (vi) `casePDPG4()` — sentinel PDO session kill with full-envelope pipeline exercise. Pattern: PD4 (full envelope through ProductionComposition, sentinel failure surfaces) + FR-PG2 (session kill) on live Postgres. This is the primary end-to-end case.

   The case MUST:
   - Open four fresh PDOs via `pdPgFreshPdo()` (one per slot: audit, enrollment, landing, sentinel). Return `['PD-PG4: could not open all four fresh PDOs for composition.']` if any is null.
   - Build `ProductionComposition` via:
     ```php
     $config   = new ProductionPipelineConfig($auditPdo, $enrollPdo, $landingPdo, $sentinelPdo, [], []);
     $pipeline = (new ProductionComposition())->build($config);
     ```
     Return a build-failure message if an exception is thrown.
   - Kill the sentinel PDO session BEFORE driving the envelope:
     ```php
     try {
         $sentinelPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())');
     } catch (\PDOException) {
         // expected — server-initiated disconnect.
     }
     ```
   - Drive a valid envelope with empty bindings (so IngressVerifier rejects with EnrollmentBindingNotFound, routing the rejection audit through SplitBoundaryAuditWriter → PersistedSentinelBoundaryAuditWriter → dead sentinel PDO):
     ```php
     $envelope = $this->validEnvelope('acme', 'env-pd-pg4');
     $sawFailure = false;
     try {
         $pipeline->process('agent-pd-pg4', $envelope);
     } catch (StorageFailed $e) {
         $sawFailure = true;
         if ($e->getMessage() !== 'storage_substrate_failure') {
             $failures[] = sprintf(
                 "PD-PG4(runtime): StorageFailed reason '%s', expected 'storage_substrate_failure'.",
                 $e->getMessage(),
             );
         }
     }
     if (!$sawFailure) {
         $failures[] = 'PD-PG4(runtime): expected StorageFailed from dead sentinel PDO; got no matching exception.';
     }
     ```
   - No `finally` cleanup block is needed for PD-PG4 because no per-tenant schema or sentinel table is created (the sentinel PDO is killed before it can write, and the enrollment lookup fails before any tenant schema is created). If inspection of the actual execution path reveals cleanup is needed, add a `finally` with a fresh PDO drop of `"v1_sentinel_audit"`.
   - Failure-message prefix: `PD-PG4`.

   --- README.md edit ---

   In the "Production composition" section (pre-flight step 1g confirmed positions), immediately after the `PD` bullet and before the `## Environmental gates` heading, insert a new bullet. Match the blank-line convention of the existing `PC` → `PD` pair (no blank line between adjacent bullets in that section):

   ```
   - `PD-PG` — live-Postgres cases for the production-composition four-PDO partition proving that the failure-domain isolation property (PD1–PD5) holds under real Postgres connection failures: audit PDO session kill (`PD-PG1`), landing PDO session kill (`PD-PG2`), sentinel PDO dropped-table (`PD-PG3`), and sentinel PDO session kill with full-envelope pipeline exercise through `ProductionComposition` → `SplitBoundaryAuditWriter` → `PostgresSentinelAuditStorage` (`PD-PG4`). Each case uses a private fresh PDO (not the shared `pgConnect()` cache); cleanup always opens a second fresh PDO. Env-gated by `V1_VERIFY_PG_DSN`; see below.
   ```

   Do NOT:
   - Edit any other bullet, section heading, or sentence in README.md.
   - Edit the `## Environmental gates` section.
   - Add a CHANGELOG entry.
   - Renumber or reorder any existing dispatch-array entries in BehavioralChecks.php.
   - Touch PRODUCTION_MANIFEST.php — harness files are excluded and Check I does not examine them.
   - Add any new `use` imports beyond what already exists at the top of BehavioralChecks.php. Every class referenced in the PD-PG cases (`PostgresTenantPartitionedStorage`, `PostgresSentinelAuditStorage`, `PersistedBoundaryAuditWriter`, `PersistedSentinelBoundaryAuditWriter`, `PersistedEnvelopeLander`, `ProductionComposition`, `ProductionPipelineConfig`, `TenantScope`, `BoundaryAuditRecord`, `BoundaryAuditVocabulary`, `StorageFailed`, `DateTimeImmutable`) is already imported. Confirm each with a grep before writing the case; if any is genuinely absent from the import block, add only the missing import and call it out in the summary.
   - Use `OkayPdo` or `PD_FailingPdo` in any PD-PG case body.
   - Modify `frPgFreshPdo()` — it is the template; `pdPgFreshPdo()` is a NEW separate private method with an identical body.
   - Share state between cases via instance variables — each case is self-contained.

3. Hard constraints during the edit:

   - Do NOT modify any production v1 source file under /v1/Contract/, /v1/Ingress/, /v1/Audit/, /v1/Handoff/, /v1/Landing/, /v1/Pipeline/, /v1/Adapter/, /v1/Composition/, or /v1/EntryPoint/.
   - Do NOT modify PRODUCTION_MANIFEST.php.
   - Do NOT modify composer.json or the autoloader.
   - Do NOT touch any pilot path (/src/, /modules/, /core/, /templates/, /public/, /migrations/ (excluding /migrations/saas/), /bin/, /config/).
   - Do NOT create any new file. Exactly two files: /v1/Verify/BehavioralChecks.php and /v1/Verify/README.md.
   - Do NOT modify any file outside /v1/Verify/.
   - Do NOT use the shared `pgConnect()` cache in any PD-PG case — always call `pdPgFreshPdo()`.
   - Env-skip contract: when `V1_VERIFY_PG_DSN` is absent, `pdPgFreshPdo()` returns null, each case returns `[]` immediately, and the verify suite exits 0. This must hold.

4. Verify after the edit:

   - `php /var/www/access-portal-dev/v1/Verify/all.php` exits 0 and ends with `v1 verify: ALL OK`. Capture full output.
   - `grep -cE '\bcasePDPG[0-9]\b' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php` returns `4` (four new case method definitions).
   - `grep -c 'pdPgFreshPdo' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php` returns `>= 5` (one definition + one opening call per case + cleanup calls).
   - `grep -n "'casePD5'\|'casePDPG1'\|'casePDPG2'\|'casePDPG3'\|'casePDPG4'\|'caseLE1'" /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php` — confirm all six entries appear in this order in the dispatch array.
   - `grep -c 'PD-PG' /var/www/access-portal-dev/v1/Verify/README.md` returns `>= 1`.
   - `grep -A2 "^\- \`PD\`" /var/www/access-portal-dev/v1/Verify/README.md` — confirm the line immediately following the `PD` bullet is the new `PD-PG` bullet.
   - Confirm /v1/Verify/README.md is valid UTF-8, has no trailing whitespace runs, and all existing sections are present and intact.
   - Confirm frPgFreshPdo() is unchanged (line count and body match pre-flight state).
   - If `all.php` is NOT green OR any dispatch registration is missing, STOP and surface immediately.

OUTPUT
- The path to the summary file at ai-workflow/executor/summaries/step-116-pd-pg-cases.md
- The verify suite result (one line)
- The path to the updated WHERE_I_AM.md
- Nothing else.

RULES
- Pilot is untouched. Changed paths at the end: exactly /v1/Verify/BehavioralChecks.php and /v1/Verify/README.md.
- Charter wins over convenience. The PD-PG cases prove the §15 deferred property under real Postgres. Session-kill and dropped-table are chosen for portability; privilege revocation is not used. The fail-closed posture (docs/security-charter.md §5) is the point — each case asserts StorageFailed surfaces cleanly and is isolated to one boundary.
- Code + doc surgical. Two files, four new case methods, one new private helper, one new README bullet, four new dispatch entries. Nothing else.
- Pattern fidelity: each casePDPG method mirrors the FR-PG case structure exactly (inline `finally` for cleanup, fresh PDO for test, second fresh PDO for cleanup, `return []` on null). `pdPgFreshPdo()` must mirror `frPgFreshPdo()` body exactly. The README bullet mirrors the SA-PG bullet pattern.
- Stop after the verification block. Wait for the Verifier.

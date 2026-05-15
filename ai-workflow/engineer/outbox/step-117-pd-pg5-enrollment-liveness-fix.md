SESSION: Post-V1 Hardening — Step 117 — Fix casePDPG5 enrollment-liveness assertion

CONTEXT
- This is a targeted correction to Step 116 shipped code. V1 foundation is closed (docs/V1_COMPLETE.md; docs/ARCHITECTURE_CHECKPOINT.md Section 9). The post-v1 hardening workstream is active; this is a single-block surgical fix within it.
- Step 116 (v2) shipped `casePDPG5` in `/v1/Verify/BehavioralChecks.php`. The enrollment-liveness block at lines 8441–8466 builds a `PersistedEnrollmentBindingStore` with `[]` empty bindings, calls `resolveForAgent('agent-pd-pg5')`, and expects `EnrollmentBindingNotFound`. Under live Postgres, `build()` already seeded `agent-pd-pg5` into the substrate via the real `$enrollmentPdo`; the fresh store queries the same live PDO, finds the seeded record, and returns the binding rather than throwing — causing a false failure. The env-skip path (no `V1_VERIFY_PG_DSN`) is unaffected; the verify suite is currently green.
- The correct fix inverts the assertion: pass `[$binding]` and `[$tenantScope]` to the fresh store so `resolveForAgent` finds the seeded record and returns it. A successful return is the liveness proof. `StorageFailed` catch means the enrollment PDO is dead (failure). `EnrollmentBindingNotFound` catch means the seeded data is unexpectedly absent (also a failure). `Throwable` catch covers unexpected errors.
- The pattern reference is the sentinel-liveness block immediately below (lines 8468–8484): `readAll()` on a fresh sentinel substrate; success is the liveness proof; `StorageFailed` is the failure indicator. The enrollment-liveness block must match that shape.
- Pilot is untouched. Files in /src/, /modules/, /core/, /templates/, /public/, /migrations/ (excluding /migrations/saas/), /bin/, /config/ MUST NOT be touched, imported from, or referenced.

THIS STEP: Replace the enrollment-liveness block inside `casePDPG5` (lines 8441–8466 of `/v1/Verify/BehavioralChecks.php`) with a corrected block that passes `[$binding]` and `[$tenantScope]` to the fresh store, treats a successful `resolveForAgent` return as the liveness proof, and catches `StorageFailed` and `EnrollmentBindingNotFound` as failure indicators. Update the inline case comment to describe the corrected logic. No other method, dispatch entry, helper, README entry, or production source file is touched. Done means `php v1/Verify/all.php` exits 0 and ends with `v1 verify: ALL OK`. Code-only surgical (one file, one block).

DO EXACTLY THIS, AND STOP:

1. Pre-flight (read-only). Capture verbatim:

   a) `grep -n 'PD-PG5: expected EnrollmentBindingNotFound from fresh-store lookup with empty bindings' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Must return exactly one match at line 8451. If absent or at a different line, STOP and surface — the block may have shifted since this prompt was written; do not proceed without knowing the exact current line.

   b) `sed -n '8441,8466p' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Capture the full verbatim text of the current enrollment-liveness block. Confirm it opens at line 8441 with the comment `// Confirm enrollment PDO remains alive` and closes at line 8466 with the brace of the outermost catch. If the block boundaries differ materially from lines 8441–8466, STOP and surface.

   c) `sed -n '8358,8395p' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Confirm `$binding` (the `EnrollmentBinding` for `'agent-pd-pg5'`) and `$tenantScope` (the `TenantScope`) are assigned before line 8441 within the same `try` block. If either variable is absent from this range, STOP and surface — the replacement block references both.

   d) `grep -n 'use.*EnrollmentBindingNotFound' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Must return exactly one match (line 44). `EnrollmentBindingNotFound` must already be imported. If absent, STOP and surface — do not add a new `use` statement.

   e) `php /var/www/access-portal-dev/v1/Verify/all.php`
      Capture exit code and last line. Must exit 0 and end with `v1 verify: ALL OK`. If not green, STOP and surface before any edit.

   f) `grep -cE 'casePDPG[1-4]\b' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`
      Confirm `casePDPG1`–`casePDPG4` are present (expect 8 matches: 4 dispatch + 4 method definitions). These must NOT be touched. If absent, STOP and surface.

2. Modification. Edit ONLY `/var/www/access-portal-dev/v1/Verify/BehavioralChecks.php`.

   Locate the enrollment-liveness block identified in pre-flight 1b (lines 8441–8466, exact boundaries confirmed by pre-flight). Replace the entire block — from the opening `// Confirm enrollment PDO remains alive` comment through the closing brace of the final `catch (Throwable $e)` block — with the following replacement block verbatim:

   ```php
            // Enrollment PDO liveness check: resolveForAgent must succeed
            // and return the seeded binding. If the enrollment PDO is still
            // alive, the seeded data for 'agent-pd-pg5' is present in the
            // substrate and the lookup succeeds. StorageFailed means the
            // enrollment PDO is unexpectedly dead.
            try {
                $freshEnrollmentSubstrate = new PostgresTenantPartitionedStorage($enrollmentPdo);
                $freshEnrollmentStore     = new PersistedEnrollmentBindingStore(
                    $freshEnrollmentSubstrate,
                    [$tenantScope],
                    [$binding],
                );
                $freshEnrollmentStore->resolveForAgent('agent-pd-pg5');
                // Binding returned — enrollment PDO is alive. No failure entry.
            } catch (EnrollmentBindingNotFound $e) {
                $failures[] = sprintf(
                    "PD-PG5: enrollment liveness check got EnrollmentBindingNotFound — seeded binding unexpectedly absent: '%s'.",
                    $e->getMessage(),
                );
            } catch (StorageFailed $e) {
                $failures[] = sprintf(
                    "PD-PG5: enrollment PDO unexpectedly affected: '%s'.",
                    $e->getMessage(),
                );
            } catch (Throwable $e) {
                $failures[] = sprintf(
                    'PD-PG5: enrollment liveness check threw unexpectedly: %s (%s).',
                    get_class($e), $e->getMessage(),
                );
            }
   ```

   The replacement block:
   - Passes `[$binding]` (the `EnrollmentBinding` for `'agent-pd-pg5'` already in scope) and `[$tenantScope]` to `PersistedEnrollmentBindingStore`, replacing the empty `[]` bindings list.
   - Treats a successful `resolveForAgent` return (no exception) as the liveness proof — no `$failures[]` entry on success.
   - Catches `EnrollmentBindingNotFound` as a failure (data unexpectedly absent).
   - Catches `StorageFailed` as a failure (enrollment PDO is dead), preserving the existing failure message format.
   - Catches `Throwable` for unexpected errors, preserving the existing failure message format.
   - Matches the indentation level of the block it replaces (three levels: class → method → try body).

   The sentinel-liveness block immediately below (lines 8468–8484) must NOT be touched. The `$sawFailure` block above (ending at line 8439) must NOT be touched. The `finally` block (beginning at line 8485) must NOT be touched.

   Do NOT:
   - Add any new `use` statement, class import, or variable declaration outside the replaced block.
   - Touch `casePDPG1`, `casePDPG2`, `casePDPG3`, `casePDPG4`, or any other case method.
   - Change the dispatch list.
   - Change the `pdPgFreshPdo()` helper.
   - Change the sentinel-liveness block.
   - Change the `$sawFailure` assertion block or the `$unexpectedEscape` block.
   - Change the `finally` cleanup block.
   - Touch `/v1/Verify/README.md`.
   - Add a CHANGELOG entry.
   - Modify any production v1 source file.

3. Hard constraints during the edit:

   - Do NOT modify any production v1 source file under /v1/Contract/, /v1/Ingress/, /v1/Audit/, /v1/Handoff/, /v1/Landing/, /v1/Pipeline/, /v1/Adapter/, /v1/Composition/, or /v1/EntryPoint/.
   - Do NOT modify /v1/Verify/PRODUCTION_MANIFEST.php.
   - Do NOT touch any pilot path: /src/, /modules/, /core/, /templates/, /public/, /migrations/ (excluding /migrations/saas/), /bin/, /config/.
   - Do NOT create a new file. The only file touched is /v1/Verify/BehavioralChecks.php.
   - Do NOT add any new `use` statement to BehavioralChecks.php. `EnrollmentBindingNotFound`, `PostgresTenantPartitionedStorage`, `PersistedEnrollmentBindingStore`, `StorageFailed`, and `Throwable` are all already imported (pre-flight 1d confirms `EnrollmentBindingNotFound`). If any required class is not already imported, STOP and surface.
   - The edit is confined to the enrollment-liveness block inside `casePDPG5` (pre-flight 1b boundaries). One block, one case method, one file.
   - Do NOT touch /v1/Verify/README.md — the README description of PD-PG5 does not specify the enrollment-liveness assertion mechanism at the level of detail requiring an update.

4. Verify after the edit:

   - `php /var/www/access-portal-dev/v1/Verify/all.php` exits 0 and ends with `v1 verify: ALL OK`.
   - `grep -c 'PD-PG5: expected EnrollmentBindingNotFound from fresh-store lookup with empty bindings' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php` returns 0. The old false-failure string must be gone.
   - `grep -c 'enrollment liveness check got EnrollmentBindingNotFound' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php` returns 1. The new failure message for absent binding must be present.
   - `grep -c "PersistedEnrollmentBindingStore(" /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php` returns at least 1 (the replacement block contains the corrected constructor call with `[$binding]`).
   - `grep -cE 'casePDPG[0-9]' /var/www/access-portal-dev/v1/Verify/BehavioralChecks.php` returns 10 (five dispatch entries + five method definitions unchanged from Step 116).
   - `php /var/www/access-portal-dev/v1/Composition/smoke.php` exits 0.
   - `php /var/www/access-portal-dev/v1/Composition/smoke_split.php` exits 0.
   - `php /var/www/access-portal-dev/v1/Composition/smoke_full.php` exits 0.
   - `php /var/www/access-portal-dev/v1/Composition/smoke_postgres.php` exits 0 (run or env-skip).
   - `php /var/www/access-portal-dev/v1/Composition/smoke_sentinel.php` exits 0 (run or env-skip).
   - Confirm BehavioralChecks.php is valid UTF-8 and has no trailing whitespace runs introduced by the edit.
   - If `all.php` is NOT green OR any smoke regresses, STOP and surface immediately — do not attempt to fix production source.

OUTPUT
- The path to the summary file at ai-workflow/executor/summaries/step-117-pd-pg5-enrollment-liveness-fix.md
- The verify suite result (one line)
- The path to the updated WHERE_I_AM.md
- Nothing else.

RULES
- Pilot is untouched. Changed paths at the end: exactly /v1/Verify/BehavioralChecks.php.
- Charter wins over convenience. INVARIANTS.md §15 requires that PD-series cases prove four-PDO failure-domain isolation correctly. A false-failing liveness check does not satisfy the invariant; the fix brings casePDPG5 into correct alignment with that requirement.
- Code-only surgical. One file (BehavioralChecks.php), one block (enrollment-liveness inside casePDPG5). No README change. No production source change.
- Pattern fidelity: the replacement block must structurally mirror the sentinel-liveness block immediately below it (lines 8468–8484) — success is the liveness proof, StorageFailed is the failure indicator, Throwable catches the unexpected.
- Stop after the verification block. Wait for the Verifier.

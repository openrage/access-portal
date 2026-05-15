# Step 117 — Fix casePDPG5 enrollment-liveness assertion

**Date:** 2026-05-15
**Directive source:** ai-workflow/engineer/outbox/step-117-pd-pg5-enrollment-liveness-fix.md

## What Changed
- v1/Verify/BehavioralChecks.php: Inverted the enrollment-liveness assertion inside `casePDPG5` (lines 8441–8466). The fresh `PersistedEnrollmentBindingStore` is now seeded with `[$tenantScope]` and `[$binding]` instead of empty bindings; a successful `resolveForAgent('agent-pd-pg5')` return is now treated as the liveness proof. `EnrollmentBindingNotFound` is now a failure (seeded data unexpectedly absent); `StorageFailed` and `Throwable` continue to be failure indicators. The inline comment was rewritten to describe the corrected logic. The block now structurally mirrors the sentinel-liveness block immediately below it.

## Verification
- `php v1/Verify/all.php`: exit 0, last line `v1 verify: ALL OK`.
- `php v1/Composition/smoke.php`: exit 0, `v1 smoke: OK`.
- `php v1/Composition/smoke_split.php`: exit 0, `v1 smoke (split audit): OK`.
- `php v1/Composition/smoke_full.php`: exit 0, `v1 smoke (fully persisted): OK`.
- `php v1/Composition/smoke_postgres.php`: exit 0, env-skip (`V1_VERIFY_PG_DSN not set`).
- `php v1/Composition/smoke_sentinel.php`: exit 0, env-skip (`V1_SENTINEL_SMOKE_DSN not set`).
- `grep -c 'PD-PG5: expected EnrollmentBindingNotFound from fresh-store lookup with empty bindings' v1/Verify/BehavioralChecks.php`: 0 (old false-failure string gone).
- `grep -c 'enrollment liveness check got EnrollmentBindingNotFound' v1/Verify/BehavioralChecks.php`: 1 (new failure message present).
- `grep -c 'PersistedEnrollmentBindingStore(' v1/Verify/BehavioralChecks.php`: 13.
- `grep -cE 'casePDPG[0-9]' v1/Verify/BehavioralChecks.php`: 10 (5 dispatch + 5 method definitions unchanged).
- File reports as UTF-8; no trailing-whitespace runs introduced by the edit.

## Notes for Verifier
- Pre-flight 1a confirmed the false-failure string at line 8451 exactly as specified.
- Pre-flight 1c confirmed `$binding` (line 8383) and `$tenantScope` (line 8381) are both assigned earlier in the same `try` block before the replaced section, so both references resolve.
- Pre-flight 1d confirmed `EnrollmentBindingNotFound` was already imported at line 44 — no new `use` statement added.
- Pre-flight 1f confirmed `casePDPG1`–`casePDPG4` are present (8 matches) and untouched.
- No production v1 source file was modified. No README change. No CHANGELOG entry. Only file touched: `/v1/Verify/BehavioralChecks.php`.
- Replacement block matches the indentation level (three levels) of the block it replaced and structurally mirrors the sentinel-liveness block at lines 8468–8484 directly below.
- The env-skip path (no `V1_VERIFY_PG_DSN`) remains the verify-suite execution path; the live-Postgres path now correctly treats the seeded binding's presence as the liveness proof under real Postgres.

## Next
Awaiting Verifier.

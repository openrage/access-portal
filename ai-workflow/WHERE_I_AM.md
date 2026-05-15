# Where I Am

**Last completed step:** Step 117 — Fix casePDPG5 enrollment-liveness assertion
**Date completed:** 2026-05-15
**Next planned step:** Awaiting Verifier on Step 117.

## State
- V1 foundation closed (see docs/V1_COMPLETE.md, docs/ARCHITECTURE_CHECKPOINT.md §9). Post-v1 hardening workstream is active.
- Step 117 is a single-block surgical fix inside `casePDPG5` in `/v1/Verify/BehavioralChecks.php`. The Step 116 enrollment-liveness block had inverted polarity: it built a fresh `PersistedEnrollmentBindingStore` with empty bindings and expected `EnrollmentBindingNotFound`, but under live Postgres the seeded `agent-pd-pg5` row in the substrate would be found and the call would return the binding rather than throw — a false failure. The fix passes `[$tenantScope]` and `[$binding]` to the fresh store and treats a successful `resolveForAgent` return as the liveness proof, with `EnrollmentBindingNotFound`, `StorageFailed`, and `Throwable` all as failure indicators. The block now structurally mirrors the sentinel-liveness block directly below it.
- Verify suite green: `php v1/Verify/all.php` exits 0 with `v1 verify: ALL OK`. All five composition smokes (smoke, smoke_split, smoke_full, smoke_postgres, smoke_sentinel) exit 0; smoke_postgres and smoke_sentinel env-skip without a configured DSN.
- Step 116 (v2) shipped casePDPG5 itself; verifier verdict on that step is still owed.
- Steps 114 and 115 (Audit / Storage README expansion) verifier verdicts also still pending.

## Open Decisions / Parked Items
- Decision document from prior Step 114 attempt at ai-workflow/executor/outbox/decision-step-114-audit-readme.md (historical).
- Decision document from prior Step 116 v1 attempt at ai-workflow/executor/outbox/decision-step-116-pd-pg3-pg4-substrate-mismatch.md (historical; Step 116 v2 superseded it).
- No new deferred items introduced by Step 117.

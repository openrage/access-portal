# Strategist Directive — Step 117 — Fix casePDPG5 enrollment-liveness assertion

## Workstream
Post-v1 hardening — targeted correction to Step 116 shipped code.

## Goal

Correct the enrollment-liveness assertion in `casePDPG5` inside
`/v1/Verify/BehavioralChecks.php`. The current assertion builds a fresh
`PersistedEnrollmentBindingStore` with an empty bindings list, then calls
`resolveForAgent('agent-pd-pg5')` and expects `EnrollmentBindingNotFound`.
This will false-fail under live Postgres because the production composition's
`build()` seeded the `agent-pd-pg5` binding into the enrollment substrate
during construction; the fresh store's `resolveForAgent` call will find
that record via `storage->get()` on the still-live `$enrollmentPdo` and
return the binding rather than throwing.

The fix: invert the assertion so that successfully resolving the binding
proves liveness. If the enrollment PDO is alive, `resolveForAgent('agent-pd-pg5')`
will find the seeded record and return it — that is the liveness proof.
If the PDO is dead, a `StorageFailed('storage_substrate_failure')` escapes
— that is the failure indicator. `EnrollmentBindingNotFound` would mean the
data is unexpectedly absent and should be treated as an unexpected error.

At the conclusion of this step, `php v1/Verify/all.php` must exit 0 both
with and without `V1_VERIFY_PG_DSN` set. The change is surgical: only the
enrollment-liveness block inside `casePDPG5` and its inline case comment
are touched. No other case method, dispatch list, helper, README entry, or
production source file changes.

## Applicable Charters and Invariants

- `/v1/INVARIANTS.md §15` (lines 331–340): The PD-series harness cases must
  prove four-PDO failure-domain isolation correctly. An assertion that
  false-fails is not a passing proof; the invariant is not satisfied by a
  case that cannot run correctly against the substrate it targets.
- `docs/v1-foundation-scope.md §3`: Invariant 15 closure remains the goal;
  the fix brings casePDPG5 into correct alignment with that goal.
- `docs/security-charter.md §5`: Fail-closed posture applies. A false-failing
  liveness check defeats the purpose of the case and undermines the
  fail-closed proof.
- `/v1/Verify/README.md` (environmental-gates section): Env-skip discipline
  unchanged; this fix has no gate-logic effect.

## Out-of-Scope Charters

- `docs/governance-model.md`: Not relevant. No identity or HR logic.
- `docs/connector-agent-charter.md`: Not relevant. No transport.
- `docs/auth-charter.md` / `docs/auth-mechanisms.md`: Not relevant.
- `docs/saas-readiness-charter.md`: Not relevant.
- `docs/usage-awareness-charter.md`: Not relevant.
- `docs/multi-tenancy-foundation.md`: Not directly relevant; the fix does
  not change tenant-isolation logic, only a test assertion.
- `docs/product-boundaries.md`: Not relevant to harness correction.

## Premises (Engineer should encode as pre-flight)

1. **casePDPG5 is present and ships the enrollment-liveness block as
   described.** The block at approximately lines 8441–8466 of
   `/v1/Verify/BehavioralChecks.php` constructs a fresh
   `PersistedEnrollmentBindingStore` with `[]` empty bindings against
   `$enrollmentPdo` and calls `resolveForAgent('agent-pd-pg5')`, expecting
   `EnrollmentBindingNotFound`. The failure string is:
   `'PD-PG5: expected EnrollmentBindingNotFound from fresh-store lookup with empty bindings.'`
   Engineer should verify this string is present before editing.

2. **The seeded binding exists at runtime.** `casePDPG5`'s composition is
   built with `new EnrollmentBinding('agent-pd-pg5', $tenantScope, ...)` and
   `[$binding]` passed to `ProductionPipelineConfig`. The `build()` call seeds
   this into the enrollment substrate. `resolveForAgent('agent-pd-pg5')` on
   the same PDO will find it. This is the premise for why the old assertion
   false-fails and why the new assertion (expects the binding to be found)
   will succeed.

3. **`PersistedEnrollmentBindingStore::resolveForAgent` queries the substrate
   directly.** It iterates `$this->authorizedTenants` and calls
   `storage->get($candidate, 'enrollment:' . $agentIdentity)`. There is no
   in-memory cache. Confirmed by reading the adapter source at
   `/v1/Adapter/Enrollment/PersistedEnrollmentBindingStore.php` lines 110–155.

4. **Verify suite is currently green.** The env-skip path is unaffected by
   this bug; the false-failure only manifests when `V1_VERIFY_PG_DSN` is set.
   `php v1/Verify/all.php` exits 0 in env-skip mode. Confirmed by the
   step-116 verifier verdict.

5. **No other case methods are affected.** Finding 3 is specific to
   `casePDPG5`'s enrollment-liveness block. `casePDPG1`–`casePDPG4` have
   no enrollment-liveness assertion. Engineer should confirm this before
   editing.

## Constraints

- Tier: Tier 1
- Surgical scope: 1 file — `/v1/Verify/BehavioralChecks.php`
  (enrollment-liveness block inside `casePDPG5` only, approximately 20–25
  lines replaced)
- Code-only surgical (no README change; the README description of PD-PG5
  does not describe the enrollment-liveness assertion mechanism at the
  level of detail that requires updating)
- Verify suite stays green throughout: yes — both with and without
  `V1_VERIFY_PG_DSN`
- Standing constraints from CLAUDE.md apply: pilot untouched, v1 production
  source (contracts, pipeline, adapters, composition) untouched,
  PRODUCTION_MANIFEST.php not modified
- Do NOT touch the failure-injection logic (the `pg_terminate_backend` calls
  on audit and landing PDOs), the `$sawFailure` block, or the sentinel-
  liveness block
- Do NOT change the dispatch list, the `pdPgFreshPdo()` helper, or any
  other case method
- Do NOT change `/v1/Verify/README.md` — the README PD-PG description does
  not specify the enrollment-liveness assertion mechanism
- Do NOT add a CHANGELOG entry or modify any production v1 source file

## The Required Fix

The enrollment-liveness block (lines ~8441–8466) currently:

```php
$freshEnrollmentSubstrate = new PostgresTenantPartitionedStorage($enrollmentPdo);
$freshEnrollmentStore     = new PersistedEnrollmentBindingStore(
    $freshEnrollmentSubstrate,
    [$tenantScope],
    [],                   // ← empty bindings: WRONG — seeded data is on the PDO
);
$freshEnrollmentStore->resolveForAgent('agent-pd-pg5');
$failures[] = 'PD-PG5: expected EnrollmentBindingNotFound from fresh-store lookup with empty bindings.';
// ... catches EnrollmentBindingNotFound as expected ...
```

The fix replaces the empty-bindings approach with a seeded-data lookup:
- The fresh store should include `[$binding]` and `[$tenantScope]` (same
  values used at composition time), so `resolveForAgent` finds the binding.
- The success path (binding returned) is the liveness proof — no failure
  entry added.
- `StorageFailed` catch means the PDO is dead — that is the failure case.
- `EnrollmentBindingNotFound` catch means data is unexpectedly absent —
  that is also a failure case.

The inline comment must accurately describe the updated logic: "Enrollment
PDO liveness check: resolveForAgent must succeed and return the seeded
binding. If the enrollment PDO is still alive, the seeded data for
'agent-pd-pg5' is present in the substrate and the lookup succeeds.
StorageFailed means the enrollment PDO is unexpectedly dead."

The Engineer should render the exact replacement block. The intent is clear;
the implementation detail (catching `EnrollmentBindingNotFound` as a failure,
catching `Throwable` as unexpected) follows the established pattern of other
liveness-check catch blocks already present in `casePDPG5`.

## Risks and Tradeoffs

- **Minimal risk.** This is a single-block replacement inside one case
  method. The change does not affect the dispatch list, other case methods,
  the env-skip path, or any production source. The false-failure only
  manifests under live Postgres; the env-skip path (which is the only path
  tested in CI without a DSN) is unaffected.

- **Empty-bindings approach alternative.** One alternative is to keep
  the empty-bindings approach but use `authorizedTenants = []` as well,
  so `resolveForAgent` never queries the substrate and always throws
  `EnrollmentBindingNotFound` without touching the PDO at all. This would
  also not false-fail, but it would not actually prove PDO liveness — a
  dead PDO would produce the same result. That defeats the purpose of the
  liveness check entirely. The correct fix uses the seeded binding.

- **No executor summary for step 116.** The verifier noted Finding 1:
  the step-116 executor summary is missing. This step-117 directive does
  not attempt to retroactively create it. The missing summary is a
  workflow-integrity gap noted in the verifier record; it does not affect
  the correctness analysis here.

## Pattern References

This correction follows the same "liveness check expects success, not
`NotFound`" pattern visible in the sentinel-liveness block of `casePDPG5`
itself (lines ~8471–8483): `readAll()` is called on the fresh sentinel
substrate; success is the liveness proof; `StorageFailed` is the failure
indicator. The enrollment-liveness block should match that pattern shape.

Novel only in the specific assertion inversion. No new pattern introduced.

## Open Decisions

No open decisions. The fix is fully determined: replace empty-bindings
with seeded-bindings in the enrollment-liveness assertion so that a
successful resolve proves PDO liveness. Directive is complete.

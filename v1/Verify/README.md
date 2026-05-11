# v1 Verify Suite

The verify suite proves v1 holds its structural and behavioral invariants without depending on transport, storage, or any deferred-interface implementation.

## Suites

- **Structural** (`StructuralChecks.php`) — reflection + source scan. Verifies file-and-symbol invariants drawn from `v1-foundation-scope.md` §3 and `/v1/INVARIANTS.md`: no pilot references; `Throughline\V1\` namespace prefix; Agent literal singularity; `BoundaryAuditVocabulary` closed and coherent with the inventory docs; audit emission sites use vocabulary constants; throw sites carry non-empty reason codes; no source-system writeback shape; `V1Pipeline::process()` is straight-line.
- **Behavioral** (`BehavioralChecks.php`) — in-file doubles drive the existing `IngressVerifier`, `HandoffReceiver`, `LandingCoordinator`, and `V1Pipeline` through their fail-closed and accepted paths. Each case asserts both the exception class + reason code AND the contents of every audit record emitted.

## Commands

- `php v1/Verify/run.php`        — structural only.  Exit `0` = green; exit `1` = structural failures.
- `php v1/Verify/behavioral.php` — behavioral only. Exit `0` = green; exit `1` = behavioral failures.
- `php v1/Verify/all.php`        — both, CI-style.  Exit `0` = both green; exit `1` = any failure; exit `2` = environmental failure (no autoloader, non-CLI SAPI).

The suite exercises no transport, performs no I/O outside reflection and reading files under `/v1/`, and never mutates production state.

## Interpreting failures

If `all.php` reports any `FAIL:` line, the v1 surface is in real drift. Do NOT edit production source under `/v1/contract/`, `/v1/Ingress/`, `/v1/Audit/`, `/v1/Handoff/`, `/v1/Landing/`, or `/v1/Pipeline/` to silence the harness — surface to the Strategist for triage.

## Doubles

The behavioral suite's in-test-only doubles for `EnrollmentBindingStore`, `BoundaryAuditWriter`, `HandoffIntegrityBinder`, `HandoffIntegrityVerifier`, and `EnvelopeLander` live ONLY inside `BehavioralChecks.php`. They are not implementations of the deferred contracts and must not be referenced from anywhere else in the codebase.

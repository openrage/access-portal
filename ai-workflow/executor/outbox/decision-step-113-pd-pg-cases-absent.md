# Decision Needed: Step 113 PD-PG-series cases are not present in the harness

**Step:** 113
**Halted at:** 2026-05-14T00:00:00Z (pre-flight gate)

## Problem

The Step 113 directive instructs the Executor to refresh `/v1/Verify/README.md`
and `/v1/INVARIANTS.md` to acknowledge a newly-landed PD-PG-series (live-Postgres
four-PDO failure-domain isolation cases) and to remove "live-Postgres PD
coverage" from the deferred list.

Pre-flight step 1(c) of the directive states verbatim:

> Confirm the PD-PG prefix exists in the harness:
> `grep -cE '\bPD-?PG[0-9]\b' v1/Verify/BehavioralChecks.php`
> Should return >= 4. If 0, STOP and surface — documentation refresh is
> downstream of cases being present.

The grep returns **0**. A broader case-insensitive search (`grep -niE 'pd[-_]?pg'`)
against `/v1/Verify/BehavioralChecks.php` also returns zero matches. The PD-series
itself (PD1–PD5) is present and is documented exactly as Step 110 left it — but
no PD-PG case has been added to the harness.

A baseline sanity confirms the in-file PD-series exists (lines 7715, 7753, 7766,
7776, 7799, 7817, 7863 in `BehavioralChecks.php`); only the live-Postgres
counterparts are missing.

This is the exact "documentation refresh is downstream of cases being present"
condition the directive defines as a STOP-and-surface trigger. The reviewer-facing
README and the invariant catalog cannot truthfully cite a PD-PG-series that does
not exist on disk; doing so would invent fact.

I have NOT run `php v1/Verify/all.php` yet — the pre-flight gate halts before
that step, and running it would not change the answer.

## Options

1. **Halt and wait for the cases to land (recommended).**
   The PD-PG implementation step must run first. Once `BehavioralChecks.php`
   contains the PD-PG cases (and `php v1/Verify/all.php` is green with them),
   this documentation step can be re-issued unchanged. Tradeoff: this is a
   simple ordering issue; the cost is a round-trip to the Engineer/Strategist
   layer.

2. **Document the cases anyway (NOT recommended).**
   Edit the two markdown files to assert PD-PG exists when it does not.
   Tradeoff: violates the directive's explicit STOP condition, violates the
   standing constraint "Document only what is on disk today," and creates
   reviewer-facing prose that the harness contradicts. Future Check I drift
   would not catch this because the manifest does not enumerate harness case
   prefixes.

3. **Reduce the directive's scope to remove only the deferred-list line, leaving the catalog and invariant pointer list untouched (NOT recommended).**
   The deferral text the directive proposes to remove ("live-Postgres
   counterparts via real connection-failure mechanisms remain deferred" — last
   sentence of Invariant 15 at `/v1/INVARIANTS.md:340`, and the parallel
   sentence at `/v1/INVARIANTS.md:422`) is still true today. Removing it now
   would not match disk reality. Tradeoff: same fail-mode as Option 2 in a
   smaller form; still describes a graduated property as graduated when it has
   not actually graduated.

## Recommendation

**Option 1.** Halt this step and surface to the Strategist/Engineer layer. The
ordering is straightforward: the PD-PG-series implementation step must precede
this documentation-refresh step. Once PD-PG cases land in `BehavioralChecks.php`
and `php v1/Verify/all.php` is green, the Step 113 directive can be re-issued
unchanged and the Executor can apply it cleanly.

## What I Need

Confirmation from the Strategist that:

(a) the PD-PG-series implementation step has not yet run (i.e. the directive's
    premise — "the PD-PG-series has landed" — is the issue, not a missed
    pre-flight check on my part), and

(b) Step 113 should be re-issued after the implementation step lands.

If instead the PD-PG-series was implemented under a different prefix (e.g.
`PG-PD`, `PDP`, `PDLP`, or similar), surface that prefix so the Executor can
re-run pre-flight against the actual on-disk identifiers.

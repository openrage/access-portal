# SDC Contract Versioning Policy

**Status:** Authoritative for SaaS architecture.
**Applies to:** every artifact under `schemas/connector-contract/v<N>/` and
the corresponding spec in `docs/architecture/connector-contract-v<N>.md`.

## Semantic Versioning Rules

The contract follows SemVer (`MAJOR.MINOR.PATCH`):

- **MAJOR — breaking change.** Includes any of:
  - Removal or rename of an envelope or record field.
  - Type narrowing of an existing field (e.g., widening enums in a way
    that changes existing values' semantics).
  - Addition of a new required field.
  - Change to canonicalization rules (`payload_hash` input).
  - Change to identity-hashing algorithm, salt scope, or input
    canonicalization.
  - Change to field-stripping policy that removes a previously-emitted
    field category.
- **MINOR — backwards-compatible additions.**
  - New optional envelope or record field.
  - New value added to an enum (Gateway must continue to accept envelopes
    that omit it).
  - New `source_type` registered.
  - New attribute scalar type permitted within the existing scalar set.
- **PATCH — clarifications and doc fixes** that do not affect validation
  outcomes for any conforming envelope.

A new MAJOR version lives at `schemas/connector-contract/v<N+1>/` alongside
the prior version. **Published schemas are immutable.** Errata are issued
as PATCH bumps within the same MAJOR.

## Gateway Acceptance Policy

The SaaS Gateway accepts envelopes whose `schema_version` resolves to:

- **Current major (N):** fully accepted.
- **Previous major (N-1):** accepted in degraded mode. Records are
  upgraded server-side to the current contract via a versioned migration
  layer. The Gateway emits a `sdc.deprecated_version` metric tagged with
  `tenant_id` and `agent_id` per envelope.
- **Older than N-1:** rejected with HTTP 410 Gone and a remediation link
  pointing at the Tenant Console upgrade guidance.

`schema_version` strings outside the registry — including future-dated
versions the Gateway does not know — are rejected with HTTP 400.

The Gateway does NOT downgrade envelopes silently. Migration runs server-
side in well-defined steps; any field a migration cannot synthesize causes
the envelope to be quarantined and surfaced to the tenant admin.

## Deprecation Window

When MAJOR version `N+1` is released:

- `N` enters deprecation immediately on the `N+1` release date.
- `N` MUST remain accepted for a minimum of **90 days** after that date.
  The exact end-of-support date is published in the release notes and
  surfaced in the Tenant Console.
- During the deprecation window:
  - Gateway emits a per-tenant warning event whenever an Agent on `N`
    connects.
  - Tenant Console flags affected Agents under "Action Required".
  - Gateway responses include an RFC 8594 `Sunset` header on every
    envelope acknowledgement starting 14 days before EOL.
- After the window, `N` flips to rejected. `N+1`'s own N-1 (i.e., `N`) is
  no longer honored.

90 days is a floor, not a target. The Tenant-Success function may extend
the window for specific high-impact tenants; extensions are recorded in
the SaaS audit log and do not change the global EOL date for other
tenants.

## Agent Self-Reporting

Every envelope MUST set `schema_version` to the SDC version the Agent
emits, regardless of Agent build version. The Agent's own build version
is reported separately at handshake time on a Gateway endpoint outside
the SDC payload, and is recorded against `agent_id` in the SaaS Agent
inventory.

The Gateway treats a missing or malformed `schema_version` as a hard
rejection (HTTP 400). Agents MUST NOT default the field, and the Gateway
MUST NOT infer it from build version, transport headers, or prior
envelopes from the same Agent.

## Migration Path When an Agent Version Goes EOL

Timeline relative to `N` end-of-support date (T-0):

1. **T-90d** — `N+1` is released. The Agent autoupdater fetches the new
   build through the SaaS update channel. For air-gapped installs, the
   Tenant Console exposes a signed update bundle and a verification
   command.
2. **T-60d** — Tenant Console marks affected Agents "Action Required".
   Daily warning email to tenant admins begins. Gateway warning-event
   rate increases to per-envelope.
3. **T-14d** — Gateway responses include the `Sunset` header on every
   envelope acknowledgement. Tenant Console surfaces a countdown banner.
4. **T-0** — Gateway begins rejecting `N` envelopes with HTTP 410. The
   Agent enters local-buffer mode and persists envelopes to the on-prem
   spool until upgraded.
5. **Post-EOL upgrade** — Once the Agent is upgraded to a build emitting
   `N+1`:
   - Buffered envelopes are re-canonicalized to `N+1` and replayed.
   - Records the migration cannot safely re-canonicalize are dropped,
     logged to the on-prem audit log with reason codes, and surfaced to
     the tenant admin via the Tenant Console.
   - No envelope is silently downgraded. No envelope is silently dropped.

If the Agent cannot be upgraded by T-0 (e.g., change-control freeze), the
tenant admin requests a per-tenant extension through the Tenant Console.
Extensions cap at 30 days and require a documented upgrade plan.

# Operational Runbook — New SaaS Architecture

**Status:** Authoritative for SaaS architecture.
**Audience:** SRE / on-call engineers operating the multi-tenant
deployment.
**Companion:** [`threat-model.md`](threat-model.md),
[`tenant-isolation.md`](tenant-isolation.md).

This runbook is where you go at 02:00. Every procedure below is
intended to be followed step-by-step without re-deriving design intent.

## Log Prefix Dictionary

Greppable log prefixes for SaaS-architecture components. Every prefix
includes the literal `===` markers so they survive log-aggregation
flattening:

| Prefix          | Where emitted                                                             | Notes                                           |
| --------------- | ------------------------------------------------------------------------- | ----------------------------------------------- |
| `=== INGRESS`   | `src/Ingress/*` (controller, authenticator, validator, decryptor, worker) | Never contains payload contents.                |
| `=== AGENT`     | `agent/src/*` (scheduler, transport, console)                             | On-prem; ships with the Agent log file.         |
| `=== NORMALIZE` | `src/Connectors/Normalization/*`                                          | Tenant-scoped; counts and ids only.             |
| `=== ORG`       | `src/Org/*`                                                               | Cross-tenant audit events; per-fan-out summary. |

Pre-existing pilot prefixes (`[KCC-PORTAL]`, `=== EMAIL`,
`=== RECONCILIATION`, `=== LOA`, `=== ALERT`, `=== CONNECTOR`) remain
in service for the pilot codebase per `architecture.md`.

`grep -E '^(=== )?(INGRESS|AGENT|NORMALIZE|ORG)' app.log` to extract
all SaaS-architecture lines from a flat log file.

---

## Procedure 1 — Rotate a Tenant's KMS Key

**When:** Scheduled rotation (annual minimum), suspected key
compromise, or customer request.

**Pre-checks:**

- Confirm the new KMS key id and verify it is bound to the same
  tenant's `EncryptionContext`.
- Confirm a recent backup of `agent_registrations` for the tenant
  (the wrapped data key is stored there and will need to be
  re-issued).

**Steps:**

1. **Generate new tenant key in KMS.** Provider-specific. Capture the
   new `kms_key_id` and the new wrapping public key PEM.
2. **Update tenant binding (transactional).**
   ```sql
   BEGIN;
   UPDATE tenant_kms_bindings
       SET kms_key_id = '<NEW_KEY_ID>',
           wrapping_public_key_pem = '<NEW_WRAPPING_PEM>',
           updated_at = now()
       WHERE tenant_id = '<TENANT_ID>';
   COMMIT;
   ```
3. **Re-issue wrapped DEK for every active agent.** For each active
   row in `agent_registrations` for the tenant: generate a fresh
   wrapped DEK against the new key (`KmsAdapter::generateWrappedDataKey`),
   `UPDATE agent_registrations SET wrapped_data_key = ?, kms_key_id = ?,
   updated_at = now() WHERE id = ?`. Do this in batches of ≤ 100 with
   short transactions to avoid blocking ingest.
4. **Notify customer ITs to refresh Agent enrollment material.** The
   Agent receives the new wrapping public key on next handshake; if
   handshake design lazy-fetches, no Agent restart is required.
   Otherwise schedule a coordinated Agent restart.
5. **Verify ingest health.** Tail `=== INGRESS envelope.accepted` for
   the tenant for 30 minutes; confirm no `=== INGRESS decrypt.rejected`
   spikes for `tenant_key_mismatch`.
6. **Schedule old key destruction.** After 90 days of clean ingest,
   schedule the old KMS key for deletion per provider's destruction
   procedure.

**Rollback:** If step 5 fails, re-run step 2 with the old key id and
re-issue wrapped DEKs back to the old key. Customer Agents do not
need to do anything.

---

## Procedure 2 — Revoke an Agent

**When:** Customer reports a compromised Agent host, decommissioned
host, suspected cert theft, or prolonged inactivity beyond grace
period.

**Steps:**

1. **Mark the Agent revoked in the database.**
   ```sql
   UPDATE agent_registrations
       SET status = 'revoked',
           revoked_at = now(),
           revoked_reason = '<one-line operator note>'
       WHERE id = '<AGENT_REG_ID>';
   ```
   Effect: `AgentAuthenticator` returns
   `AgentAuthenticationException` with reason `revoked` on the next
   request from this Agent.
2. **Revoke the client cert at the issuing CA.** The CA generates a
   CRL entry (or OCSP "revoked" status). The load-balancer's mTLS
   verification picks this up on its next CRL refresh; until then
   the database flag is the load-bearing control.
3. **Verify rejection.** Tail `=== INGRESS auth.rejected` and confirm
   `reason=revoked` appears for the agent_id within 60 seconds of
   the next ingest attempt.
4. **Audit log entry.** Confirm an `audit_log` row was written
   (`actor=ingress.agent_admin`, `event=agent.revoked`, with
   `agent_id` and `reason`).
5. **If revocation is for compromise (not retirement):** rotate the
   tenant's KMS key (Procedure 1) — assume the on-prem Agent host
   may have leaked the wrapping public key, which is non-secret but
   re-issuing forces all wrapped DEKs to be regenerated, narrowing
   the blast radius.

---

## Procedure 3 — Investigate a Stuck Ingress Queue

**Symptom:** `ingress_queue` depth growing over time; `=== INGRESS
worker.processed` rate has dropped or stopped.

**Triage decision tree:**

1. **Are workers running?**
   - Check the worker process supervisor (systemd unit, pod count,
     etc.) for the configured worker count.
   - If zero workers: restart the worker pool. Investigate why the
     supervisor didn't restart them.
2. **Are workers blocked on the database?**
   - Check `pg_stat_activity` for queries from the `kcc_app` role
     held in `idle in transaction` state for > 60 seconds.
   - If found: terminate the offending session
     (`pg_terminate_backend(pid)`) and investigate the failing query
     in `=== INGRESS worker.process_failed` log lines.
3. **Are claims piling up?**
   - Query:
     ```sql
     SELECT status, count(*) FROM ingress_queue GROUP BY status;
     ```
   - If many `claimed` rows older than the visibility timeout
     (default 300 s): `IngressWorker::reapStuckClaims` should be
     re-queuing them every tick. Confirm reap log lines are present.
4. **Is one tenant or one agent backed up?**
   ```sql
   SELECT tenant_id, agent_id, count(*)
       FROM ingress_queue
       WHERE status = 'pending'
       GROUP BY tenant_id, agent_id
       ORDER BY count(*) DESC LIMIT 20;
   ```
   - If a single tenant: investigate that tenant's normalization
     logs (`=== NORMALIZE`) for repeated failures.
   - If a single agent: consider revoking it and asking the customer
     to re-enroll.
5. **Is the queue table itself bloated?**
   - `processed` and `failed` rows are not auto-archived in this
     iteration; if the table size impacts query plans, archive rows
     older than 7 days into a cold table per the customer's
     retention policy.

**Escalate when:** Queue depth exceeds 10× steady-state for > 15
minutes, or any tenant has zero successful processing for > 60
minutes.

---

## Procedure 4 — Investigate a Normalization DLQ Entry

**Symptom:** `ingress_dead_letter` row appears for a tenant.

**Steps:**

1. **Pull the row** (set `app.tenant_id` first since RLS applies):
   ```sql
   SELECT set_tenant_context('<TENANT_ID>');
   SELECT id, original_row_id, ack_id, agent_id, schema_version,
          parked_at, reason
       FROM ingress_dead_letter
       WHERE id = <DLQ_ID>;
   ```
2. **Read the reason.** Common patterns:
   - `RecordNormalizer invoked with payload tenant_id that does not
     match TenantContext.` — investigate `IngressWorker` claim/dispatch
     logic; this should be impossible without a code defect.
   - JSON / schema errors — the payload was valid at ingest but
     normalization assumptions diverged. Open a ticket.
   - Database constraint violations — schema migration is out of
     sync with code.
3. **Decide whether to replay.**
   - If the cause is a transient downstream issue that has since been
     fixed: replay (Procedure 5).
   - If the cause is a code defect: do not replay until the defect
     is fixed; the row remains for audit.
   - If the cause is irreparable (corrupted payload, deprecated schema
     version): leave the row and notify the customer's tenant admin
     via the standard channel.
4. **Audit-log the decision.**

---

## Procedure 5 — Replay a Dead-Lettered Ingress Row

**When:** Procedure 4 identified a DLQ entry that is safe to replay.

**Steps:**

1. **Re-enqueue from DLQ to ingress_queue:**
   ```sql
   SELECT set_tenant_context('<TENANT_ID>');
   INSERT INTO ingress_queue (ack_id, tenant_id, agent_id, payload_blob,
                              schema_version, status)
   SELECT gen_random_uuid(), tenant_id, agent_id, payload_blob,
          schema_version, 'pending'
       FROM ingress_dead_letter
       WHERE id = <DLQ_ID>;

   UPDATE ingress_dead_letter
       SET replayed_at = now(),
           replay_run_id = (SELECT ack_id FROM ingress_queue
                            WHERE id = currval('ingress_queue_id_seq'))
       WHERE id = <DLQ_ID>;
   ```
2. **Watch the new ack_id** for processing in `=== INGRESS
   worker.processed`.
3. **If the replay also fails:** the new row will land back in
   `ingress_dead_letter` with a fresh `original_row_id`. Stop replay
   attempts and reopen the underlying ticket.

---

## Procedure 6 — Cross-Tenant Data Leak Suspicion (CRITICAL)

**Trigger:** Any of:

- A user reports seeing another customer's data.
- A log line includes a `tenant_id` they should not have access to.
- A query review surfaces a single SQL statement that touches more
  than one tenant's rows.
- Static-analysis or audit tooling flags an attempted cross-tenant
  read.

**Initial response (first 15 minutes):**

1. **Page the on-call security lead.** Do not wait to triage further.
2. **Freeze ingest for the affected tenant(s).** Set the affected
   Agents to `status = 'revoked'` in `agent_registrations`. This
   stops new envelopes immediately but preserves audit trails.
3. **Rotate all org-level user sessions for the affected org.**
   Invalidate sessions, force re-login. The drill-down session
   variable `active_tenant_id` is cleared.
4. **Snapshot the database WAL.** Coordinate with the database team to
   capture the transaction log covering the suspected window. Do not
   modify the database.

**Investigation (first 4 hours):**

5. **Capture all `=== INGRESS`, `=== NORMALIZE`, and `=== ORG` log
   lines** for a window covering 1 hour before the report through
   present.
6. **Identify the data path.** For each suspected leak event,
   correlate `request_id` across Gateway → worker → reconciliation.
   Verify each handler set `app.tenant_id` exactly once and never
   issued a query without `tenant_id` in the predicate.
7. **Run the cross-tenant query audit.** Query
   `pg_stat_statements` for any SELECT against a tenant-scoped table
   that was executed without `app.tenant_id` set during the window.
8. **Org-level fan-out review.** If the suspect path involves
   `src/Org/`, confirm `CrossTenantQueryService::withTenantSession`
   was used for every per-tenant query and the `finally` cleared
   the session binding.

**Containment and notification:**

9. **Notify affected tenants** per the customer agreement timelines.
   Include the time window, what data was potentially observed by
   another party, and what evidence supports a narrower scope if any.
10. **Customer-visible audit pack.** Generate a per-tenant audit
    pack covering ingress, normalization, and reconciliation events
    in the suspect window. Provide it to the affected tenants.

**Post-incident:**

11. **Root cause and code fix.** No fix lands without a regression
    test that fails on the pre-fix codebase.
12. **Update this runbook and the threat model** with the failure
    mode discovered.
13. **Re-run the pre-onboarding security checklist** for every
    tenant before unfreezing ingest.

The escalation order is non-negotiable: **revoke affected Agents
first, freeze ingest second, audit third.** Doing them in any other
order risks losing forensic evidence or extending exposure.

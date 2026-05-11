# Threat Model — New SaaS Architecture

**Status:** Authoritative. Reviewed each phase milestone.
**Format:** STRIDE.
**Scope:** The on-prem ↔ SaaS data path, the SaaS Ingress Gateway, the
multi-tenant data layer, and the org-level cross-tenant view.

## How to Read This Document

Each threat below has the same shape:

- **Actor** — who can plausibly mount this attack.
- **Attack vector** — how the attack is mounted.
- **Mitigation** — what current controls (Phase 1–6 artifacts) reduce
  likelihood or impact. References point to the file(s) implementing
  the control.
- **Residual risk** — what is left after mitigation, plainly stated.
- **Monitoring signal** — what we look for to catch an in-progress or
  successful attack.

Threats are grouped by STRIDE category. The "Out of scope" section at
the bottom names risks we are deliberately accepting for this iteration.
The "Pre-onboarding security checklist" lists items that must be green
before any production tenant is onboarded.

---

## Spoofing

### S1 — Rogue Agent presenting forged certificate

- **Actor:** External attacker who has obtained a code-signing or
  client cert from a different PKI, OR a malicious insider with access
  to a host on the customer network.
- **Attack vector:** Connect to the SaaS Ingress with a forged or
  unrelated client cert and attempt to submit envelopes for an existing
  tenant.
- **Mitigation:** mTLS terminates at the Gateway perimeter; the
  Gateway computes the SHA-256 fingerprint of the DER-encoded cert and
  looks it up in `agent_registrations.cert_fingerprint`
  (`AgentAuthenticator::authenticate`). Unknown fingerprint → 401. The
  cert is bound to a specific `agent_id` at enrollment; the optional
  `X-KCC-Agent-Id` header cross-checks. Status check rejects revoked /
  expired registrations. Tenant-binding violation in
  `IngressController` rejects envelopes where `envelope.tenant_id` ≠
  authenticated agent's tenant.
- **Residual risk:** A stolen *valid* Agent cert from a real customer
  host yields the same access as that customer's Agent until the cert
  is revoked. Mitigated by short cert lifetime and revocation tooling
  in the operational runbook.
- **Monitoring signal:** Spike in `=== INGRESS auth.rejected` with
  `reason=unknown_fingerprint`; spike in `cert/agent_id_mismatch`.

### S2 — Stolen enrollment token

- **Actor:** External attacker or insider who exfiltrates an
  enrollment token in the 24-hour window between issuance and use.
- **Attack vector:** Replay the token at `/ingress/v1/enroll` to
  obtain a client cert + wrapped data key bound to the victim tenant.
- **Mitigation:** Tokens are single-use, stored hashed
  (`enrollment_tokens.token_hash`), expire ≤ 24 hours, and consumed
  atomically inside a transaction with `SELECT ... FOR UPDATE`
  (`EnrollmentController`). Replay returns HTTP 409. Expired returns
  HTTP 410. Every enrollment writes an `audit_log` row with the
  issuing user, `agent_id`, and cert fingerprint.
- **Residual risk:** Token theft within the validity window followed
  by a faster-than-victim enrollment yields a valid Agent cert. The
  victim's later attempt fails (token consumed), surfacing the
  incident.
- **Monitoring signal:** Enrollment success followed by a
  legitimate-customer report of an enrollment failure on the same
  token; mismatch between SaaS-issued tokens and Agent host inventory.

---

## Tampering

### T1 — In-flight envelope modification

- **Actor:** Network adversary on the path between Agent and Gateway.
- **Attack vector:** Modify ciphertext, IV, tag, or wrapped DEK of a
  sealed envelope; modify any envelope metadata.
- **Mitigation:** mTLS provides transport-level authenticated
  encryption end-to-end (`EncryptedTransport`, Gateway). Inside the
  TLS tunnel, envelope-level AEAD (AES-256-GCM) on the records payload
  detects bit-flips. The DEK itself is wrapped under the tenant's KMS
  public key (RSA-OAEP), so an attacker who has not compromised KMS
  cannot reseal a modified envelope. SDC `payload_hash` (SHA-256 over
  JCS-canonicalized records) is recomputed by the Gateway
  (`EnvelopeValidator`) and rejected on mismatch.
- **Residual risk:** None at the network layer that we can identify.
- **Monitoring signal:** `payload_hash_mismatch` /
  `mac_failure` in Gateway logs is a hard-fail event; should be zero
  in steady state.

### T2 — Malicious payload exploiting parser

- **Actor:** Compromised Agent or attacker with valid Agent cert.
- **Attack vector:** Submit a syntactically valid SDC envelope crafted
  to exploit JSON parsing, schema validator, or normalization logic.
- **Mitigation:** Strict JSON Schema validation against
  `schemas/connector-contract/v1/` with `additionalProperties: false`
  on all nested objects (`EnvelopeValidator`). Records are read as
  associative arrays; no `unserialize()` and no dynamic object
  hydration. Per-record `attributes` are restricted by schema to
  scalars only (string / number / boolean / null). Tenant binding,
  agent binding, and record-count consistency are validated before any
  domain logic runs. The PHP runtime is recent (8.3+) and dependencies
  are pinned in `composer.json`; we monitor advisories for
  `justinrainbow/json-schema` and `guzzlehttp/guzzle`.
- **Residual risk:** Zero-day in a JSON parser or schema validator
  could bypass these controls. Defense-in-depth: the `IngressWorker`
  runs in a separate process from the Gateway; even successful
  parser-level RCE in the worker does not directly compromise tenant
  routing in the Gateway.
- **Monitoring signal:** PHP segfaults, OOM, unexplained worker
  restarts, schema-violation rate spikes.

---

## Repudiation

### R1 — Agent denies sending an envelope

- **Actor:** Customer claiming "we never sent that" during an
  investigation.
- **Attack vector:** Disputing the provenance of an envelope ingested
  on a customer's behalf.
- **Mitigation:** Every envelope carries `(tenant_id, agent_id,
  run_id)`. The `agent_id` is bound to a client cert whose
  fingerprint is recorded in `agent_registrations`, and every
  successful authentication updates `last_seen_at`. The Gateway logs
  every accepted and rejected envelope with `=== INGRESS` and a
  `request_id` that tracks through to `ingress_queue.ack_id` and
  downstream `audit_log` rows. The Agent emits run history into its
  local SQLite (`run_history`) so the customer-side record matches.
- **Residual risk:** A customer who tampers with their on-prem Agent
  install can produce divergent local logs; the SaaS-side log remains
  authoritative.
- **Monitoring signal:** Mismatch between Agent-reported `run_id` and
  Gateway-recorded `ack_id` for the same envelope is investigated.

---

## Information Disclosure

### I1 — Cross-tenant read via shared cache or in-process state

- **Actor:** Internal attacker (compromised app instance) or buggy
  caching code.
- **Attack vector:** A request handler with one tenant's context
  reads cached data placed there by another tenant's earlier request.
- **Mitigation:** No tenant-global state is permitted
  (`TenantContext` is request-scoped, immutable). Repositories take
  `TenantContext` via constructor; there is no "current tenant"
  service-locator. RLS in the database forces `tenant_id =
  current_setting('app.tenant_id')::uuid` on every read. The org-level
  fan-out service clears `app.tenant_id` in a `finally` block after
  every per-tenant query (`CrossTenantQueryService`).
- **Residual risk:** A future contributor introduces an in-process
  cache without per-tenant key segmentation. Mitigated by reviewer
  checklist in `tenant-isolation.md`.
- **Monitoring signal:** Database logs showing a query without
  `app.tenant_id` set; reviewer rejections of PRs with tenant-global
  state.

### I2 — Log lines leaking decrypted payload contents

- **Actor:** Internal attacker with read access to log aggregation,
  or accidental disclosure via support ticket attachments.
- **Attack vector:** Log lines containing record bodies, identity
  hints, or other tenant data.
- **Mitigation:** Hard rule: payload contents are never logged.
  `IngressController` logs only counts, ids, and reason codes; the
  Sanitizer logs only attribute *keys* it dropped, never values; the
  KMS adapters and DLQ writers do not log secret material; the
  Gateway prefixes every line with `=== INGRESS` for grep-based audit.
  Operational runbook includes a recurring grep for `email`, `dn=`,
  `password`, and `wrapped_dek` against staging logs.
- **Residual risk:** Stack traces from unhandled exceptions could
  capture data. Mitigated by structured exception handling in every
  controller and worker.
- **Monitoring signal:** Static log scanning catches forbidden
  substrings in any environment.

### I3 — KMS key compromise (one tenant vs all)

- **Actor:** External attacker with cloud-provider IAM compromise, or
  malicious insider with KMS access.
- **Attack vector:** Decrypt wrapped DEKs and unseal historical
  envelopes for one or more tenants.
- **Mitigation:** Each tenant has its own KMS key id
  (`tenant_kms_bindings.kms_key_id`); compromise of one tenant's key
  does not affect others. The Agent never holds the KMS private key —
  only the wrapping public key — so on-prem Agent compromise yields
  no decryption capability. KMS calls require an `EncryptionContext`
  bound to `tenant_id` (`AwsKmsAdapter`,
  `AzureKeyVaultAdapter`); cross-tenant reuse of a wrapped DEK fails
  AAD verification.
- **Residual risk:** Compromise of the master IAM principal that
  manages all tenant keys is catastrophic for all tenants. Mitigated
  by separation of duties in cloud IAM (separate roles for
  encrypt/decrypt vs key management) and by short-lived credentials.
- **Monitoring signal:** KMS audit-log entries for `Decrypt` calls
  outside expected app instances; abnormal `Decrypt` rate per tenant.

---

## Denial of Service

### D1 — Malicious Agent flooding ingress

- **Actor:** Compromised Agent, or attacker holding a valid Agent
  cert, sending an excessive volume of envelopes.
- **Attack vector:** Saturate the Gateway, fill `ingress_queue`,
  starve worker pool, exhaust database connections.
- **Mitigation:** mTLS rate-limited at the load-balancer layer;
  per-`agent_id` rate quotas enforced at the Gateway (deployment
  config; not yet wired in code). `ingress_queue` claims via
  `SKIP LOCKED` so workers never block on each other; visibility
  timeout reaps stuck claims (`IngressWorker`). Agent revocation is a
  one-row UPDATE on `agent_registrations.status` and takes effect on
  the next request.
- **Residual risk:** A burst from a still-authorized Agent before
  rate limits trigger can briefly degrade ingest. Mitigated by
  worker auto-scaling and DLQ depth alerts.
- **Monitoring signal:** Per-`agent_id` envelope rate spike;
  `ingress_queue` depth growth; rejection-rate spike with
  `429 Too Many Requests` once rate limits are wired in.

### D2 — Oversized envelopes

- **Actor:** Same as D1, plus accidental mis-configuration on the
  customer side.
- **Attack vector:** Submit envelopes with millions of records or
  multi-gigabyte payloads to exhaust memory or block workers.
- **Mitigation:** Hard size cap enforced at the load-balancer layer
  (deployment config). Schema validator caps `record_count` (planned
  per-source-type ceiling). The Sanitizer streams records (Phase 3
  Agents already use generators); the Gateway streams body via Guzzle
  with `timeout` and `connect_timeout`. Workers process one envelope
  at a time so a single oversized envelope does not block the pool
  for others (other workers continue claiming).
- **Residual risk:** A single very large envelope under the cap can
  still keep one worker busy for an extended time. DLQ paths are
  bounded.
- **Monitoring signal:** Envelope size distribution per source; per-
  envelope processing-time outliers.

---

## Elevation of Privilege

### E1 — Org viewer escalating to tenant admin

- **Actor:** Authenticated org-level user with `org_viewer` role.
- **Attack vector:** Use the drill-down route to gain tenant-admin
  privileges inside a tenant rather than the read-only view they were
  granted.
- **Mitigation:** `OrgContext` is constructed only from
  `org_user_grants` and carries the role as a readonly property. The
  drill-down handler sets a session-scoped `active_tenant_id` flag
  but does NOT confer tenant-admin role; downstream tenant-side
  authorization is gated by the tenant's own role table, not by the
  org grant. `OrgContext::canSeeTenant()` is checked before drill-down
  is allowed, and the action is audited (`org.drilldown` log event).
- **Residual risk:** A bug in tenant-side authorization that treats
  any session with `active_tenant_id` set as authorized would defeat
  this. Mitigated by reviewer checklist requiring tenant-side checks
  to be independent of org-side checks.
- **Monitoring signal:** `org.drilldown` events from `org_viewer`
  users immediately followed by tenant-admin actions in the same
  tenant.

### E2 — SQL injection in tenant settings JSON

- **Actor:** Authenticated tenant admin, or any attacker with write
  access to `tenant_settings.identity_match_rules`.
- **Attack vector:** Supply JSON whose fields are interpolated
  unsafely into SQL by code that consumes the rules.
- **Mitigation:** `IdentityMatchRulesRepository::updateRules` writes
  the JSON via a parameterized query (`scopedQuery` with `:rules` cast
  to `jsonb`); the JSON is encoded via `json_encode()` and never
  interpolated. The `IdentityResolver` reads the decoded array and
  uses values only as parameter bindings (e.g., the threshold is a
  float, the priority list is iterated as opaque strings via a
  `match` statement). Identifier validation in
  `TenantScopedRepository::assertIdentifier` rejects any non-PSR-12
  table or column name.
- **Residual risk:** A future contributor adds a new feature that
  reads `identity_match_rules` and uses a value as a column or table
  name. Mitigated by reviewer checklist and by the
  `assertIdentifier` regex.
- **Monitoring signal:** PostgreSQL parse errors for queries
  emitted by tenant-settings consumers.

---

## Out of Scope for This Iteration

The risks below are accepted for the design phase. Each will be
revisited before production tenant onboarding (see checklist).

- **Side-channel timing attacks against fingerprint lookup.** The
  `agent_registrations.cert_fingerprint` lookup uses a btree index;
  timing variation reveals only "registered or not", which is not
  sensitive once an attacker holds a valid cert anyway.
- **Memory dumps of the SaaS process.** Decrypted DEKs spend
  microseconds in process memory inside `PayloadDecryptor` and are
  zeroized via `sodium_memzero`. We do not yet harden the host against
  full memory-dump adversaries.
- **Compromised CI/CD pipeline.** Build-supply-chain attacks against
  the SaaS deployment pipeline are out of scope here and tracked
  separately.
- **Agent host post-compromise telemetry.** If a customer host is
  fully compromised, the Agent has no honeypot or attestation to
  detect this beyond the cert revocation flow already documented in
  `agent/docs/HARDENING.md`.

---

## Pre-Onboarding Security Checklist

Every item below MUST be verified before any production tenant is
onboarded. Sign-off is recorded against the tenant id in the SaaS
audit log.

### Cryptography

- [ ] Production KMS adapter selected (AWS KMS or Azure Key Vault);
      `LocalDevKmsAdapter` not present in any production-bound config.
- [ ] Per-tenant master key created in KMS with EncryptionContext
      bound to `tenant_id`.
- [ ] Wrapping public key for the tenant generated and persisted in
      `tenant_kms_bindings`.
- [ ] mTLS CA chain validated end-to-end: load balancer → Gateway →
      `agent_registrations`.
- [ ] Client-cert lifetime set to ≤ 90 days.

### Database

- [ ] All `migrations/saas/00X_*.sql` applied in order.
- [ ] `kcc_app` and `kcc_org` roles exist and have only the grants
      described in their migrations.
- [ ] RLS verified on every tenant-scoped table by running
      `\d+ <table>` and confirming `Force row security: on`.
- [ ] Test query: connect as `kcc_app` without setting
      `app.tenant_id` and confirm zero rows are visible from each
      tenant-scoped table.

### Ingress

- [ ] Gateway rejects envelopes with no `X-SDC-Schema-Version`
      header.
- [ ] Gateway rejects envelopes whose `tenant_id` ≠ authenticated
      agent's tenant with HTTP 403 and `tenant_binding_violation` log
      line.
- [ ] Gateway rejects payloads with mismatched `payload_hash` and
      logs at `error` level.
- [ ] DLQ path verified end-to-end with a deliberately broken
      envelope.

### Logging and Audit

- [ ] Static log scan for forbidden substrings (`email`, `dn=`,
      `password`, `wrapped_dek`) returns zero hits in non-payload
      contexts.
- [ ] `=== INGRESS`, `=== AGENT`, `=== NORMALIZE`, `=== ORG`
      prefixes in place across all relevant code paths.
- [ ] `audit_log` writes confirmed for: enrollment, revocation,
      reconciliation completion, normalization completion,
      `org.drilldown`, and `org.query`.

### Org-Level Access

- [ ] No org-level user is granted by default to a new tenant; grants
      are an explicit administrative action.
- [ ] `CrossTenantQueryService` test: verify each fan-out method
      issues exactly N database queries with `app.tenant_id` set
      uniquely per iteration.

### Operational Readiness

- [ ] Operational runbook items rehearsed in staging at least once:
      key rotation, agent revocation, DLQ replay, queue triage.
- [ ] On-call rotation includes coverage for the cross-tenant
      data-leak escalation path.
- [ ] Tenant offboarding procedure documented (data export, key
      destruction, agent revocation).

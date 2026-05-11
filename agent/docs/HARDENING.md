# KCC Connector Agent — Hardening Guide

The Agent runs inside the customer network with read access to identity
sources. Misconfigured, it could become an exfiltration path. The
guidance below is the minimum bar; more conservative settings are
encouraged where compatible with operations.

## Service Account Permissions

### Active Directory

- Use a dedicated service account, e.g. `KCC.Agent.AD.svc`. Do not reuse
  an admin account.
- Grant **Read** on the configured `base_dn` subtree and nothing else.
  The Agent never writes to AD.
- Explicitly **deny** Replicating Directory Changes and Replicating
  Directory Changes All. The Agent must not be able to perform
  DCSync-style operations.
- Hard-coded denylist in the AD adapter prevents reading
  `userPassword`, `unicodePwd`, `nTSecurityDescriptor`,
  `supplementalCredentials`, and pattern matches against `*password*` /
  `*securitydescriptor*` regardless of allowlist configuration.
- Confirm the account cannot interactively log on to the Agent host
  (Windows: Deny log on locally + Deny log on through Remote Desktop).

### SQL Sources

- Use a read-only DB user. On SQL Server: grant only `SELECT` on the
  specific views or tables; do not grant `db_datareader` at the database
  scope unless the source query genuinely needs every table.
- Where supported, connect with `ApplicationIntent=ReadOnly`. The Agent
  logs a hardening warning when this hint is missing from the DSN.
- The SQL adapter rejects any non-`SELECT`/`WITH` statement and refuses
  banned keywords (`INSERT`, `UPDATE`, `DELETE`, `MERGE`, `TRUNCATE`,
  `DROP`, `ALTER`, `CREATE`, `GRANT`, `REVOKE`, `CALL`, `EXEC`).

### REST Sources

- Use an API token scoped to read-only on the user/identity endpoints.
- Where the vendor supports it, restrict the token by source IP to the
  Agent host's egress IP.

### CSV Sources

- The CSV directory must be writable only by the file producer (HRIS
  export job, etc.) and readable only by the Agent service account.
- Treat CSVs as untrusted input: do not place them in directories the
  Agent process also writes to.

## Outbound Network Policy

- Allow exactly one outbound destination: the SaaS Ingress Gateway
  hostname over TCP/443.
- Block all other egress for the Agent host or, at minimum, for the
  Agent service account. Specifically:
  - No DNS resolution to arbitrary public hosts (force a corporate
    resolver and an explicit allowlist).
  - No outbound SMB / SMTP / FTP from the Agent host.
- Require mTLS termination at the Gateway. The Agent uses the client
  cert issued at enrollment; certs are bound to `agent_id` and
  revocable from the Tenant Console.

## Secrets Storage

- All credentials live in the OS vault (Windows Credential Manager,
  libsecret/secret-service). The Agent reads via `credential_ref` only.
- `agent.toml` contains zero plaintext secrets. A non-empty
  `password = ...` line in `agent.toml` is a deployment defect.
- The mTLS client key and the tenant wrapping public key are written to
  a tmpfs-backed runtime directory (`/run/kcc-agent/` or its Windows
  equivalent) with mode `0600` and are removed on service stop.

## Cryptographic Posture

- Payload encryption: AES-256-GCM with a per-envelope ephemeral DEK.
- Key wrapping: RSA-OAEP-SHA256 against the tenant wrapping public key
  obtained at enrollment. The Agent never holds the corresponding
  private key.
- The DEK is zeroized (`sodium_memzero`) immediately after wrapping.
- Identity-hint fields are pre-hashed at the Agent with HMAC-SHA-256
  using a 32-byte agent-local salt. The Gateway re-canonicalizes with
  the per-tenant salt; the Agent never sees the tenant salt.

## Logging and Audit

- Logs are written to `/var/log/kcc-agent/agent.log` (or the Windows
  Event Log on Windows installs).
- **No secrets in logs.** The Sanitizer logs `key` names only when it
  drops attributes; the value is never logged. Vault adapters MUST NOT
  log secret material on success or failure.
- Recommended log rotation (logrotate):

  ```
  /var/log/kcc-agent/agent.log {
      daily
      rotate 30
      compress
      missingok
      notifempty
      create 0640 kcc-agent kcc-agent
      postrotate
          /bin/systemctl kill --signal=SIGHUP kcc-agent.service > /dev/null 2>&1 || true
      endscript
  }
  ```

- On Windows, route the `monolog` handler to the Windows Event Log
  (channel `Application`, source `KCC Connector Agent`) and configure
  the channel size with `wevtutil sl Application /ms:104857600`.

## DLQ Monitoring

- The Dead-Letter Queue (`agent.sqlite` table `dlq`) holds permanently
  rejected envelopes (4xx from Gateway after non-retryable rejection,
  or transient errors that exceeded the retry budget).
- A non-zero DLQ depth is a customer-visible incident: it means
  data the SaaS expected to receive is sitting on the Agent host.
- Monitor with `agent:health`. Recommended alert thresholds:
  - **WARN**: depth > 0 for more than 30 minutes.
  - **PAGE**: depth > 0 for more than 6 hours, or depth growth rate
    > 1 envelope per source per hour.
- Triage workflow:
  1. `agent:health` to confirm depth and gateway reachability.
  2. Inspect `dlq.reason` column for the specific failure.
  3. For `HTTP 4xx`: contact the SaaS tenant admin — likely a contract
     or auth issue requiring SaaS-side remediation.
  4. For exhausted-retry network errors: confirm outbound 443 to the
     gateway is unblocked and DNS resolves correctly.
  5. After remediation, replay envelopes via the (forthcoming) replay
     subcommand. Do NOT manually rewrite `dlq` rows — replay through
     the supported path so the SaaS sees a fresh `run_id`.

## Patch and Update Cadence

- The Agent autoupdater pulls signed builds from the SaaS update
  channel. Air-gapped installs receive signed bundles via the Tenant
  Console.
- Track the SDC contract version: when the SaaS announces a new MAJOR
  contract version, the Agent has 90 days minimum to upgrade before the
  Gateway begins rejecting `N-1` envelopes (see
  `docs/architecture/contract-versioning.md`).

## Incident Response

- Compromise of the Agent host: revoke the Agent's enrollment from the
  Tenant Console immediately. This invalidates the client cert and
  causes all further envelopes from that `agent_id` to be rejected by
  the Gateway. Then rotate any source credentials the host held
  references to.
- Suspected exfiltration via the Agent: pull `agent.sqlite` and
  `/var/log/kcc-agent/agent.log` for forensic review before
  re-imaging. The SaaS retains a mirrored audit trail keyed by
  `run_id` for cross-correlation.

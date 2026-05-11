# KCC Connector Agent — Installation

## Audience

Customer IT installing the on-prem KCC Connector Agent. The Agent is a
separate codebase from the SaaS core. It runs inside the customer
network, extracts from local sources, sanitizes per the SDC contract,
encrypts, and ships envelopes to the SaaS Ingress Gateway.

## Prerequisites

- PHP 8.3+ with extensions: `openssl`, `ldap`, `pdo`, `pdo_sqlite`, `curl`.
- Composer 2.x.
- An enrollment token issued by your SaaS tenant administrator
  (single-use, 24-hour expiry).
- Outbound HTTPS to the SaaS Ingress Gateway URL (port 443). No other
  outbound destinations are required; see `HARDENING.md`.
- Read-only credentials for each configured source (see `HARDENING.md`).

## Layout

```
/opt/kcc-agent/                 application code (composer install target)
/etc/kcc-agent/agent.toml       non-secret configuration
/var/lib/kcc-agent/agent.sqlite local run history + DLQ
/var/lib/kcc-agent/imports/     CSV drop directory (when used)
/var/log/kcc-agent/agent.log    log target (rotated via logrotate / EventLog)
/run/kcc-agent/                 tmpfs-backed runtime materials (mTLS cert/key)
```

## Linux (systemd)

1. Create the service account:

   ```
   sudo useradd --system --home /var/lib/kcc-agent --shell /usr/sbin/nologin kcc-agent
   sudo install -d -o kcc-agent -g kcc-agent -m 0750 /etc/kcc-agent /var/lib/kcc-agent /var/lib/kcc-agent/imports /var/log/kcc-agent /opt/kcc-agent
   ```

2. Deploy code:

   ```
   sudo -u kcc-agent git clone <agent-repo-url> /opt/kcc-agent
   cd /opt/kcc-agent
   sudo -u kcc-agent composer install --no-dev --optimize-autoloader
   ```

3. Place configuration at `/etc/kcc-agent/agent.toml` (start from
   `agent/config/agent.toml.example`). Verify it contains no plaintext
   secrets — only `credential_ref` entries.

4. Install the systemd unit at `/etc/systemd/system/kcc-agent.service`:

   ```
   [Unit]
   Description=KCC Connector Agent
   After=network-online.target
   Wants=network-online.target

   [Service]
   Type=simple
   User=kcc-agent
   Group=kcc-agent
   WorkingDirectory=/opt/kcc-agent
   ExecStart=/usr/bin/php /opt/kcc-agent/bin/agent agent:run
   Restart=on-failure
   RestartSec=10
   RuntimeDirectory=kcc-agent
   RuntimeDirectoryMode=0700
   ProtectSystem=strict
   ProtectHome=true
   PrivateTmp=true
   NoNewPrivileges=true
   ReadWritePaths=/var/lib/kcc-agent /var/log/kcc-agent

   [Install]
   WantedBy=multi-user.target
   ```

5. Enroll once, then start:

   ```
   sudo -u kcc-agent php /opt/kcc-agent/bin/agent agent:enroll --token=<enrollment-token>
   sudo systemctl daemon-reload
   sudo systemctl enable --now kcc-agent.service
   sudo systemctl status kcc-agent.service
   sudo -u kcc-agent php /opt/kcc-agent/bin/agent agent:health
   ```

## Windows Server

1. Create the service account `KCC\Agent.Svc` with **Log on as a service**
   right and no interactive login. Grant it read access to the deploy
   directory and write access to log + sqlite paths.

2. Install PHP 8.3 (Thread-Safe build) under `C:\Program Files\php-8.3\`.
   Enable `openssl`, `ldap`, `pdo`, `pdo_sqlite`, `curl` in `php.ini`.

3. Deploy code to `C:\Program Files\KCC-Agent\` and run
   `composer install --no-dev --optimize-autoloader`.

4. Place configuration at `C:\ProgramData\KCC-Agent\agent.toml`.

5. Register the service with `sc.exe` (run from an elevated prompt):

   ```
   sc.exe create "KCC Connector Agent" ^
     binPath= "\"C:\Program Files\php-8.3\php.exe\" \"C:\Program Files\KCC-Agent\bin\agent\" agent:run" ^
     start= auto ^
     obj= "KCC\Agent.Svc" ^
     password= "<service-account-password>" ^
     DisplayName= "KCC Connector Agent"

   sc.exe failure "KCC Connector Agent" reset= 86400 actions= restart/10000/restart/30000/restart/60000
   sc.exe description "KCC Connector Agent" "On-prem connector that ships sanitized SDC envelopes to the SaaS Ingress Gateway."
   ```

6. Enroll once (interactive shell as `KCC\Agent.Svc`):

   ```
   "C:\Program Files\php-8.3\php.exe" "C:\Program Files\KCC-Agent\bin\agent" agent:enroll --token=<enrollment-token>
   ```

7. Start and verify:

   ```
   sc.exe start "KCC Connector Agent"
   "C:\Program Files\php-8.3\php.exe" "C:\Program Files\KCC-Agent\bin\agent" agent:health
   ```

## Enrollment Workflow

1. **Tenant admin** issues an enrollment token from the SaaS Tenant
   Console. Tokens are single-use, expire in 24 hours, and are scoped to
   one Agent installation.
2. **Customer IT** runs `agent:enroll --token=<token>` once on the
   target host. The Agent:
   - Posts the token to the Gateway enrollment endpoint over TLS.
   - Receives `{tenant_id, agent_id, client_cert_pem, client_key_pem,
     tenant_key_id, tenant_wrapping_public_key_pem}`.
   - Writes each item to the OS vault via `VaultWriterInterface`.
3. The Agent service uses these materials on every subsequent start.
   Re-enrollment is required only if the cert is revoked, the Agent host
   is rebuilt, or the tenant rotates wrapping keys.

## Verification

After installation, `agent:health` MUST report:

- All sources `ok` or with a clearly explained `degraded`/`unreachable`
  reason.
- A recent `last_run.started_at` for every source on its configured
  cron.
- DLQ depth `0` (or a number you have a remediation plan for).
- Gateway reachability `HTTP 200` against the health URL.

If any of these is wrong, do not put the Agent into production
operation. Open the Agent log and the SaaS Tenant Console event feed
side by side; both record the same `run_id` for cross-referencing.

## Uninstall

1. Stop and disable the service (`systemctl disable --now kcc-agent` or
   `sc.exe stop / sc.exe delete`).
2. Revoke the Agent's enrollment from the SaaS Tenant Console. This
   invalidates the client cert; any further envelope from that
   `agent_id` will be rejected.
3. Remove vault entries under `kcc-agent/*`.
4. Remove `/opt/kcc-agent`, `/etc/kcc-agent`, `/var/lib/kcc-agent`,
   `/var/log/kcc-agent` (Linux) or the corresponding paths on Windows.

# KCC Access Portal — IT Quick Start Guide

**Version:** 2.2  
**Last Updated:** April 2026  
**Role:** IT Staff / Portal Admin

---

## Overview

As an IT user with the `admin` role, you use the portal to:

1. Receive structured HR event notifications (New Hire, Transfer, Termination, Rehire, LOA)
2. Log the access changes you make in response to those events
3. Monitor compliance status and SLA windows
4. Run connectors and reconciliation to detect ghost access and drift
5. Monitor and acknowledge compliance alerts
6. Maintain the Access Control Matrix, job codes, departments, and systems
7. Manage the email notification system — events, templates, and recipient groups

---

## Logging In

Navigate to the portal URL and log in with your Windows credentials. The `admin` role grants access to all features.

---

## Responding to HR Requests

### How You Get Notified

Every HR event (New Hire, Transfer, Termination, Rehire, LOA, Never Started) dispatches a configurable email event. Each event has one or more **template groups**, and each template group has its own subject, body, and recipient list.

The default Helpdesk template includes:

- Employee name and badge number
- Request type and effective date
- The specific systems to provision or revoke (derived from job codes × Access Control Matrix)

> All templates and recipients are admin-managed at `/admin/email-notifications`. See the **Email Notification System** section below.

### Finding Requests

- **Dashboard** — recent requests visible after login at `/`
- **HR Requests list** — all requests at `/hr/requests` (filterable by type, status, date)
- **Request detail** — click any request to see employee details, expected systems, and the IT action log

### Logging Your Actions

1. Open the request detail
2. Under **IT Actions**, click **Log Action** (or **Bulk Log Actions** for multiple systems at once)
3. Select the action type:

| Action Type | When to Use |
|-------------|-------------|
| **Grant / Access Granted** | You have provisioned access for this system |
| **Revoke / Access Removed** | You have removed access from this system |
| **Note** | General notes — no specific system action taken |
| **System Note** | Status update tied to a specific system |

4. Enter the system, a brief description, and any relevant notes
5. Save

### Marking a Request Complete

When all required access changes are done:
1. Open the request detail
2. Click **Mark Complete** (or use the status change dropdown)
3. The request moves to **Complete** status — compliance clock stops

> Mark complete only when all systems have been handled. Partial completion leaves the clock running.

### Bulk System Action Logging

For requests touching many systems, use **Bulk Log System Actions** to record multiple system entries in a single form submission. This is faster than logging each system separately.

---

## Email Notification System

The portal ships with a fully configurable email notification system. **Every** notification — core HR events plus any module-defined events — flows through it.

**Manage at:** `/admin/email-notifications`

### Concepts

- **Event** — something that happens in the portal (e.g., `new_hire`, `termination`, `loa_submitted`). Each event is registered by code and seeded with a default template the first time it is seen. Admin edits are never overwritten by deploys.
- **Template Group** — one set of subject + body + recipients attached to an event. An event can have multiple template groups, each firing in parallel. Use this to send a detailed mail to Helpdesk and a one-line summary to Management for the same event.
- **Recipients** — per-template-group list of `to` / `cc` / `bcc` addresses with optional labels.
- **Placeholders** — `{{first_name}}`, `{{badge_number}}`, etc. The available placeholder list is shown on each event's edit page.
- **Conditionals** — `{{#if field}}…{{/if}}` blocks render only when `field` is non-empty.

### Built-in Events (seeded automatically)

| Event Key | Fires When |
|-----------|-----------|
| `new_hire` | HR submits a new hire |
| `transfer` | HR submits a transfer |
| `termination` | HR submits a termination |
| `rehire` | HR submits a rehire |
| `never_started` | HR marks a request as Never Started |
| `loa_submitted` | LOA module — leave is submitted |
| `loa_returned` | LOA module — return is recorded |

### Adding a Template Group

1. Open the event at `/admin/email-notifications`
2. Click **Add Template Group**
3. Name the group (e.g., "Management", "Compliance")
4. Set subject, body, and recipients
5. Save

The next time the event fires, both the original and new groups receive their own emails.

### Disabling an Event or Group

- Toggle **Enabled** off on the event to silence it entirely
- Toggle **Enabled** off on a single template group to silence just that group while leaving others active

### Modules and Email Events

Modules can register their own email events with `$registry->addEmailEvent()` in their bootstrap class — see [../modules/README.md](../modules/README.md). Module events appear in the same admin UI alongside core events and behave identically.

The Leave Management module is the canonical example: its `loa_submitted` and `loa_returned` events are seeded on first boot and are admin-editable like any other.

### SMTP Configuration

The transport layer (SMTP host, port, from address, helpdesk inbox) is configured in `config/email.php`:

```bash
cat /var/www/access-portal/config/email.php
```

PHPMailer is used first; if it fails the system falls back to native `mail()`. Both failure modes log under `=== EMAIL ERROR` (see [TROUBLESHOOTING.md](TROUBLESHOOTING.md)).

---

## Compliance SLA Monitoring

### Termination Window

When HR submits a termination, a **72-hour compliance clock** starts from the **effective date** (not the submission time). You must mark the request Complete within that window.

**Check compliance status at:** `/reports/compliance` — Ghost Compliance Dashboard

| Status | Meaning | Action |
|--------|---------|--------|
| **In Progress** | Clock running — time remaining | Continue working |
| **Complete** | Finished within window | No action needed |
| **Out of Compliance** | Clock expired before completion | Document reason, escalate, complete ASAP |

> Check the Compliance Dashboard at the start and end of each shift. Out of Compliance entries require same-day attention.

### Never Started Window

When HR marks a new hire as Never Started, a separate **72-hour window** opens for you to revoke any pre-provisioned access. Treat this with the same urgency as a termination.

---

## Compliance Alerts

The alerting system automatically checks for compliance conditions and creates alerts when thresholds are breached.

**View alerts at:** Admin → Alerts (`/admin/alerts`)

The nav bar shows an unread count badge when alerts are pending. The dashboard shows a red banner when unread alerts exist.

### Alert Types

| Alert | Trigger | Severity |
|-------|---------|----------|
| **Ghost Access** | Terminated person has active connector accounts | Critical |
| **Overdue Termination** | Request in Out of Compliance status | Critical |
| **High Recon Drift** | Ghost % exceeds 10% threshold in a source system | Warning |
| **Never-Started New Hires** | Request in Never-Started status without IT action | Warning |
| **High Manual Interventions** | Manual reconciliation links exceed threshold | Info |

### Processing Alerts

1. Go to **Admin → Alerts**
2. Review each unread alert — the message describes the specific condition
3. Take the appropriate action in the real systems or in the reconciliation tool
4. Click **Acknowledge** once you have reviewed it (or taken action)
5. Use **Acknowledge All** to clear all current alerts at once when appropriate

**Running detection manually:** Click **Run Detection** on the alerts page to check all conditions immediately instead of waiting for the next scheduled run.

### Alert Configuration

Edit `config/alerts.php` to:
- Enable or disable specific alert types (`enabled: true/false`)
- Change thresholds (ghost count, drift %, manual intervention count, etc.)
- Update email recipients (`recipients` array)
- Adjust the dedup window (`dedup_hours`) — prevents duplicate alerts within the window

---

## Access Control Matrix

The Access Control Matrix maps **Job Codes → Systems**. This is the portal's authoritative definition of who should have access to what.

**Manage at:** `/admin/access-matrix`

### How It Drives the System

- **Email notifications** to IT list the exact systems per request (derived from job codes × matrix)
- **Reconciliation** uses the matrix to determine expected access for each person
- **LOA workflow** uses the matrix to populate the per-system suspension/restoration checklist
- **Alerts** use reconciliation results, which depend on an accurate matrix

### Keeping It Current

When a new system is deployed or job code access requirements change:

1. Add the system at `/admin/systems` (if new)
2. Update the matrix at `/admin/access-matrix` — link the system to the correct job codes
3. Re-run reconciliation to see what changed

An outdated matrix produces misleading reconciliation results and incorrect IT notifications.

---

## Connectors

Connectors import raw access data from external systems for reconciliation comparison.

**Manage at:** `/admin/connectors`

| Connector | What It Imports |
|-----------|-----------------|
| ActiveDirectory | AD user accounts and group memberships |
| CMP | Casino Management Platform users |
| PKMS | Physical key management system accounts |
| SDS | Surveillance system user accounts |

### Running a Connector Manually

1. Go to `/admin/connectors`
2. Click **Configure / Run** on the connector
3. Click **Run Now**
4. Review the run log — check for errors or record count anomalies
5. After a successful import, review new records at `/admin/connector-imports`

### Scheduling Connector Runs (Cron)

Configure nightly cron jobs so reconciliation data stays fresh and alerts fire automatically:

```bash
# Run all connectors nightly at 2:00 AM
0 2 * * * www-data php /var/www/access-portal/bin/reconcile.php

# Run alert detection nightly at 3:00 AM (after connectors and reconciliation finish)
0 3 * * * www-data php /var/www/access-portal/bin/run-alerts.php

# Export key reports to storage/reports/{date}/ daily at 6:00 AM
0 6 * * * www-data php /var/www/access-portal/bin/export-reports.php >> /var/log/kcc-report-export.log 2>&1
```

The `run-alerts.php` script respects the dedup window configured in `config/alerts.php` — it will not generate a duplicate alert of the same type if an unacknowledged one already exists within that window. To override the dedup window and force all enabled rules to fire (useful for testing or after a bulk acknowledgement), pass the `--force` flag:

```bash
php /var/www/access-portal/bin/run-alerts.php --force
```

---

## Connector Group Mappings

For accurate reconciliation, the portal needs to know which AD groups (or system roles) map to which portal Systems.

**Manage at:** `/admin/connector-mappings`

Map each AD group or system role to its corresponding System record. Without these mappings, reconciliation cannot determine whether a person's actual access matches their expected access.

---

## Reconciliation

Reconciliation compares what the matrix says a person should have against what connectors actually found.

**Run at:** `/admin/reconciliation` → **Run Reconciliation**

### Reading Results

| Finding | What It Means | Recommended Action |
|---------|--------------|-------------------|
| **Correct** | Person's actual access matches expected | No action needed |
| **Ghost Access** | Terminated person still has active accounts | Revoke immediately |
| **Missing Access** | Person should have access they don't have | Provision or investigate |
| **Extra Access** | Person has access beyond their entitlements | Revoke or add formal justification |
| **Orphan Account** | Account with no matching employee | Investigate — may be ghost or service account |

### Resolving Results

- **Link** — attach an orphan account to a known person (removes it from the orphan list)
- **Bulk Link** — link multiple accounts to one person in a single action
- **Mark as Service Account** — flag a shared/system account to exclude it from ghost detection
- **Unlink** — detach an incorrectly linked account

All reconciliation actions are audit-logged with the user and timestamp.

### Ghost Access Report

`/reports/ghost-access` — terminated employees with active connector accounts, by source system. These are the highest-risk findings. Review and revoke promptly.

### Compliance Dashboard

`/reports/compliance` — ghost access with risk scoring (Critical / High / Medium / Low based on days since termination) and termination compliance metrics. Export to CSV for audit evidence.

---

## Modules

Modules live under `modules/{key}/` and contribute routes, menu items, dashboard widgets, report types, and email events through the Module Engine. Modules cannot edit `core/` or `src/` and their routes are sandboxed under `/m/{key}/`.

**Reference module:** `modules/leave-management/` — a full LOA governance workflow including:
- Self-installing schema (`install.sql`)
- Routes, HR menu item, dashboard widget, and report card
- Two custom email events (`loa_submitted`, `loa_returned`) editable at `/admin/email-notifications`
- IT checklist for system-by-system access suspension and restoration
- Full audit logging on every state transition

To add a new module, see [../modules/README.md](../modules/README.md).

---

## Advanced Reporting

### Executive Summary Dashboard

`/reports/executive` — one-page overview for management. Shows:
- KPI cards: headcount, turnover rate, ghost account count, out-of-compliance count, pending requests, termination compliance rate
- Chart.js bar charts: turnover trend and HR activity trend (last 12 months)
- Workforce, HR compliance, and access control summary panels
- Reconciliation snapshot by source system
- Quick links to all full reports

Use this as the starting point for weekly management reviews. No filters — it always reflects the current state.

### Scheduled Report Exports

`bin/export-reports.php` generates key CSVs and writes them to `storage/reports/{YYYY-MM-DD}/`. Designed for unattended cron execution.

```bash
# Full export (all report sets)
php /var/www/access-portal/bin/export-reports.php

# Single report set only
php /var/www/access-portal/bin/export-reports.php --report=turnover
php /var/www/access-portal/bin/export-reports.php --report=compliance
php /var/www/access-portal/bin/export-reports.php --report=ghosts
php /var/www/access-portal/bin/export-reports.php --report=audit
```

Reports generated per run:

| `--report` value | Files produced |
|-----------------|---------------|
| `turnover` | `turnover-details-{date}.csv`, `turnover-by-dept-{date}.csv` |
| `compliance` | `out-of-compliance-{date}.csv`, `no-job-codes-{date}.csv`, `pending-requests-{date}.csv` |
| `ghosts` | `ghost-access-{date}.csv`, `ghost-compliance-{date}.csv` |
| `audit` | `audit-trail-30d-{date}.csv` (last 30 days) |
| `all` | All of the above |

Files include the same UTF-8 BOM + metadata header as browser-triggered CSV exports.

### Chart.js Visual Reports

The Turnover, HR Activity, and Executive Summary reports include interactive bar charts (loaded from CDN — no local assets required). Charts render alongside the existing data tables and require no additional configuration.

---

## Managing Job Codes, Departments, and Systems

| Task | Path |
|------|------|
| Add / edit / delete job codes | `/admin/job-codes` |
| Add / edit / delete departments | `/admin/departments` |
| Add / edit / delete systems | `/admin/systems` |
| Update access matrix | `/admin/access-matrix` |
| Add / edit custom fields on people | `/admin/custom-fields` |
| Manage email events / templates / recipients | `/admin/email-notifications` |

Custom fields allow you to track additional per-person data (text, date, boolean, select) without schema changes.

---

## User & Role Management

### Adding a New Portal User

**Option 1 — AD Group (preferred):** Add the user to the correct AD group in Active Directory. They can log in immediately and will receive the appropriate role automatically.

| AD Group | Portal Role |
|----------|-------------|
| WebAdmins | `admin` |
| WebHRUsers | `hr` |
| WebMktUsers | `reports` |

**Option 2 — Manual override:** Create or edit a user record at `/admin/users`. Use this when AD group assignment is not available or for role exceptions.

### AD Group → Role Mappings

To add or change which AD groups map to which portal roles — without editing config files — go to `/admin/ad-sync` and manage the mappings there.

**Run AD Sync** on the same page to sync all current portal users' group memberships immediately (useful after adding a user to an AD group mid-day).

---

## Audit Log

Every action in the portal — HR submissions, IT action logs, admin changes, reconciliation actions, alert acknowledgements, email-template edits — is recorded.

| Access | Path |
|--------|------|
| Quick view (recent 50) | `/hr/audit-log` |
| Full filterable report | `/reports/audit-trail` |
| CSV export | `/reports/audit-trail` → Export CSV |

The audit log is **append-only** and cannot be edited or deleted through the portal UI. It is designed to serve as evidence for compliance reviews and audits.

---

## Running Database Migrations

After any code update, run migrations before restarting the server:

```bash
cd /var/www/access-portal
php bin/migrate.php
```

Already-applied migrations are tracked in `schema_migrations` and skipped automatically. Safe to run multiple times.

Module schemas (e.g., `modules/leave-management/install.sql`) are installed automatically on every boot via the module's `init()` method — they are idempotent and do not need manual invocation.

---

## Debug Logging

Toggle in `config/debug.php`:

```php
'debug_enabled' => false,         // true to enable
'log_level'     => 'error',       // error | warning | info | debug
'log_path'      => '/var/log/php8.3-fpm.log',  // or a custom path
```

Changes are picked up per-request — no PHP-FPM restart needed. Leave at `error` in production and bump to `debug` only when actively diagnosing.

See [TROUBLESHOOTING.md](TROUBLESHOOTING.md) for the full log dictionary and search recipes.

---

## Health Checks

| Check | URL | Expected Response |
|-------|-----|------------------|
| App alive | `/health` | `200 OK` |
| Database connected | `/dbcheck` | `200 DB OK: <timestamp>` |

If `/dbcheck` fails, verify PostgreSQL is running and `config/database.php` credentials are correct.

---

## Common Issues

**Problem: Users log in but see "Access Denied"**  
Check that the user is in the correct AD group (WebAdmins / WebHRUsers / WebMktUsers). Verify the LDAP service account configured in `config/ad.php` can query group memberships. Run AD Sync at `/admin/ad-sync` to force an immediate update.

**Problem: Helpdesk emails are not arriving**  
First check `/admin/email-notifications` — confirm the event is enabled and at least one template group has recipients. Then check `config/email.php`. Confirm the SMTP relay at `10.65.200.25:25` is reachable from the web server (`telnet 10.65.200.25 25`). Search the log for `=== EMAIL` entries.

**Problem: Email arrives with the wrong wording or recipients**  
Edit the template at `/admin/email-notifications` — changes take effect on the next dispatch (no deploy). No code edits are needed for content, recipient, or subject changes.

**Problem: Reconciliation shows many false positives**  
The Access Control Matrix is likely incomplete. Review job code → system mappings and add missing relationships. Also confirm connector group mappings are complete at `/admin/connector-mappings`. Without accurate mappings, reconciliation cannot determine expected vs. actual access.

**Problem: Compliance clock appears wrong**  
Check `config/compliance.php` for the configured window (`termination_window_hours`, `never_started_window_hours`). Verify server time is correct and the PHP timezone (`date.timezone` in `php.ini`) matches your local timezone.

**Problem: Alert detection runs but generates no alerts even though issues exist**  
Check `config/alerts.php` — the rule may be disabled (`enabled: false`) or the dedup window may be suppressing it (an existing unacknowledged alert of that type exists within `dedup_hours`). Acknowledge existing alerts and run detection again.

**Problem: Connector imports succeed but reconciliation results look wrong**  
Confirm connector group mappings are set up at `/admin/connector-mappings`. Without group → system mappings, the reconciliation engine cannot determine which systems a connector account belongs to.

**Problem: A module is installed in `modules/` but doesn't appear in the menu**  
Check that `module.json` has `enabled: true` and `requires_role` matches the user's role. Watch the log on first request after install — schema install errors land under the module's own log prefix. See [../modules/README.md](../modules/README.md).

---

## Getting Help

Contact the portal admin (Bryan Kichler) with:
- The affected URL
- The error message or unexpected behavior description
- Your username and the approximate time of the issue
- Any relevant Request IDs or Alert IDs

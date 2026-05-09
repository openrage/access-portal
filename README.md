# KCC Access Portal

An **access governance and compliance system** for Kansas Crossing Casino. Bridges the gap between HR events and actual system access — with reconciliation, drift detection, compliance alerting, and full audit evidence for regulators.

**Status:** Pilot-ready (April 2026)

---

## What It Does

The portal sits between your HRIS and your downstream systems (Active Directory, CMP, PKMS, SDS, etc.):

- **HR submits events** (New Hire, Transfer, Termination, Rehire, Leave of Absence) through a structured workflow
- **IT receives clear, actionable email notifications** — multi-template, multi-recipient, fully admin-configurable — specifying exactly what access to provision or revoke, derived from the Access Control Matrix
- **IT logs every action** against the request, creating a timestamped evidence trail
- **Compliance SLAs are tracked automatically** — terminations must be completed within 72 hours or the portal flags them Out of Compliance
- **Connectors pull actual access data** from real systems nightly and compare it against what the matrix says should exist
- **Reconciliation surfaces drift** — ghost accounts, missing access, and orphan accounts — before they become audit findings
- **Alerts fire automatically** when compliance thresholds are breached, emailing the right people and persisting in the alert history

---

## Key Features

### HR Workflows
- New Hire, Transfer, Termination, Rehire — fully validated, CSRF-protected, audit-logged
- Leave of Absence governance via the Leave Management module (suspend / restore access with full audit trail)
- Configurable multi-recipient email notifications dispatched on every event
- Never Started workflow for new-hire no-shows
- Prox card, department, job code, and custom field management

### IT Action Logging
- Log access grants, revocations, notes, and system-specific actions per request
- Bulk action logging for requests touching multiple systems
- Request timeline view — every IT action with actor and timestamp

### Compliance Tracking
- 72-hour termination SLA with auto-flagging (`Out of Compliance` status)
- Never Started 72-hour revocation window
- Compliance Dashboard with ghost access risk scoring (Critical / High / Medium / Low)
- Termination compliance metrics over configurable periods

### Connector Framework
- Connectors for ActiveDirectory, CMP, PKMS, SDS — extensible to any system
- Raw imports staged separately; HR-managed People table stays authoritative
- Run manually from `/admin/connectors` or via cron job

### Reconciliation Engine
- Compares expected access (Access Control Matrix + job codes) against actual connector data
- Detects: ghost accounts, missing access, extra access, orphan accounts
- Manual link/unlink, service account flagging, bulk link for fast resolution
- Per-source-system filtering, confidence scoring, full admin UI

### Configurable Email Notification System
- Every notification (HR events, LOA events, module-defined events) is rendered from an admin-editable template
- **Multi-template per event** — one event can fan out to several audiences (e.g., a detailed Helpdesk template and a one-line Management summary) at the same time
- **Multi-recipient per template** — each template group has its own To / CC / BCC list
- All templates managed in the UI at `/admin/email-notifications` (no code edits required)
- Lightweight `{{placeholder}}` and `{{#if ...}}` syntax with safe HTML escaping
- Modules register their own events via `$registry->addEmailEvent()` — see [modules/README.md](modules/README.md)
- PHPMailer SMTP delivery with native `mail()` fallback, full failure logging

### Reporting Suite
| Report | Path |
|--------|------|
| Executive Summary (KPI dashboard) | `/reports/executive` |
| HR Activity (counts, trends, pending) | `/reports/hr-activity` |
| Employee Movement | `/reports/employee-movement` |
| Turnover with department breakdown | `/reports/turnover` |
| Service Anniversaries | `/reports/anniversaries` |
| HR Compliance (SLA, never-started, data gaps) | `/reports/hr-compliance` |
| Reconciliation Report | `/reports/reconciliation` |
| Ghost Access | `/reports/ghost-access` |
| Access Matrix Coverage | `/reports/access-matrix` |
| Audit Trail | `/reports/audit-trail` |
| Ghost Compliance Dashboard | `/reports/compliance` |
| Leave History (LOA module) | `/m/leave-management/history` |

All reports are filterable and CSV-exportable with metadata headers. Turnover, HR Activity, and Executive Summary include Chart.js visualizations.

### Alerting System
- Configurable rules: Ghost Access, Overdue Termination, High Recon Drift, Never-Started, High Manual Interventions
- Email notifications to configurable recipients
- Dedup suppression (no spam within configurable window)
- Acknowledge / Acknowledge All workflow
- Dashboard badge and nav counter for unread alerts
- Full audit trail for all alert actions

### User & Role Management
- AD Group → Portal Role mappings (no config file edits required)
- Manual role overrides per user
- Roles: `admin`, `hr`, `reports`, `auditor`

---

## Technical Stack

| Layer | Technology |
|-------|-----------|
| Language | PHP 8.3+ (`strict_types=1`) |
| Database | PostgreSQL |
| ORM / Data | Repository pattern via PDO |
| Routing | Custom lightweight `Router` + `Response` |
| Views | PHP templates with shared layout |
| Auth | Active Directory via LDAP |
| Email | PHPMailer + native `mail()` fallback, with admin-managed multi-template engine |
| Charts | Chart.js via CDN (no local bundle) |
| Security | CSRF (rotating token), role guards, append-only audit log |

---

## Directory Structure

```
public/             Web root — only index.php is exposed
core/               Module Engine (protected — do not edit from modules)
  Module.php        Abstract base class all module bootstraps extend
  ModuleEngine.php  Discovers, validates, and boots modules; applies routes
  ModuleRegistry.php Holds routes, menu items, widgets, report types, email events — read-only after boot
src/
  Controllers/      HrController, AdminController, AlertController, EmailNotificationsController, …
  Services/         AlertService, ReconciliationService, EmailNotificationService, CoreEmailEvents, …
  Repositories/     Data access layer (one class per entity)
  Connectors/       ActiveDirectory/, CMP/, PKMS/, SDS/ (self-contained)
  Http/             Router, Response, Flash
  Security/         Session (CSRF, roles, login)
  Views/            Template renderer
  Database/         Connection singleton
modules/            99% of new functionality lives here — never touch core/ or src/
  {kebab-key}/      One directory per module; name must match module.json `key`
    module.json     Manifest (key, name, type, version, bootstrap, requires_role, enabled)
    *Module.php     Bootstrap — extends App\Core\Module; init() installs schema, register() wires contributions and email events
    *Controller.php Route handlers — extends BaseController; routes must be under /m/{key}/
    *Repository.php DB access — module-owned tables only; may read core tables freely
    install.sql     Idempotent schema; run automatically by init()
    templates/      index.php, new.php, detail.php, history.php
  leave-management/ Reference implementation (LOA governance, IT actions, custom email events, audit logging)
templates/
  admin/            Admin UI (alerts, reconciliation, matrix, email-notifications, …)
  hr/               HR workflow templates
  reporting/        Report templates
  people/           People directory and edit
  layout/           Shared header/footer
config/             Runtime config (database, email, compliance, alerts, ad, session, debug)
migrations/         Numbered SQL migrations (core schema only — module schema lives in modules/{key}/install.sql)
docs/               Pilot guide, quickstart guides, architecture, governance, troubleshooting
bin/                CLI scripts (migrate.php, reconcile.php, run-alerts.php, export-reports.php)
```

---

## Getting Started (Development)

```bash
# 1. Apply all migrations
php bin/migrate.php

# 2. Configure connections
cp config/database.php.example config/database.php   # set credentials
cp config/ad.php.example config/ad.php               # set LDAP settings
cp config/email.php.example config/email.php         # set SMTP relay + helpdesk address

# 3. Serve (via nginx/Apache or built-in for local dev)
php -S localhost:8080 -t public/

# 4. Run a connector import
# Via UI: /admin/connectors → Run Now
# Via CLI: php bin/reconcile.php (runs full reconciliation pipeline)

# 5. Review and tune email templates
# /admin/email-notifications — every event ships with a default Helpdesk template;
# add additional template groups (e.g. Management, Compliance) as needed.
```

---

## Governance Model

This system is the **source of truth for access rights and entitlements**. The HRIS remains the source of truth for identity and employment status. We deliberately maintain this separation for stronger controls and cleaner audit outcomes. See [docs/governance-model.md](docs/governance-model.md).

**Do not build:** performance evaluations, time & attendance, payroll, or discipline tracking. If a feature primarily serves HR processes rather than access governance, it is out of scope.

---

## Adding a New Connector

1. Create `src/Connectors/YourConnector/`
2. Implement `ConnectorInterface` in `YourConnectorConnector.php`
3. Add `config.php` with `default` values and `schema` fields for the admin UI
4. Add `migrations/001_initial.sql` for any connector-specific tables
5. Run `php bin/migrate.php`
6. Configure and run from `/admin/connectors`

## Adding a New Alert Type

1. Add the rule key to `config/alerts.php` under `rules`
2. Add a private `checkYourType(string $triggeredBy): array` method in `src/Services/AlertService.php`
3. Call it from `AlertService::detect()`

## Adding a New Email Event (from a Module)

1. In your module's `register()` method, call:
   ```php
   $this->registerEmailEvent($registry, 'my_event_key', [
       'label'                  => 'My Event',
       'description'            => 'Fired when …',
       'available_placeholders' => ['first_name', 'last_name', 'badge_number'],
       'default_groups' => [
           [
               'name'             => 'Helpdesk',
               'subject_template' => 'My Event - {{first_name}} {{last_name}}',
               'body_template'    => "Hi,\n\n{{first_name}} {{last_name}} …",
           ],
       ],
   ]);
   ```
2. From your controller, dispatch with `$this->dispatchEmailEvent('my_event_key', $data)`
3. Defaults are seeded on first boot. Admins manage subject/body/recipients at `/admin/email-notifications`.

See [modules/README.md](modules/README.md) for the full module authoring guide.

---

## Health Checks

| Check | URL | Expected |
|-------|-----|---------|
| App alive | `/health` | `200 OK` |
| Database connected | `/dbcheck` | `200 DB OK: <timestamp>` |

---

## Troubleshooting

See [docs/TROUBLESHOOTING.md](docs/TROUBLESHOOTING.md) for CLI log commands, how to enable debug logging, a log prefix dictionary, and diagnostics for common issues (email, reconciliation, connectors, LOA, alerts).

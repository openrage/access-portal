# KCC Access Portal — Project Context

## Core Information

- **Runtime:** PHP 8.3+ with `declare(strict_types=1)` throughout
- **Database:** PostgreSQL via PDO; Repository pattern for all data access
- **Architecture:** Custom lightweight Router → Controllers (extend `BaseController`) → PHP templates
- **Security:** CSRF protection on every form/AJAX action, role-based access (AD groups → portal roles), full audit logging
- **Email:** PHPMailer with native `mail()` fallback; SMTP relay at `config/email.php`

---

## Major Features — Completed

### HR Workflows
- New Hire, Transfer, Termination, Rehire with full validation, CSRF, and email notifications
- IT action logging per request (Grant, Revoke, Modify, Note, System Note)
- Bulk system action logging
- Termination 72-hour compliance SLA tracking with auto-flagging (`out_of_compliance`)
- Never Started workflow (new hire no-shows) with separate 72-hour revocation window
- HR Request detail view with full IT action timeline

### People Management
- Active People directory with search, pagination, CSV export, custom field support
- Terminated People list with one-click Rehire
- Custom fields (per-person, configurable types: text, date, boolean, select)
- Department management with job code associations
- Prox card tracking on people records

### Access Control Matrix
- Systems ↔ Job Codes (many-to-many) managed at `/admin/access-matrix`
- Drives both email notification content and reconciliation expected-access logic
- Admin management: add/edit/delete systems, job codes, and matrix entries

### Connector Framework
- Self-contained connectors in `src/Connectors/` (ActiveDirectory, CMP, PKMS, SDS)
- Each connector: `ConnectorInterface` implementation, `config.php`, `README.md`, `migrations/`
- Raw imports staged in `connector_imports` table; people table stays HR-managed
- Connector runs audit-logged and surfaced in admin UI with run history
- Group → System mappings at `/admin/connector-mappings` for reconciliation accuracy

### Reconciliation Engine
- Person-centric: for each person → job codes → expected systems → compare with actual connector data
- Confidence scoring, link status (`unlinked`, `linked`, `manually_linked`)
- Manual link/unlink, bulk link, service account flagging
- Ghost access detection (terminated person with active connector records)
- Full admin UI: filtering by source system, issue type, link status, search
- Audit logging for all reconciliation actions

### Reporting Suite (`/reports`)
- **HR Activity** — request counts, monthly trends, pending requests; CSV export
- **Employee Movement** — filterable list of all HR events; CSV export
- **Turnover** — hires/terminations/transfers with department breakdown; CSV export
- **Service Anniversaries** — milestone tracking (1, 5, 10, 15, 20, 25, 30 year); CSV export
- **HR Compliance** — out-of-compliance, never-started, pending, missing job codes/prox card/department; CSV export
- **Reconciliation Report** — full reconciliation data with issue filtering and enrichment; CSV export
- **Ghost Access Report** — terminated employees with active connector accounts; CSV export
- **Access Matrix Compliance** — job code coverage, system coverage, department compliance; CSV export
- **Audit Trail** — complete, filterable, exportable audit log
- **Compliance Dashboard** — ghost access with risk scoring (critical/high/medium/low), termination compliance metrics; CSV export

### Alerting System (`/admin/alerts`)
- Configurable rules in `config/alerts.php` (enable/disable per type, thresholds, email recipients, dedup window)
- Alert types: Ghost Access, Overdue Termination, High Reconciliation Drift, Never-Started New Hires, High Manual Interventions
- Alert history page with acknowledge/acknowledge-all, filter by type/severity/status/date
- AJAX acknowledgement with CSRF token rotation on every response
- Email notifications to configurable recipients on new alert generation
- Dedup suppression: skips re-alerting same type within configurable hours window
- Dashboard widget (red banner when unread, green "all clear" otherwise)
- Nav badge with unread count
- Extensible: add new alert types as private `checkXxx()` methods in `AlertService`
- Full audit logging for alert_generated, alert_acknowledged, alert_acknowledge_all, alert_run_manual

### User & Role Management
- Portal user records with `ad_roles` and `manual_roles` (JSONB)
- AD Group → Portal Role mappings managed at `/admin/ad-sync`
- Manual role overrides at `/admin/users`
- AD sync run history and logging
- Roles: `admin`, `hr`, `reports`, `auditor`, `viewer`

---

## Important Patterns

- Always extend `BaseController`
- Use `$this->render()`, `$this->checkCsrfToken()`, `$this->checkCsrfTokenForAjax()`, `$this->logAction()`
- AJAX endpoints return `csrf_token` in JSON response (token rotates on each validation)
- Repository pattern only — no raw SQL in controllers
- Audit all meaningful actions via `$this->logAction()` or `AuditLogRepository::logAction()`
- `Session::user()` returns `['username', 'displayname', 'roles', ...]`
- Welcome messages use `$user['displayname']`
- Alert detection: `AlertService::detect()` — add new types as private `checkXxx()` methods
- Config files in `config/` are the single source of truth for runtime settings

---

## Database Migration State

Migrations 001–031 applied. Migration 032 (`032_alerts.sql`) adds `alert_events` table.

Run `php bin/migrate.php` after any code pull. Already-applied migrations are skipped safely.

---

## Current Phase

**Production Pilot** — all core features complete and in active use.

**Alerting System** — complete (April 2026)

**Next Priorities**
- Scheduled/automated alert detection (cron job integration)
- Connector scheduling UI
- Access Certification campaigns (manager sign-off on access reviews)
- Segregation of Duties (SoD) rules engine

---

## LLM / Copilot Base Prompt

```
You are helping build the KCC Access Portal.

Project Context:
- PHP 8.3+ with declare(strict_types=1)
- PostgreSQL via PDO, Repository pattern
- Custom Router → BaseController → PHP templates
- CSRF on all forms; AJAX endpoints rotate and return csrf_token in response
- Audit logging via $this->logAction() or AuditLogRepository::logAction()
- Alert rules in config/alerts.php; detection in AlertService::detect()

Current file: [filename]
Task: [your task]

Follow existing patterns strictly. No explanations — output only code or minimal changes.
```

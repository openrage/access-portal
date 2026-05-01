# System Architecture Overview

## Design Principles
- Single core codebase
- Everything possible lives in modules (99% of new work)
- HRIS is upstream source of truth
- Configurable > Hardcoded — including notifications
- Auditability and traceability first

## Folder Structure
- `core/` → Module Engine, Module Registry, base Module class (protected)
- `modules/` → All extensions (hr, admin, report, feature, output)
- `config/flows/` → Declarative HR flow definitions (planned)
- `src/` → Web layer (Controllers, Repositories, Services) — keep thin

## Module Engine

`core/ModuleEngine.php` auto-discovers modules under `modules/{key}/module.json`, validates the manifest, instantiates the bootstrap class (must extend `App\Core\Module`), and lets it register contributions on a shared `ModuleRegistry`.

Boot order in `public/index.php`:
1. Core routes are registered.
2. `ModuleEngine::boot()` is called — modules register routes, menu items, dashboard widgets, report cards, **and email events**.
3. `ModuleEngine::applyRoutes($router)` attaches module routes to the Router.
4. The `EmailNotificationService` syncs registered email events into the database, seeding defaults for any new event keys.

Sandbox guarantees enforced by the registry:
- Module routes must live under `/m/{module-key}/` and cannot start with reserved core prefixes (`/admin`, `/hr`, `/people`, `/reports`, `/login`, `/logout`, `/me`, `/health`, `/dbcheck`, `/api`).
- The registry only accepts mutations during a module's `register()` call (a context guard rejects all other writes).
- Failed modules are skipped and logged — they cannot crash the request.

### Contribution Points

| Type | Where it appears |
|------|------------------|
| Menu item (`addMenuItem`)     | HR / Admin / Reports dropdown in the top nav, role-gated |
| Route (`addRoute`)            | Wired into the existing `App\Http\Router`, `/m/{key}/...` only |
| Widget (`addWidget`)          | Home dashboard "Modules" section, role-gated |
| Report type (`addReportType`) | Card on `/reports` page, role-gated |
| Email event (`addEmailEvent`) | Seeded into the configurable email system, admin-editable at `/admin/email-notifications` |

### Module File Layout

A production module typically contains:

```
modules/{key}/
  module.json            — manifest (required)
  {Bootstrap}.php        — extends App\Core\Module; calls require_once on sibling files,
                           runs install.sql in init(), registers routes + email events in register()
  {Key}Controller.php    — extends App\Controllers\BaseController; route handlers as
                           instance methods; dispatches email events via dispatchEmailEvent()
  {Key}Repository.php    — PDO-based data access; module-owned tables only
  {Key}EmailContext.php  — (optional) holds default email body templates as plain heredocs
  install.sql            — CREATE TABLE IF NOT EXISTS … run idempotently by init()
  templates/
    index.php            — list / dashboard view
    new.php              — creation form
    detail.php           — detail / action view
    history.php          — report / historical view
```

The bootstrap's `init()` runs `install.sql` on every boot (idempotent via `IF NOT EXISTS`) so modules are self-installing. The bootstrap's `register()` `require_once`s sibling PHP files before registering handlers, since the module directory is not on the Composer autoload path.

### Module-Owned Tables

Each module manages its own schema. Core tables (`people`, `hr_requests`, `job_codes`, `systems`, etc.) are read-only from modules. Modules write only to tables they own.

| Module | Table(s) |
|--------|----------|
| `leave-management` | `loa_events`, `loa_system_actions` |

Author guide: [modules/README.md](../modules/README.md). Reference implementation: `modules/leave-management/`.

## Configurable Email Notification System

All outbound email — core HR events plus any module-defined events — flows through `App\Services\EmailNotificationService`.

### Architecture

```
Controller
  └─ dispatchEmailEvent('event_key', $data)
       └─ EmailNotificationService::dispatch
            ├─ EmailEventRepository::find('event_key')
            ├─ For each enabled template_group:
            │    ├─ render subject_template (mustache-style placeholders)
            │    ├─ render body_template
            │    └─ send via PHPMailer (fallback: native mail())
            └─ logs success/failure with === EMAIL prefix
```

### Concepts

- **Event** — a key like `new_hire`, `termination`, `loa_submitted`. Registered in code; persisted in `email_events`.
- **Template Group** — one of N independent (subject, body, recipients) sets per event. Persisted in `email_template_groups`. Allows the same event to fan out to different audiences with different content.
- **Recipients** — per-template-group list of `to`/`cc`/`bcc` addresses.
- **Default seeding** — defaults from `addEmailEvent()` are inserted into the database the first time a new event key is seen. Subsequent admin edits are never overwritten.
- **Source** — events are tagged `core` (from `CoreEmailEvents`) or `module:{key}` (from a module's `register()`).

### Core Events

`App\Services\CoreEmailEvents` defines: `new_hire`, `transfer`, `termination`, `rehire`, `never_started`. These are seeded automatically on first boot.

### Module Events

A module registers events in its `register()` method:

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
            'recipients'       => [
                ['email' => 'helpdesk@example.com', 'type' => 'to'],
            ],
        ],
    ],
]);
```

Once registered, the event appears in `/admin/email-notifications` alongside core events and is fully admin-editable.

### Template Engine

Lightweight, dependency-free:

- `{{placeholder}}` — substitutes from the dispatch `$data` array
- `{{#if field}}…{{/if}}` — renders block only if `field` is non-empty
- All values escaped for plain-text email bodies

### Admin UI

`/admin/email-notifications`:
- Lists all events (core and module) with enabled/disabled toggle
- Edit subject, body, and recipient list per template group
- Add/remove additional template groups per event
- Shows the available placeholder list for each event

## Reporting Layer

All reports live in `src/Controllers/ReportingController.php` + `src/Repositories/ReportingRepository.php` and render under `templates/reporting/`.

| Route | Description |
|-------|-------------|
| `/reports/executive` | Executive Summary — cross-report KPI dashboard with Chart.js charts |
| `/reports/turnover` | Hires/terminations by period and department with monthly bar chart |
| `/reports/hr-activity` | Request counts by type with monthly activity chart |
| `/reports/employee-movement` | Transfers/terminations/rehires with date quick-picks |
| `/reports/hr-compliance` | SLA compliance, missing data flags |
| `/reports/ghost-access` | Terminated employees with active connector accounts |
| `/reports/reconciliation` | Full connector-to-person matching results |
| `/reports/access-matrix` | Job code coverage and system utilization |
| `/reports/audit-trail` | Append-only audit log, fully filterable |
| `/reports/compliance` | Ghost compliance dashboard with risk scoring |

Modules can contribute their own report cards via `addReportType()` — the Leave Management module contributes `/m/leave-management/history`.

Charts use Chart.js loaded from CDN — no local bundle required.

Scheduled exports: `bin/export-reports.php` writes date-stamped CSVs to `storage/reports/{YYYY-MM-DD}/` and is designed for unattended cron execution.

## Observability

Configurable debug logging via `config/debug.php`:

```php
'debug_enabled' => false,
'log_level'     => 'error',   // error | warning | info | debug
'log_path'      => '/var/log/php8.3-fpm.log',
```

All portal log lines carry stable prefixes (`[KCC-PORTAL]`, `=== EMAIL`, `=== RECONCILIATION`, `=== LOA`, `=== ALERT`, `=== CONNECTOR`) for easy `grep`-based diagnosis. See [TROUBLESHOOTING.md](TROUBLESHOOTING.md) for the full prefix dictionary.

## Future Vision

- Configurable HR flows (YAML + eventual visual designer)
- Strong modular system (this iteration: routes, menu, widgets, reports, email events)
- Access Certification campaigns
- Segregation of Duties rules engine
- Focused on governance value, not HR breadth

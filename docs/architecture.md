# System Architecture Overview

## Design Principles
- Single core codebase
- Everything possible lives in modules (99% of new work)
- HRIS is upstream source of truth
- Configurable > Hardcoded
- Auditability and traceability first

## Folder Structure (Target)
- `core/` → Module Engine, Module Registry, base Module class (protected)
- `modules/` → All extensions (hr, admin, report, feature, output)
- `config/flows/` → Declarative HR flow definitions
- `src/` → Web layer (Controllers, Repositories, etc.) — keep thin

## Module Engine

`core/ModuleEngine.php` auto-discovers modules under `modules/{key}/module.json`, validates the manifest, instantiates the bootstrap class (must extend `App\Core\Module`), and lets it register contributions on a shared `ModuleRegistry`.

Boot order in `public/index.php`:
1. Core routes are registered.
2. `ModuleEngine::boot()` is called — modules register routes, menu items, dashboard widgets, and report cards.
3. `ModuleEngine::applyRoutes($router)` attaches module routes to the Router.

Sandbox guarantees enforced by the registry:
- Module routes must live under `/m/{module-key}/` and cannot start with reserved core prefixes (`/admin`, `/hr`, `/people`, `/reports`, `/login`, `/logout`, `/me`, `/health`, `/dbcheck`, `/api`).
- The registry only accepts mutations during a module's `register()` call (a context guard rejects all other writes).
- Failed modules are skipped and logged — they cannot crash the request.

Contribution points:

| Type | Where it appears |
|------|------------------|
| Menu item (`addMenuItem`) | HR / Admin / Reports dropdown in the top nav, role-gated |
| Route (`addRoute`)        | Wired into the existing `App\Http\Router`, `/m/{key}/...` only |
| Widget (`addWidget`)      | Home dashboard "Modules" section, role-gated |
| Report type (`addReportType`) | Card on `/reports` page, role-gated |

### Module File Layout

A production module typically contains:

```
modules/{key}/
  module.json            — manifest (required)
  {Bootstrap}.php        — extends App\Core\Module; calls require_once on sibling files,
                           runs install.sql in init(), registers routes in register()
  {Key}Controller.php    — extends App\Controllers\BaseController; route handlers as
                           instance methods; owns renderModule() for module-scoped templates
  {Key}Repository.php    — PDO-based data access; module-owned tables only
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
| `leave-management` | `loa_events` |

Author guide: [modules/README.md](../modules/README.md). Reference implementation: `modules/leave-management/`.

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

Charts use Chart.js loaded from CDN — no local bundle required.

Scheduled exports: `bin/export-reports.php` writes date-stamped CSVs to `storage/reports/{YYYY-MM-DD}/` and is designed for unattended cron execution.

## Future Vision
- Configurable HR flows (YAML + eventual visual designer)
- Strong modular system
- Focused on governance value, not HR breadth
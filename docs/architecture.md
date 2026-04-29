# System Architecture Overview

## Design Principles
- Single core codebase
- Everything possible lives in modules (99% of new work)
- HRIS is upstream source of truth
- Configurable > Hardcoded
- Auditability and traceability first

## Folder Structure (Target)
- `core/` → Engine, Registry, HRFlowEngine (protected)
- `modules/` → All extensions (system, hr, report, feature, output)
- `config/flows/` → Declarative HR flow definitions
- `src/` → Web layer (Controllers, Repositories, etc.) — keep thin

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
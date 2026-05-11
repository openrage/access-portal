# System Architecture Overview

## Design Principles
- Single core codebase
- Everything possible lives in modules (99% of new work)
- HRIS is upstream source of truth
- Configurable > Hardcoded — including notifications
- Auditability and traceability first
- Tenant isolation is non-negotiable in the new SaaS architecture

## Folder Structure
- `core/` → Module Engine, Module Registry, base Module class (protected)
- `modules/` → All extensions (hr, admin, report, feature, output)
- `config/flows/` → Declarative HR flow definitions (planned)
- `src/` → Web layer (Controllers, Repositories, Services) — keep thin
- `agent/` → On-prem Universal Connector Agent (separate codebase, separate composer.json)
- `schemas/connector-contract/` → Versioned SDC schemas (Phase 1)
- `migrations/saas/` → New SaaS-architecture database migrations (PostgreSQL + RLS)

## Connector Framework (New SaaS Architecture)

> **Note on the pilot:** Pilot connectors in `src/Connectors/` remain in
> service for the existing single-tenant deployment per
> `ACHITECTURE_CHECKPOINT.md`. The architecture below describes the new
> SaaS system. The pilot codebase is not modified by the new connector
> framework; the two systems run side-by-side during transition.

The new framework is a three-layer model with a hard trust boundary
between layers 1 and 2:

```
[ Customer network ]                  [ SaaS perimeter ]
+-------------------+   mTLS + AEAD   +------------------+
|  On-prem Agent    | --------------> | Ingress Gateway  |
|  (agent/)         |  SDC envelope   | (src/Ingress/)   |
+-------------------+                 +--------+---------+
                                                |
                                                v
                                       +-------------------+
                                       |   SaaS Core       |
                                       |  (src/Connectors/ |
                                       |    Normalization/ |
                                       |   src/Services/)  |
                                       +-------------------+
```

### Layer 1 — On-Prem Universal Connector Agent (`agent/`)

A separate PHP 8.3 codebase shipped to the customer network. The Agent:

- Extracts from local sources (Active Directory, SQL, CSV, REST) using
  source-type-generic adapters under `agent/src/Sources/`.
- Sanitizes per the SDC contract: hard denylist (passwords, hashes,
  security descriptors, Kerberos tickets, session tokens, biometric data,
  raw SIDs) is applied before per-source allowlist.
- Hashes identity hint fields with a per-Agent salt before transmission.
- Encrypts envelopes with AES-256-GCM under an ephemeral DEK wrapped to
  the tenant's KMS public key.
- Ships envelopes via mTLS to the SaaS Ingress Gateway. Permanent
  rejections go to a local DLQ; transient errors retry with exponential
  backoff.
- Knows nothing about the access matrix, governance logic, or other
  tenants. It is a single-tenant artifact.

### Layer 2 — Ingress Gateway (`src/Ingress/`)

The SaaS-side endpoint that receives Agent envelopes. Stateless and fast:

- mTLS authentication via `AgentAuthenticator` (cert fingerprint lookup
  in `agent_registrations`).
- Schema validation against `schemas/connector-contract/v1/` —
  current major and N-1 only; older rejected with HTTP 410.
- Payload-hash verification (RFC 8785 JCS canonicalization +
  SHA-256).
- Tenant-binding validation: envelope.tenant_id must match the
  authenticated agent's tenant.
- Decryption via tenant-bound KMS adapter (`KmsAdapter`).
- Enqueue to `ingress_queue` with HTTP 202 + `gateway_ack_id`.
- Enrollment endpoint: one-time tokens exchanged for client cert and
  wrapped data key (`EnrollmentController`).
- Every error is RFC 7807 `application/problem+json`. Every log line
  carries the `=== INGRESS` prefix; payload contents are never logged.

### Layer 3 — SaaS Core Normalization (`src/Connectors/Normalization/`)

Background workers consume `ingress_queue` and turn SDC records into
domain objects (`Identity`, `Account`, `EntitlementGrant`):

- `IngressWorker` claims rows via `SELECT ... FOR UPDATE SKIP LOCKED`,
  establishes a `TenantContext` from `tenant_id`, and calls
  `RecordNormalizer::normalize()`.
- `IdentityResolver` matches incoming records against existing
  identities using tenant-configurable rules (employee_id_hash,
  email_hash, optional fuzzy name+DOB).
- Unmatched accounts are stored with `identity_id = NULL` and surface
  as **orphan accounts** in reconciliation.
- Entitlement diffs are computed against existing grants; new grants
  are inserted, removed grants are tombstoned (`removed_at`).
- All writes go through `TenantScopedRepository` subclasses
  (constructor takes `TenantContext`, `PDO`, PSR-3 `LoggerInterface`).
  Reads include `WHERE tenant_id = :tenant_id` even when RLS would
  catch a missing predicate.

### Reconciliation (`src/Services/Saas/ReconciliationService.php`)

The new SaaS reconciliation service (under the `App\Services\Saas`
namespace) consumes `entitlement_grants` rather than the pilot's raw
`connector_imports`. The pilot's `src/Services/ReconciliationService.php`
remains in service for the existing single-tenant deployment and is not
modified by this work. For every identity in the tenant: derive expected
entitlements from job codes via the access matrix, load actual
entitlements via the account joins, classify each gap as
`missing` / `extra` / `ghost` / `orphan` / `ok`, and persist findings
to `reconciliation_results`.

### Cross-Tenant View (`src/Org/`)

Org-level rollups are implemented as **fan-out** over tenant-scoped
queries — never as a single cross-tenant query. The hard rule and the
reviewer checklist live in `cross-tenant-view.md`.

### Reference Documents

- [`docs/architecture/connector-contract-v1.md`](architecture/connector-contract-v1.md) — Standardized Data Contract (SDC) v1: envelope schema, record schema, field-stripping rules, identity hashing.
- [`docs/architecture/contract-versioning.md`](architecture/contract-versioning.md) — SemVer policy, Gateway acceptance window, deprecation timeline, Agent migration path.
- [`docs/architecture/tenant-isolation.md`](architecture/tenant-isolation.md) — Three-layer tenant isolation: TenantContext, TenantScopedRepository, PostgreSQL RLS. Reviewer checklist for any new repository.
- [`docs/architecture/cross-tenant-view.md`](architecture/cross-tenant-view.md) — Org-level fan-out pattern. The hard rule that no SQL statement spans more than one tenant.
- [`docs/architecture/threat-model.md`](architecture/threat-model.md) — STRIDE-format threat model and pre-onboarding security checklist.
- [`docs/architecture/operational-runbook.md`](architecture/operational-runbook.md) — Key rotation, agent revocation, queue triage, escalation paths.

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

All portal log lines carry stable prefixes (`[KCC-PORTAL]`, `=== EMAIL`, `=== RECONCILIATION`, `=== LOA`, `=== ALERT`, `=== CONNECTOR`, and the new SaaS prefixes `=== INGRESS`, `=== AGENT`, `=== NORMALIZE`, `=== ORG`) for easy `grep`-based diagnosis. See [TROUBLESHOOTING.md](TROUBLESHOOTING.md) and [`docs/architecture/operational-runbook.md`](architecture/operational-runbook.md) for the full prefix dictionary.

## Future Vision

- Configurable HR flows (YAML + eventual visual designer)
- Strong modular system (this iteration: routes, menu, widgets, reports, email events)
- Access Certification campaigns
- Segregation of Duties rules engine
- Focused on governance value, not HR breadth
- Multi-tenant SaaS rollout per `ACHITECTURE_CHECKPOINT.md`

# modules/ — Module Authoring Guide

99% of new functionality should live here. The core stays thin and protected; modules contribute routes, menu items, dashboard widgets, report cards, **and email events** through the Module Engine.

## Governance Boundary

Before writing a module, re-read [../docs/governance-model.md](../docs/governance-model.md). If a feature is primarily an HR workflow rather than access governance, **do not build it as a module here**. Pull data from HRIS via a connector instead.

## Module Layout

```
modules/
  {kebab-case-key}/
    module.json                 (manifest — required)
    {Bootstrap}.php             (class extends App\Core\Module — required)
    {Key}Controller.php         (route handlers — extends BaseController)
    {Key}Repository.php         (DB access — module-owned tables only)
    {Key}EmailContext.php       (optional — body templates as plain heredocs)
    install.sql                 (schema — run idempotently by init())
    config.php                  (optional — module-local config)
    templates/
      index.php                 (list / active view)
      new.php                   (creation form)
      detail.php                (detail / action view)
      history.php               (historical / report view)
```

The directory name MUST match `module.json`'s `key` field.

> **Note on autoloading:** The `modules/` directory is not on the Composer PSR-4 map. The bootstrap file is `require_once`'d by the Module Engine. It is responsible for `require_once`'ing any sibling files (controller, repository, email context) at the top of `init()` and `register()`.

## Manifest (`module.json`)

```json
{
    "key": "leave-management",
    "name": "Leave Management",
    "type": "hr",
    "version": "1.0.0",
    "description": "What this module does and why.",
    "bootstrap": "LeaveManagementModule",
    "requires_role": "hr",
    "enabled": true
}
```

| Field | Required | Description |
|-------|----------|-------------|
| `key`           | yes | kebab-case, must match directory name |
| `name`          | yes | human label |
| `type`          | yes | `hr` \| `admin` \| `report` \| `feature` \| `output` |
| `version`       | yes | semver |
| `bootstrap`     | yes | class name extending `App\Core\Module` |
| `requires_role` | no  | default role-gate for all menu items / widgets / report cards (`hr`, `admin`, `reports`). Routes still need to enforce role checks themselves. |
| `enabled`       | no  | default `true` — set `false` to disable without deleting |
| `description`   | no  | shown in module listings |

## Bootstrap Class

The bootstrap is kept thin: `init()` installs the schema, `register()` loads sibling files and wires up contributions (routes, menu, widgets, report cards, email events).

```php
<?php
declare(strict_types=1);
namespace Modules\MyModule;

use App\Core\Module;
use App\Core\ModuleRegistry;
use App\Database\Connection;

final class MyModuleModule extends Module
{
    public function init(): void
    {
        require_once __DIR__ . '/MyModuleRepository.php';
        try {
            $pdo = Connection::pdo(require __DIR__ . '/../../config/database.php');
            $pdo->exec((string) file_get_contents(__DIR__ . '/install.sql'));
        } catch (\Throwable $e) {
            error_log('MyModule schema init failed: ' . $e->getMessage());
        }
    }

    public function register(ModuleRegistry $registry): void
    {
        require_once __DIR__ . '/MyModuleRepository.php';
        require_once __DIR__ . '/MyModuleController.php';

        // Routes (must live under /m/{key}/)
        $registry->addRoute('GET',  '/m/my-module',      [MyModuleController::class, 'index'],   'hr');
        $registry->addRoute('GET',  '/m/my-module/new',  [MyModuleController::class, 'newForm'], 'hr');
        $registry->addRoute('POST', '/m/my-module/new',  [MyModuleController::class, 'newSubmit'], 'hr');

        // Menu, widget, report card
        $registry->addMenuItem('hr', [
            'label' => 'My Module',
            'url'   => '/m/my-module',
            'icon'  => '&#9733;',
        ]);
        $registry->addWidget('my-module-widget',
            fn() => '<a href="/m/my-module">Open &rsaquo;</a>', 'home', 'hr');
        $registry->addReportType('my-module-history', [
            'label'       => 'My Module History',
            'url'         => '/m/my-module/history',
            'description' => 'Audit trail of my module events.',
            'icon'        => '&#9733;',
        ]);

        // Email event — fully admin-editable at /admin/email-notifications
        $this->registerEmailEvent($registry, 'my_module_event', [
            'label'                  => 'My Module Event',
            'description'            => 'Fired when …',
            'available_placeholders' => ['first_name', 'last_name', 'badge_number', 'effective_date'],
            'default_groups' => [
                [
                    'name'             => 'Helpdesk',
                    'subject_template' => 'My Module - {{first_name}} {{last_name}}',
                    'body_template'    => "Hi,\n\n{{first_name}} {{last_name}} ({{badge_number}}) …",
                ],
            ],
        ]);
    }
}
```

## Controller Pattern

Route handlers live in a dedicated controller that extends `BaseController`. This gives access to `getPdo()`, `requireHrOrAdmin()`, `checkCsrfToken()`, `logAction()`, `exportCsvWithMeta()`, `dispatchEmailEvent()`, and all other base helpers.

Add a `renderModule()` method to serve module-owned templates — **name the HTTP status parameter something other than `$status`** to avoid collision with template variables:

```php
<?php
declare(strict_types=1);
namespace Modules\MyModule;

use App\Controllers\BaseController;
use App\Http\Response;

final class MyModuleController extends BaseController
{
    private function repo(): MyModuleRepository
    {
        return new MyModuleRepository($this->getPdo());
    }

    private function renderModule(string $name, array $data = [], int $httpStatus = 200): Response
    {
        $path = __DIR__ . '/templates/' . $name . '.php';
        extract($data, EXTR_SKIP);
        ob_start();
        require __DIR__ . '/../../templates/layout/header.php';
        require $path;
        require __DIR__ . '/../../templates/layout/footer.php';
        return new Response($httpStatus, ['Content-Type' => 'text/html; charset=utf-8'], (string) ob_get_clean());
    }

    public function newSubmit(): Response
    {
        $this->requireHrOrAdmin();
        $this->checkCsrfToken('/m/my-module/new');

        $event = $this->repo()->create($_POST);
        $this->logAction('my_module_created', ['id' => $event['id']]);

        // Fire the configurable email event
        $this->dispatchEmailEvent('my_module_event', [
            'first_name'     => $event['first_name'],
            'last_name'      => $event['last_name'],
            'badge_number'   => $event['badge_number'],
            'effective_date' => $event['effective_date'],
        ]);

        return $this->redirect('/m/my-module');
    }
}
```

> **`$httpStatus` not `$status`:** Templates often declare `$status = $row['status']`. Since `require` shares scope with the calling method, naming the parameter `$httpStatus` prevents it from being overwritten before `new Response($httpStatus, ...)` is called.

## Email Events — Plug-and-Play Notifications

Modules are first-class citizens of the email notification system. Any event your module wants to notify on should be registered as an email event — never hard-code recipients or templates in module code.

### Why Register?

- Subject, body, and recipient list become admin-editable at `/admin/email-notifications`
- Defaults are seeded only on first boot — admin edits survive deploys
- One event can fan out to multiple template groups (e.g., a detailed Helpdesk template + a one-line Management summary) without code changes
- Failures are logged with the standard `=== EMAIL` prefix, easy to diagnose with `grep`

### Registering

In your bootstrap's `register()`:

```php
$this->registerEmailEvent($registry, 'my_event_key', [
    'label'                  => 'Human-readable label for the admin UI',
    'description'            => 'Short description of when this fires',
    'available_placeholders' => ['first_name', 'last_name', 'badge_number'],
    'default_groups' => [
        [
            'name'             => 'Helpdesk',
            'subject_template' => 'Subject with {{first_name}}',
            'body_template'    => "Body with {{first_name}} {{last_name}}.",
            'recipients'       => [
                // Optional — if omitted, uses helpdesk_email from config/email.php
                ['email' => 'helpdesk@example.com', 'type' => 'to'],
            ],
        ],
    ],
]);
```

| Field | Required | Description |
|-------|----------|-------------|
| `label` | yes | Shown in admin UI |
| `description` | no | Shown in admin UI |
| `available_placeholders` | yes | Array of placeholder names — shown in admin UI as a hint |
| `default_groups` | yes | At least one template group |
| `default_groups[].name` | yes | Display name for the group (e.g., "Helpdesk", "Management") |
| `default_groups[].subject_template` | yes | Subject with `{{placeholder}}` and `{{#if …}}` syntax |
| `default_groups[].body_template` | yes | Body with `{{placeholder}}` and `{{#if …}}` syntax |
| `default_groups[].recipients` | no | Array of `['email' => ..., 'type' => 'to'\|'cc'\|'bcc']`. Defaults to the configured helpdesk address if omitted. |
| `enabled` | no | default `true` |

### Event Key Conventions

- `snake_case`, lowercase, starts with a letter
- Prefix with the module domain (e.g., `loa_submitted`, not `submitted`)
- Stable for the life of the module — renaming an event leaves orphan rows in `email_events`

### Dispatching

From any controller method:

```php
$this->dispatchEmailEvent('my_event_key', [
    'first_name'   => $employee['first_name'],
    'last_name'    => $employee['last_name'],
    'badge_number' => $employee['badge_number'],
    // ...any placeholder values referenced in templates
]);
```

The dispatcher iterates each enabled template group for the event and sends one email per group, using that group's own subject, body, and recipient list. PHPMailer is tried first; failures fall back to native `mail()`. All paths log under `=== EMAIL`.

### Template Syntax

- `{{placeholder}}` — substitutes from the `$data` array passed to `dispatchEmailEvent()`
- `{{#if field}}…{{/if}}` — block renders only if `field` is non-empty (string/array/non-zero)
- Whitespace inside templates is preserved verbatim

### Defaults vs. Live Data

Defaults from `default_groups` are inserted into the `email_events` / `email_template_groups` tables the **first time** the system sees the event key. After that, the database is the source of truth — admin edits in `/admin/email-notifications` are never overwritten by deploys, and changes to your code's defaults will not propagate to existing installations.

To roll out an updated default to existing installs, change the event key (treat it as a new event) or guide the admin to update the template manually.

## Rules of the Sandbox

1. **Routes must be under `/m/{key}/`** — the registry rejects anything else.
2. **Core paths are reserved** — you cannot register against `/admin`, `/hr`, `/people`, `/reports`, `/login`, `/logout`, `/health`, `/dbcheck`, `/me`, `/api`.
3. **Registration only inside `register()`** — calling `addRoute()`, `addEmailEvent()`, etc. outside throws.
4. **Role enforcement** — `requires_role` filters what users see. Your route handlers must still enforce role checks (use `requireHrOrAdmin()` or `Session::hasRole()`).
5. **No core modifications** — never edit files under `core/` or `src/` from a module.
6. **Audit your own actions** — modules that mutate data must call `$this->logAction()` (inherited from `BaseController`) for every state-changing operation.
7. **Module-owned tables only** — repositories may only write to tables the module created. Read from core tables (`people`, `job_codes`, `systems`, etc.) freely, but never mutate them.
8. **Email events use `dispatchEmailEvent()`** — never call PHPMailer or `mail()` directly from a module. Always go through the configurable system.

## Reference Implementation

`modules/leave-management/` is the canonical production example. It demonstrates:

- Self-installing schema via `install.sql` + `init()`
- Separate controller (`LeaveController`), repository (`LeaveEventRepository`), and email-context helper (`LeaveEmailContext`)
- All five contribution types: route, menu item, widget, report card, **and email events**
- Two custom email events (`loa_submitted`, `loa_returned`) admin-editable at `/admin/email-notifications`
- CSRF-protected POST handlers with validation and flash messages
- Full audit logging on every state transition (`loa_submitted`, `loa_started`, `loa_returned`, `loa_cancelled`)
- Access Matrix integration — live lookup of affected systems at submission time
- Per-system suspension/restoration checklist for IT
- CSV export with metadata header via `exportCsvWithMeta()`

Read its `LeaveManagementModule.php` end-to-end before writing your own module — every pattern in this guide is illustrated there.

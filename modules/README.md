# modules/ — Module Authoring Guide

99% of new functionality should live here. The core stays thin and protected; modules contribute routes, menu items, dashboard widgets, and report cards through the Module Engine.

## Governance Boundary

Before writing a module, re-read [docs/governance-model.md](../docs/governance-model.md). If a feature is primarily an HR workflow rather than access governance, **do not build it as a module here**. Pull data from HRIS via a connector instead.

## Module Layout

```
modules/
  {kebab-case-key}/
    module.json                 (manifest — required)
    {Bootstrap}.php             (class extends App\Core\Module — required)
    {Key}Controller.php         (route handlers — extends BaseController)
    {Key}Repository.php         (DB access — module-owned tables only)
    install.sql                 (schema — run idempotently by init())
    templates/
      index.php                 (list / active view)
      new.php                   (creation form)
      detail.php                (detail / action view)
      history.php               (historical / report view)
```

The directory name MUST match `module.json`'s `key` field.

> **Note on autoloading:** The `modules/` directory is not on the Composer PSR-4 map. The bootstrap file is `require_once`'d by the Module Engine. It is responsible for `require_once`'ing any sibling files (controller, repository) at the top of `init()` and `register()`.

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

The bootstrap is kept thin: `init()` installs the schema, `register()` loads sibling files and wires up contributions.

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

        $registry->addRoute('GET',  '/m/my-module',      [MyModuleController::class, 'index'], 'hr');
        $registry->addRoute('GET',  '/m/my-module/new',  [MyModuleController::class, 'newForm'], 'hr');
        $registry->addRoute('POST', '/m/my-module/new',  [MyModuleController::class, 'newSubmit'], 'hr');

        $registry->addMenuItem('hr', [
            'label' => 'My Module',
            'url'   => '/m/my-module',
            'icon'  => '&#9733;',
        ]);

        $registry->addWidget('my-module-widget', fn() => '<a href="/m/my-module">Open &rsaquo;</a>', 'home', 'hr');

        $registry->addReportType('my-module-history', [
            'label'       => 'My Module History',
            'url'         => '/m/my-module/history',
            'description' => 'Audit trail of my module events.',
            'icon'        => '&#9733;',
        ]);
    }
}
```

## Controller Pattern

Route handlers live in a dedicated controller that extends `BaseController`. This gives access to `getPdo()`, `requireHrOrAdmin()`, `checkCsrfToken()`, `logAction()`, `exportCsvWithMeta()`, and all other base helpers.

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

    public function index(): Response
    {
        $this->requireHrOrAdmin();
        $rows = $this->repo()->listAll();
        return $this->renderModule('index', compact('rows'));
    }
}
```

> **`$httpStatus` not `$status`:** Templates often declare `$status = $row['status']`. Since `require` shares scope with the calling method, naming the parameter `$httpStatus` prevents it from being overwritten before `new Response($httpStatus, ...)` is called.

## Rules of the Sandbox

1. **Routes must be under `/m/{key}/`** — the registry rejects anything else.
2. **Core paths are reserved** — you cannot register against `/admin`, `/hr`, `/people`, `/reports`, `/login`, `/logout`, `/health`, `/dbcheck`, `/me`, `/api`.
3. **Registration only inside `register()`** — calling `addRoute()` etc. outside throws.
4. **Role enforcement** — `requires_role` filters what users see. Your route handlers must still enforce role checks (use `requireHrOrAdmin()` or `Session::hasRole()`).
5. **No core modifications** — never edit files under `core/` or `src/` from a module.
6. **Audit your own actions** — modules that mutate data must call `$this->logAction()` (inherited from `BaseController`) for every state-changing operation.
7. **Module-owned tables only** — repositories may only write to tables the module created. Read from core tables (`people`, `job_codes`, `systems`, etc.) freely, but never mutate them.

## Reference Implementation

`modules/leave-management/` is the canonical production example. It demonstrates:

- Self-installing schema via `install.sql` + `init()`
- Separate controller (`LeaveController`) and repository (`LeaveEventRepository`)
- All four contribution types: route, menu item, widget, report card
- CSRF-protected POST handlers with validation and flash messages
- Full audit logging on every state transition (`loa_submitted`, `loa_approved`, `loa_started`, `loa_returned`, `loa_cancelled`)
- Access Matrix integration — live lookup of affected systems at submission time
- CSV export with metadata header via `exportCsvWithMeta()`

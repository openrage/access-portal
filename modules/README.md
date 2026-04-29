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
    templates/                  (optional — module-owned views)
    migrations/                 (optional — module-owned schema, run via bin/migrate.php)
```

The directory name MUST match `module.json`'s `key` field.

## Manifest (`module.json`)

```json
{
    "key": "leave-management",
    "name": "Leave Management",
    "type": "hr",
    "version": "0.1.0",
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

```php
<?php
namespace Modules\LeaveManagement;

use App\Core\Module;
use App\Core\ModuleRegistry;

final class LeaveManagementModule extends Module
{
    public function register(ModuleRegistry $registry): void
    {
        // Routes — must live under /m/{key}/
        $registry->addRoute('GET', '/m/leave-management', [self::class, 'index'], 'hr');

        // Menu item (hr | admin | reports)
        $registry->addMenuItem('hr', [
            'label' => 'Leave of Absence',
            'url'   => '/m/leave-management',
            'icon'  => '⏱',
        ]);

        // Dashboard widget
        $registry->addWidget('loa-overview', fn() => '<strong>LOA</strong> widget HTML', 'home', 'hr');

        // Report card on /reports
        $registry->addReportType('leave-history', [
            'label'       => 'Leave History',
            'url'         => '/m/leave-management',
            'description' => 'Historical LOA events.',
        ]);
    }
}
```

## Rules of the Sandbox

1. **Routes must be under `/m/{key}/`** — the registry rejects anything else.
2. **Core paths are reserved** — you cannot register against `/admin`, `/hr`, `/people`, `/reports`, `/login`, `/logout`, `/health`, `/dbcheck`, `/me`, `/api`.
3. **Registration only inside `register()`** — calling `addRoute()` etc. outside throws.
4. **Role enforcement** — `requires_role` filters what users see. Your route handlers must still enforce role checks (use `Session::hasRole()` or controller helpers).
5. **No core modifications** — never edit files under `core/` or `src/` from a module.
6. **Audit your own actions** — modules that mutate data should call the audit log directly via `App\Repositories\AuditLogRepository`.

## Example Module

See `modules/leave-management/` for a complete working example demonstrating all four registration types (route, menu item, widget, report card).

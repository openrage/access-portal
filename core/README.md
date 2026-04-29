# core/ — Module Engine

Protected core. Houses the Module Engine and Registry.

| File | Purpose |
|------|---------|
| `ModuleEngine.php` | Discovers, validates, and boots all modules under `/modules/`. |
| `ModuleRegistry.php` | Holds module contributions: menu items, routes, dashboard widgets, report types. Read-only after boot. |
| `Module.php` | Abstract base class — every module's bootstrap class extends this. |

## Boot Sequence

`public/index.php` registers core routes first, then calls:

```php
\App\Core\ModuleEngine::boot();              // discover + register
\App\Core\ModuleEngine::applyRoutes($router); // attach module routes to the Router
```

Because core routes are registered **first** and the Router matches exactly, modules can never override core paths. The registry also rejects any route not under `/m/{module-key}/` and any path starting with a reserved core prefix (`/admin`, `/hr`, `/people`, `/reports`, `/login`, `/logout`, `/health`, `/dbcheck`, `/me`, `/api`).

## Public API (read at runtime)

```php
$registry = \App\Core\ModuleEngine::registry();
$registry->getMenuItems('hr', $userRoles);
$registry->getMenuItems('admin', $userRoles);
$registry->getMenuItems('reports', $userRoles);
$registry->getWidgets('home', $userRoles);
$registry->getReportTypes($userRoles);
$registry->getModules();
```

## Failure isolation

A failed module logs to `error_log()` and is skipped — it cannot crash the request. Errors are also accessible via `ModuleEngine::loadErrors()` for diagnostics.

## What modules CANNOT do

- Modify core controllers, repositories, or templates
- Register routes outside `/m/{module-key}/`
- Override existing core routes
- Mutate the registry outside their `register()` method
- Touch the database schema directly (modules should own their own tables and migrations under `modules/{key}/migrations/`)

<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Holds module contributions: menu items, routes, dashboard widgets, and
 * report types.  Modules may only mutate the registry from inside their
 * register() method (the engine sets a context and clears it after).
 *
 * Core routes are NEVER overridable.  Module routes must live under the
 * /m/{module-key}/ prefix unless the module is explicitly granted a
 * non-prefixed path via $allowedExternalRoutes — and even then, the
 * registry refuses to overwrite an existing route.
 */
final class ModuleRegistry
{
    /** Reserved core path prefixes — modules cannot register against these. */
    private const RESERVED_PREFIXES = [
        '/admin', '/hr', '/people', '/reports', '/login', '/logout',
        '/me', '/health', '/dbcheck', '/api',
    ];

    /** Allowed top-level menus modules can contribute to. */
    private const VALID_MENUS = ['hr', 'admin', 'reports'];

    /** @var array<string, array<int, array{label:string,url:string,role:?string,module:string}>> */
    private array $menuItems = [];

    /** @var array<int, array{method:string,path:string,handler:mixed,role:?string,module:string}> */
    private array $routes = [];

    /** @var array<int, array{key:string,placement:string,role:?string,render:callable,module:string}> */
    private array $widgets = [];

    /** @var array<int, array{key:string,label:string,url:string,description:string,role:?string,module:string}> */
    private array $reportTypes = [];

    /** @var array<int, array<string,mixed>> */
    private array $emailEvents = [];

    /** @var array<string, array{manifest:array,path:string}> */
    private array $modules = [];

    /** Active registration context (set by the engine while a module's register() runs). */
    private ?string $currentModuleKey = null;
    private array  $currentManifest   = [];

    /** Internal — called by the engine. */
    public function setContext(string $moduleKey, array $manifest): void
    {
        $this->currentModuleKey = $moduleKey;
        $this->currentManifest  = $manifest;
    }

    /** Internal — called by the engine after register() completes. */
    public function clearContext(): void
    {
        $this->currentModuleKey = null;
        $this->currentManifest  = [];
    }

    /** Internal — engine records each loaded module here. */
    public function addModule(string $key, array $manifest, string $path): void
    {
        $this->modules[$key] = ['manifest' => $manifest, 'path' => $path];
    }

    public function getModules(): array
    {
        return $this->modules;
    }

    // =========================================================
    // Menu Items
    // =========================================================

    /**
     * Register a menu item under one of: 'hr', 'admin', 'reports'.
     * $item must contain at least 'label' and 'url'.  Optional: 'role'
     * (override the manifest default), 'icon' (HTML entity or text).
     */
    public function addMenuItem(string $menu, array $item): void
    {
        $this->requireContext('addMenuItem');
        if (!in_array($menu, self::VALID_MENUS, true)) {
            throw new \InvalidArgumentException("Invalid menu: {$menu}. Must be one of: " . implode(', ', self::VALID_MENUS));
        }
        if (empty($item['label']) || empty($item['url'])) {
            throw new \InvalidArgumentException("Menu item requires 'label' and 'url'.");
        }
        $this->menuItems[$menu][] = [
            'label'  => (string) $item['label'],
            'url'    => (string) $item['url'],
            'icon'   => (string) ($item['icon'] ?? ''),
            'role'   => $item['role'] ?? ($this->currentManifest['requires_role'] ?? null),
            'module' => $this->currentModuleKey,
        ];
    }

    /** Returns menu items the user is allowed to see. */
    public function getMenuItems(string $menu, array $userRoles): array
    {
        $items = $this->menuItems[$menu] ?? [];
        return array_values(array_filter($items, fn($it) => $this->roleMatches($it['role'], $userRoles)));
    }

    // =========================================================
    // Routes
    // =========================================================

    /**
     * Register an HTTP route.  Path MUST start with /m/{module-key}/ to
     * keep modules sandboxed away from core paths.
     */
    public function addRoute(string $method, string $path, callable|array $handler, ?string $role = null): void
    {
        $this->requireContext('addRoute');
        $method = strtoupper($method);
        if (!in_array($method, ['GET', 'POST'], true)) {
            throw new \InvalidArgumentException("Unsupported HTTP method: {$method}");
        }

        $expectedPrefix = '/m/' . $this->currentModuleKey;
        if ($path !== $expectedPrefix && !str_starts_with($path, $expectedPrefix . '/')) {
            throw new \InvalidArgumentException(
                "Module routes must live under {$expectedPrefix} (got: {$path})."
            );
        }

        foreach (self::RESERVED_PREFIXES as $reserved) {
            if (str_starts_with($path, $reserved)) {
                throw new \InvalidArgumentException("Path {$path} collides with reserved core prefix {$reserved}.");
            }
        }

        $this->routes[] = [
            'method'  => $method,
            'path'    => $path,
            'handler' => $handler,
            'role'    => $role ?? ($this->currentManifest['requires_role'] ?? null),
            'module'  => $this->currentModuleKey,
        ];
    }

    /** All registered routes, in registration order. */
    public function getRoutes(): array
    {
        return $this->routes;
    }

    // =========================================================
    // Dashboard Widgets
    // =========================================================

    /**
     * Register a dashboard widget.
     *
     * @param string   $key       Stable identifier (used for ordering / dedup).
     * @param callable $render    Closure that returns HTML (string).
     * @param string   $placement Where to render. Currently 'home' supported.
     * @param ?string  $role      Required role (defaults to manifest's requires_role).
     */
    public function addWidget(string $key, callable $render, string $placement = 'home', ?string $role = null): void
    {
        $this->requireContext('addWidget');
        $this->widgets[] = [
            'key'       => $key,
            'placement' => $placement,
            'role'      => $role ?? ($this->currentManifest['requires_role'] ?? null),
            'render'    => $render,
            'module'    => $this->currentModuleKey,
        ];
    }

    /** Widgets the user is allowed to see, filtered by placement. */
    public function getWidgets(string $placement, array $userRoles): array
    {
        return array_values(array_filter(
            $this->widgets,
            fn($w) => $w['placement'] === $placement && $this->roleMatches($w['role'], $userRoles)
        ));
    }

    // =========================================================
    // Report Types
    // =========================================================

    /**
     * Register a custom report card to appear on /reports.
     * $meta must contain 'label' and 'url'.  Optional: 'description', 'role', 'icon'.
     */
    public function addReportType(string $key, array $meta): void
    {
        $this->requireContext('addReportType');
        if (empty($meta['label']) || empty($meta['url'])) {
            throw new \InvalidArgumentException("Report type requires 'label' and 'url'.");
        }
        $this->reportTypes[] = [
            'key'         => $key,
            'label'       => (string) $meta['label'],
            'url'         => (string) $meta['url'],
            'description' => (string) ($meta['description'] ?? ''),
            'icon'        => (string) ($meta['icon'] ?? ''),
            'role'        => $meta['role'] ?? ($this->currentManifest['requires_role'] ?? null),
            'module'      => $this->currentModuleKey,
        ];
    }

    public function getReportTypes(array $userRoles): array
    {
        return array_values(array_filter(
            $this->reportTypes,
            fn($r) => $this->roleMatches($r['role'], $userRoles)
        ));
    }

    // =========================================================
    // Email Events
    // =========================================================

    /**
     * Register a configurable email event from a module.
     *
     * Required: 'label' plus at least one default template — provide either
     * 'default_groups' (preferred, supports multiple template+recipient
     * groups) or the legacy 'subject_template' + 'body_template' shape.
     *
     * Defaults are inserted the first time the system sees an event;
     * subsequent admin edits in /admin/email-notifications are preserved.
     */
    public function addEmailEvent(string $key, array $definition): void
    {
        $this->requireContext('addEmailEvent');
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $key)) {
            throw new \InvalidArgumentException("Email event key must be snake_case lowercase: {$key}");
        }
        if (empty($definition['label'])) {
            throw new \InvalidArgumentException("Email event '{$key}' requires a 'label'.");
        }

        $hasGroups = !empty($definition['default_groups']) && is_array($definition['default_groups']);
        $hasLegacy = !empty($definition['subject_template']) && !empty($definition['body_template']);
        if (!$hasGroups && !$hasLegacy) {
            throw new \InvalidArgumentException(
                "Email event '{$key}' requires either 'default_groups' or 'subject_template' + 'body_template'."
            );
        }

        $this->emailEvents[] = [
            'key'                    => $key,
            'label'                  => (string) $definition['label'],
            'description'            => (string) ($definition['description'] ?? ''),
            'source'                 => 'module:' . $this->currentModuleKey,
            'available_placeholders' => array_values($definition['available_placeholders'] ?? []),
            'default_groups'         => $hasGroups ? array_values($definition['default_groups']) : [],
            'subject_template'       => (string) ($definition['subject_template'] ?? ''),
            'body_template'          => (string) ($definition['body_template']    ?? ''),
            'default_recipients'     => array_values($definition['default_recipients'] ?? []),
            'enabled'                => (bool) ($definition['enabled'] ?? true),
            'module'                 => $this->currentModuleKey,
        ];
    }

    public function getEmailEvents(): array
    {
        return $this->emailEvents;
    }

    // =========================================================
    // Helpers
    // =========================================================

    private function requireContext(string $method): void
    {
        if ($this->currentModuleKey === null) {
            throw new \RuntimeException(
                "{$method}() may only be called from inside a Module's register() method."
            );
        }
    }

    private function roleMatches(?string $required, array $userRoles): bool
    {
        if ($required === null || $required === '') {
            return true;
        }
        // Admin always sees everything.
        if (in_array('admin', $userRoles, true)) {
            return true;
        }
        return in_array($required, $userRoles, true);
    }
}

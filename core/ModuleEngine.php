<?php

declare(strict_types=1);

namespace App\Core;

use App\Http\Router;

/**
 * Module Engine — auto-discovers modules under /modules/ and registers their
 * contributions with a ModuleRegistry.  Designed to be called once per request
 * from public/index.php after core routes are wired up.
 *
 * If /modules/ is empty or missing, the engine is a no-op and the system
 * behaves identically to a coreless install.
 *
 * Module contract:
 *   modules/{key}/module.json — manifest
 *   modules/{key}/{Bootstrap}.php — class extending App\Core\Module
 *
 * Manifest fields:
 *   key            (string, required)         kebab-case identifier matching the directory name
 *   name           (string, required)         human label
 *   type           (string, required)         hr | admin | report | feature | output
 *   version        (string, required)
 *   bootstrap      (string, required)         class name in Modules\{StudlyKey}\ namespace
 *   requires_role  (string, optional)         hr | admin | reports — default visibility
 *   enabled        (bool,   optional)         default true
 *   description    (string, optional)
 */
final class ModuleEngine
{
    private const VALID_TYPES = ['hr', 'admin', 'report', 'feature', 'output'];

    private static ?ModuleRegistry $registry = null;
    private static bool $booted = false;
    private static array $loadErrors = [];

    /** Get the (lazily-created) registry singleton. */
    public static function registry(): ModuleRegistry
    {
        if (self::$registry === null) {
            self::$registry = new ModuleRegistry();
        }
        return self::$registry;
    }

    /**
     * Discover & boot all modules under $modulesDir (default: <project>/modules).
     * Safe to call multiple times — only the first call performs work.
     */
    public static function boot(?string $modulesDir = null): ModuleRegistry
    {
        if (self::$booted) {
            return self::registry();
        }
        self::$booted = true;

        $registry   = self::registry();
        $modulesDir = $modulesDir ?: dirname(__DIR__) . '/modules';

        if (!is_dir($modulesDir)) {
            return $registry;
        }

        $manifests = glob($modulesDir . '/*/module.json') ?: [];
        sort($manifests);

        foreach ($manifests as $manifestPath) {
            try {
                self::loadModule($manifestPath, $registry);
            } catch (\Throwable $e) {
                $err = 'Module load failed: ' . $manifestPath . ' — ' . $e->getMessage();
                self::$loadErrors[] = $err;
                error_log($err);
            }
        }

        return $registry;
    }

    /** Apply all registered module routes to the given Router. */
    public static function applyRoutes(Router $router): void
    {
        foreach (self::registry()->getRoutes() as $r) {
            $method  = $r['method'];
            $path    = $r['path'];
            $handler = $r['handler'];

            if ($method === 'GET') {
                $router->get($path, $handler);
            } elseif ($method === 'POST') {
                $router->post($path, $handler);
            }
        }
    }

    /** Errors collected during boot (one entry per failed module). */
    public static function loadErrors(): array
    {
        return self::$loadErrors;
    }

    // =========================================================
    // Internals
    // =========================================================

    private static function loadModule(string $manifestPath, ModuleRegistry $registry): void
    {
        $raw = file_get_contents($manifestPath);
        if ($raw === false) {
            throw new \RuntimeException('Cannot read manifest');
        }

        $manifest = json_decode($raw, true);
        if (!is_array($manifest)) {
            throw new \RuntimeException('Invalid JSON in manifest');
        }

        if (($manifest['enabled'] ?? true) === false) {
            return;
        }

        $key       = $manifest['key']       ?? null;
        $type      = $manifest['type']      ?? null;
        $bootstrap = $manifest['bootstrap'] ?? null;
        $name      = $manifest['name']      ?? null;

        if (!$key || !$type || !$bootstrap || !$name) {
            throw new \RuntimeException("Manifest missing required field (key, name, type, bootstrap).");
        }
        if (!in_array($type, self::VALID_TYPES, true)) {
            throw new \RuntimeException("Invalid module type '{$type}'. Must be one of: " . implode(', ', self::VALID_TYPES));
        }
        if (!preg_match('/^[a-z][a-z0-9\-]*$/', $key)) {
            throw new \RuntimeException("Module key must be lowercase kebab-case: {$key}");
        }

        $moduleDir = dirname($manifestPath);
        if (basename($moduleDir) !== $key) {
            throw new \RuntimeException("Manifest key '{$key}' does not match directory name '" . basename($moduleDir) . "'.");
        }

        $bootstrapFile = $moduleDir . '/' . $bootstrap . '.php';
        if (!is_file($bootstrapFile)) {
            throw new \RuntimeException("Bootstrap file not found: {$bootstrapFile}");
        }
        require_once $bootstrapFile;

        $studly    = self::studly($key);
        $candidates = [
            "Modules\\{$studly}\\{$bootstrap}",
            $bootstrap,
        ];

        $class = null;
        foreach ($candidates as $candidate) {
            if (class_exists($candidate)) {
                $class = $candidate;
                break;
            }
        }

        if ($class === null) {
            throw new \RuntimeException("Bootstrap class not found. Tried: " . implode(', ', $candidates));
        }

        $module = new $class();
        if (!$module instanceof Module) {
            throw new \RuntimeException("Class {$class} must extend App\\Core\\Module.");
        }

        $registry->addModule($key, $manifest, $moduleDir);

        $registry->setContext($key, $manifest);
        try {
            $module->init();
            $module->register($registry);
        } finally {
            $registry->clearContext();
        }
    }

    private static function studly(string $value): string
    {
        return str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $value)));
    }
}

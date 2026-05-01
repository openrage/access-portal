<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Base class for all modules.
 *
 * A module's bootstrap class must extend this and implement register().
 * register() is the only place a module is allowed to mutate the registry —
 * after boot, the registry is read-only for the rest of the request.
 */
abstract class Module
{
    /**
     * Register the module's contributions (routes, menu items, widgets,
     * report types, email events). Called once during ModuleEngine::boot().
     */
    abstract public function register(ModuleRegistry $registry): void;

    /**
     * Optional one-time initialisation hook (e.g. eager-load resources).
     * Default is a no-op.
     */
    public function init(): void
    {
    }

    /**
     * Convenience helper for registering an email event from inside register().
     * Equivalent to $registry->addEmailEvent($key, $def).
     */
    protected function registerEmailEvent(ModuleRegistry $registry, string $key, array $definition): void
    {
        $registry->addEmailEvent($key, $definition);
    }
}

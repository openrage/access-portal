<?php

declare(strict_types=1);

namespace App\Connectors;

interface ConnectorInterface
{
    public static function getKey(): string;

    public static function getName(): string;

    public static function getDescription(): string;

    /**
     * Returns connector configuration default values.
     */
    public static function getDefaultConfig(): array;

    /**
     * Returns connector configuration schema for admin forms.
     */
    public static function getConfigSchema(): array;

    public function __construct(\PDO $pdo, array $config = []);

    public function getConfig(): array;

    public function setConfig(array $config): void;

    /**
     * Execute the connector import/sync operation.
     * Returns an array with status, counters, and optional messages.
     */
    public function run(array $options = []): array;

    /**
     * Verify that the connector can reach its data source.
     * Must return ['success' => bool, 'message' => string].
     * Called by the admin UI "Test Connection" button.
     */
    public function testConnection(): array;
}

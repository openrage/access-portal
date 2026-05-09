<?php

declare(strict_types=1);

namespace App\Connectors;

use App\Repositories\AuditLogRepository;
use App\Repositories\ConnectorConfigRepository;
use App\Repositories\ConnectorImportRepository;
use App\Repositories\ConnectorRunRepository;
use PDO;

final class ConnectorManager
{
    private ConnectorConfigRepository $configRepo;
    private ConnectorRunRepository $runRepo;
    private ConnectorImportRepository $importRepo;

    public function __construct(private PDO $pdo, private string $connectorsPath = __DIR__)
    {
        $this->configRepo = new ConnectorConfigRepository($pdo);
        $this->runRepo = new ConnectorRunRepository($pdo);
        $this->importRepo = new ConnectorImportRepository($pdo);
    }

    public function getAllConnectorDefinitions(): array
    {
        $definitions = [];

        foreach ($this->getConnectorDirectories() as $directory) {
            $className = $this->getConnectorClassName($directory);
            if (!$this->isConnectorClassValid($className)) {
                continue;
            }

            $definition = $this->buildConnectorDefinition($className);
            if ($definition !== null) {
                $definitions[$definition['key']] = $definition;
            }
        }

        return $definitions;
    }

    public function getConnectorDefinition(string $connectorKey): ?array
    {
        $definitions = $this->getAllConnectorDefinitions();
        return $definitions[$connectorKey] ?? null;
    }

    public function getConnectorConfig(string $connectorKey): array
    {
        $definition = $this->getConnectorDefinition($connectorKey);
        if (!$definition) {
            return [];
        }

        return $definition['config'];
    }

    public function saveConnectorConfig(string $connectorKey, array $config, bool $active = true): void
    {
        $definition = $this->getConnectorDefinition($connectorKey);
        if (!$definition) {
            throw new \InvalidArgumentException('Unknown connector: ' . $connectorKey);
        }

        $mergedConfig = array_merge($definition['default_config'], $config);
        $this->configRepo->upsert($connectorKey, $definition['name'], $definition['description'], $mergedConfig, $active);
    }

    public function createConnectorInstance(string $connectorKey): ?ConnectorInterface
    {
        $definition = $this->getConnectorDefinition($connectorKey);
        if (!$definition) {
            return null;
        }

        $className = $definition['class'];
        return new $className($this->pdo, $definition['config']);
    }

    public function runConnector(string $connectorKey, array $options = [], string $actor = 'system'): array
    {
        $definition = $this->getConnectorDefinition($connectorKey);
        if (!$definition) {
            throw new \InvalidArgumentException('Unknown connector: ' . $connectorKey);
        }

        $connector = $this->createConnectorInstance($connectorKey);
        if (!$connector) {
            throw new \RuntimeException('Cannot instantiate connector: ' . $connectorKey);
        }

        $result = [];
        $status = 'failed';
        // Capture the run-start timestamp BEFORE the connector touches
        // anything so the stale-purge below is precise. Every account the
        // connector still sees gets imported_at = now() via the upsert,
        // so anything older than this cutoff is genuinely gone upstream.
        $runStart = (new \DateTimeImmutable())->format('Y-m-d H:i:s.uP');

        try {
            $result = $connector->run($options);
            $status = $result['success'] ?? false ? 'success' : 'failed';
        } catch (\Throwable $e) {
            $result = [
                'success' => false,
                'message' => $e->getMessage(),
            ];
            $status = 'failed';
        }

        // Surgical stale-account cleanup: only on a successful run, and
        // only if the connector did NOT explicitly opt out (e.g. partial
        // / delta connectors that don't see the full source set).
        if ($status === 'success' && empty($options['skip_stale_purge'])) {
            try {
                $purged = $this->importRepo->purgeStaleSince($connectorKey, $runStart);
                if ($purged > 0) {
                    $result['stale_imports_purged'] = $purged;
                }
            } catch (\Throwable $e) {
                // Don't fail the whole run if cleanup hits a snag — just
                // surface it in the result for ops visibility.
                $result['stale_purge_error'] = $e->getMessage();
            }
        }

        $this->runRepo->logRun($connectorKey, $status, $options, $result);

        $auditRepo = new AuditLogRepository($this->pdo);
        $auditRepo->logAction(
            $actor,
            'run_connector',
            null,
            array_merge(['connector_key' => $connectorKey, 'status' => $status], $result),
            $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        );

        return [
            'status' => $status,
            'result' => $result,
            'connector_key' => $connectorKey,
            'finished_at' => (new \DateTimeImmutable())->format('c'),
        ];
    }

    public function getLastRun(string $connectorKey): ?array
    {
        return $this->runRepo->getLastRun($connectorKey);
    }

    public function getConnectorImports(string $connectorKey, int $limit = 100): array
    {
        return $this->importRepo->findRecentByConnector($connectorKey, $limit);
    }

    private function getConnectorDirectories(): array
    {
        $directories = glob($this->connectorsPath . '/*', GLOB_ONLYDIR);
        if ($directories === false) {
            return [];
        }

        sort($directories, SORT_STRING);
        return $directories;
    }

    private function getConnectorClassName(string $directory): string
    {
        $folderName = basename($directory);
        return "App\\Connectors\\{$folderName}\\{$folderName}Connector";
    }

    private function isConnectorClassValid(string $className): bool
    {
        return class_exists($className) && is_subclass_of($className, ConnectorInterface::class, true);
    }

    private function buildConnectorDefinition(string $className): ?array
    {
        try {
            $key = $className::getKey();
            $name = $className::getName();
            $description = $className::getDescription();
            $defaultConfig = $className::getDefaultConfig();
            $schema = $className::getConfigSchema();
        } catch (\Throwable) {
            return null;
        }

        $configRow = $this->configRepo->findByConnectorKey($key);
        $config = array_merge($defaultConfig, $configRow['config'] ?? []);

        return [
            'key' => $key,
            'name' => $name,
            'description' => $description,
            'class' => $className,
            'default_config' => $defaultConfig,
            'schema' => $schema,
            'config' => $config,
            'active' => $configRow['active'] ?? true,
            'last_run' => $this->runRepo->getLastRun($key),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class ConnectorConfigRepository
{
    public function __construct(private PDO $pdo) {}

    public function findByConnectorKey(string $connectorKey): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT connector_key, name, description, active, config, created_at, updated_at
             FROM connector_configurations
             WHERE connector_key = :connector_key"
        );
        $stmt->execute([':connector_key' => $connectorKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        $row['config'] = json_decode((string)$row['config'], true) ?: [];
        return $row;
    }

    public function upsert(string $connectorKey, string $name, string $description, array $config, bool $active): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO connector_configurations (connector_key, name, description, active, config)
             VALUES (:connector_key, :name, :description, :active, :config)
             ON CONFLICT (connector_key) DO UPDATE SET
                name = EXCLUDED.name,
                description = EXCLUDED.description,
                active = EXCLUDED.active,
                config = EXCLUDED.config,
                updated_at = now()"
        );

        $stmt->execute([
            ':connector_key' => $connectorKey,
            ':name' => $name,
            ':description' => $description,
            ':active' => $active,
            ':config' => json_encode($config),
        ]);
    }
}

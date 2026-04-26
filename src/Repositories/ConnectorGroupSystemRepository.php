<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class ConnectorGroupSystemRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Get the system(s) this connector represents access to.
     * Currently 1:1 (one system per connector).
     */
    public function getSystemsForConnector(string $connectorKey): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT system_id FROM connector_group_system WHERE connector_key = ?"
        );
        $stmt->execute([$connectorKey]);
        return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'system_id');
    }

    public function getMappingsForConnector(string $connectorKey): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT cgs.*, s.system_name
             FROM connector_group_system cgs
             JOIN systems s ON cgs.system_id = s.system_id
             WHERE cgs.connector_key = ?
             ORDER BY s.system_name"
        );
        $stmt->execute([$connectorKey]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function addConnectorSystemMapping(string $connectorKey, int $systemId): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO connector_group_system (connector_key, system_id)
             VALUES (?, ?)
             ON CONFLICT (connector_key) 
             DO UPDATE SET system_id = EXCLUDED.system_id"
        );
        $stmt->execute([$connectorKey, $systemId]);
    }

    public function removeConnectorSystemMapping(string $connectorKey, int $systemId): void
    {
        $stmt = $this->pdo->prepare(
            "DELETE FROM connector_group_system 
             WHERE connector_key = ?"
        );
        $stmt->execute([$connectorKey]);
    }

    public function getAllMappings(): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT cgs.*, s.system_name
             FROM connector_group_system cgs
             JOIN systems s ON cgs.system_id = s.system_id
             ORDER BY cgs.connector_key, s.system_name"
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

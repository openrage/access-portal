<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class ConnectorGroupSystemRepository
{
    public function __construct(private PDO $pdo) {}

    public function getSystemIdsForGroups(string $connectorKey, array $groupNames): array
    {
        if (empty($groupNames)) {
            return [];
        }

        $placeholders = str_repeat('?,', count($groupNames) - 1) . '?';
        $sql = "SELECT DISTINCT system_id FROM connector_group_system WHERE connector_key = ? AND group_name IN ($placeholders)";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_merge([$connectorKey], $groupNames));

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
            "INSERT INTO connector_group_system (connector_key, group_name, system_id)
             VALUES (?, '', ?)
             ON CONFLICT (connector_key, group_name) DO UPDATE SET system_id = EXCLUDED.system_id"
        );
        $stmt->execute([$connectorKey, $systemId]);
    }

    public function addConnectorGroupSystemMapping(string $connectorKey, string $groupName, int $systemId): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO connector_group_system (connector_key, group_name, system_id)
             VALUES (?, ?, ?)
             ON CONFLICT (connector_key, group_name, system_id) DO NOTHING"
        );
        $stmt->execute([$connectorKey, $groupName, $systemId]);
    }

    public function removeConnectorSystemMapping(string $connectorKey, int $systemId): void
    {
        $stmt = $this->pdo->prepare(
            "DELETE FROM connector_group_system WHERE connector_key = ? AND system_id = ?"
        );
        $stmt->execute([$connectorKey, $systemId]);
    }

    public function removeConnectorGroupSystemMapping(string $connectorKey, string $groupName, int $systemId): void
    {
        $stmt = $this->pdo->prepare(
            "DELETE FROM connector_group_system WHERE connector_key = ? AND group_name = ? AND system_id = ?"
        );
        $stmt->execute([$connectorKey, $groupName, $systemId]);
    }

    public function getAllMappings(): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT cgs.*, s.system_name
             FROM connector_group_system cgs
             JOIN systems s ON cgs.system_id = s.system_id
             ORDER BY cgs.connector_key, cgs.group_name"
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
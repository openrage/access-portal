<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class ConnectorImportRepository
{
    public function __construct(private PDO $pdo) {}

    public function upsertImportRecord(string $sourceSystem, string $externalId, array $rawData, ?string $badgeNumber, ?string $fullName): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO connector_imports (source_system, external_id, badge_number, full_name, raw_data)
             VALUES (:source_system, :external_id, :badge_number, :full_name, :raw_data)
             ON CONFLICT (source_system, external_id) DO UPDATE SET
               badge_number = EXCLUDED.badge_number,
               full_name = EXCLUDED.full_name,
               raw_data = EXCLUDED.raw_data,
               imported_at = now(),
               updated_at = now()"
        );

        $stmt->execute([
            ':source_system' => $sourceSystem,
            ':external_id' => $externalId,
            ':badge_number' => $badgeNumber,
            ':full_name' => $fullName,
            ':raw_data' => json_encode($rawData),
        ]);
    }

    public function findRecentByConnector(string $sourceSystem, int $limit = 100): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT import_id, source_system, external_id, badge_number, full_name, raw_data, imported_at, created_at, updated_at
             FROM connector_imports
             WHERE source_system = :source_system
             ORDER BY imported_at DESC
             LIMIT :limit"
        );
        $stmt->bindValue(':source_system', $sourceSystem, PDO::PARAM_STR);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['raw_data'] = json_decode((string)$row['raw_data'], true) ?: [];
        }

        return $rows;
    }

    /**
     * Purge connector_imports rows for $sourceSystem whose imported_at
     * predates $cutoff. The intended pattern: capture a run-start
     * timestamp before iterating, refresh imported_at on every account
     * still present in the source via upsertImportRecord(), then call
     * this with the run-start timestamp to drop accounts that vanished
     * upstream.
     *
     * The FK on reconciliation_results.import_id is ON DELETE CASCADE,
     * so this also removes any reconciliation rows tied to those
     * vanished imports — exactly the surgical cleanup we want.
     *
     * Returns the number of stale connector_imports rows removed.
     */
    public function purgeStaleSince(string $sourceSystem, string $cutoffIso): int
    {
        $stmt = $this->pdo->prepare(
            "DELETE FROM connector_imports
              WHERE source_system = :sys
                AND imported_at < :cutoff"
        );
        $stmt->execute([
            ':sys'    => $sourceSystem,
            ':cutoff' => $cutoffIso,
        ]);
        return $stmt->rowCount();
    }

    public function getDistinctSourceSystems(): array
    {
        return $this->pdo
            ->query("SELECT DISTINCT source_system FROM connector_imports ORDER BY source_system")
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getImportsForReconciliation(?string $sourceSystem = null): array
    {
        $where = '';
        $params = [];
        if ($sourceSystem) {
            $where = 'WHERE source_system = :source';
            $params[':source'] = $sourceSystem;
        }

        $stmt = $this->pdo->prepare(
            "SELECT import_id, source_system, external_id, badge_number, full_name, raw_data
             FROM connector_imports
             {$where}
             ORDER BY imported_at DESC"
        );
        $stmt->execute($params);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['raw_data'] = json_decode((string)$row['raw_data'], true) ?: [];
        }

        return $rows;
    }
}

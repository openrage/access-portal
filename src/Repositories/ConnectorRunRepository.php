<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class ConnectorRunRepository
{
    public function __construct(private PDO $pdo) {}

    public function logRun(string $connectorKey, string $status, array $options, array $result): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO connector_runs (connector_key, status, options, result, started_at, finished_at)
             VALUES (:connector_key, :status, :options, :result, now(), now())
             RETURNING run_id"
        );

        $stmt->execute([
            ':connector_key' => $connectorKey,
            ':status' => $status,
            ':options' => json_encode($options),
            ':result' => json_encode($result),
        ]);

        return (int) $stmt->fetchColumn();
    }

    public function getLastRun(string $connectorKey): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT run_id, connector_key, status, options, result, started_at, finished_at
             FROM connector_runs
             WHERE connector_key = :connector_key
             ORDER BY finished_at DESC
             LIMIT 1"
        );
        $stmt->execute([':connector_key' => $connectorKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        $row['options'] = json_decode((string)$row['options'], true) ?: [];
        $row['result'] = json_decode((string)$row['result'], true) ?: [];

        return $row;
    }

    public function getRecentRuns(string $connectorKey, int $limit = 20): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT run_id, connector_key, status, options, result, started_at, finished_at
             FROM connector_runs
             WHERE connector_key = :connector_key
             ORDER BY finished_at DESC
             LIMIT :limit"
        );
        $stmt->bindValue(':connector_key', $connectorKey, PDO::PARAM_STR);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $runs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($runs as &$run) {
            $run['options'] = json_decode((string)$run['options'], true) ?: [];
            $run['result'] = json_decode((string)$run['result'], true) ?: [];
        }

        return $runs;
    }
}

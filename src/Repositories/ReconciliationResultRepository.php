<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class ReconciliationResultRepository
{
    public function __construct(private PDO $pdo) {}

    public function insertResult(
        ?int $importId,
        ?int $personId,
        int $confidenceScore,
        array $issues,
        array $details = []
    ): int {
        $stmt = $this->pdo->prepare(
            "INSERT INTO reconciliation_results (import_id, person_id, confidence_score, issues, details)
             VALUES (:import_id, :person_id, :confidence, :issues, :details)
             RETURNING result_id"
        );

        try {
            $stmt->execute([
                ':import_id' => $importId,
                ':person_id' => $personId,
                ':confidence' => $confidenceScore,
                ':issues' => json_encode($issues),
                ':details' => json_encode($details),
            ]);

            return (int)$stmt->fetchColumn();
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to insert reconciliation result: ' . $e->getMessage());
        }
    }

    public function getResults(array $filters = []): array
    {
        $where = [];
        $params = [];

        if (isset($filters['confidence_min'])) {
            $where[] = 'confidence_score >= :min_conf';
            $params[':min_conf'] = $filters['confidence_min'];
        }

        if (isset($filters['issues'])) {
            $where[] = 'issues @> :issue_json';
            $params[':issue_json'] = json_encode([$filters['issues']]);
        }

        if (isset($filters['source_system'])) {
            $where[] = 'ci.source_system = :source';
            $params[':source'] = $filters['source_system'];
        }

        if (isset($filters['search'])) {
            $where[] = '(ci.external_id ILIKE :search OR ci.full_name ILIKE :search OR p.first_name ILIKE :search OR p.last_name ILIKE :search)';
            $params[':search'] = '%' . $filters['search'] . '%';
        }

        $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $sql = "
            SELECT r.*, ci.source_system, ci.external_id, ci.full_name, ci.badge_number,
                   p.first_name, p.last_name, p.status as person_status
            FROM reconciliation_results r
            LEFT JOIN connector_imports ci ON r.import_id = ci.import_id
            LEFT JOIN people p ON r.person_id = p.person_id
            {$whereClause}
            ORDER BY r.matched_at DESC
        ";

        $stmt = $this->pdo->prepare($sql);
        try {
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to fetch reconciliation results: ' . $e->getMessage());
        }
    }

    public function clearOldResults(): void
    {
        try {
            $this->pdo->exec("DELETE FROM reconciliation_results");
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to clear old reconciliation results: ' . $e->getMessage());
        }
    }
}
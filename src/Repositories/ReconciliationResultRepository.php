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
        array $details = [],
        ?string $sourceSystem = null
    ): int {
        $stmt = $this->pdo->prepare(
            "INSERT INTO reconciliation_results
                 (import_id, person_id, confidence_score, issues, details, source_system)
             VALUES (:import_id, :person_id, :confidence, :issues, :details, :source_system)
             RETURNING result_id"
        );

        try {
            $stmt->execute([
                ':import_id'     => $importId,
                ':person_id'     => $personId,
                ':confidence'    => $confidenceScore,
                ':issues'        => json_encode($issues),
                ':details'       => json_encode($details),
                ':source_system' => $sourceSystem,
            ]);

            return (int) $stmt->fetchColumn();
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to insert reconciliation result: ' . $e->getMessage());
        }
    }

    /**
     * Clears results for a specific source system, or all results when null.
     */
    public function clearOldResults(?string $sourceSystem = null): void
    {
        try {
            if ($sourceSystem !== null) {
                $stmt = $this->pdo->prepare(
                    "DELETE FROM reconciliation_results WHERE source_system = :sys"
                );
                $stmt->execute([':sys' => $sourceSystem]);
            } else {
                $this->pdo->exec("DELETE FROM reconciliation_results");
            }
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to clear reconciliation results: ' . $e->getMessage());
        }
    }

    public function getResults(array $filters = []): array
    {
        $where  = [];
        $params = [];

        if (isset($filters['confidence_min'])) {
            $where[]                = 'rr.confidence_score >= :min_conf';
            $params[':min_conf']    = $filters['confidence_min'];
        }

        if (isset($filters['issues'])) {
            $where[]               = 'rr.issues @> :issue_json';
            $params[':issue_json'] = json_encode([$filters['issues']]);
        }

        if (isset($filters['source_system'])) {
            $where[]           = 'COALESCE(rr.source_system, ci.source_system) = :source';
            $params[':source'] = $filters['source_system'];
        }

        if (isset($filters['search'])) {
            $where[]           = '(ci.external_id ILIKE :search OR ci.full_name ILIKE :search
                                   OR p.first_name ILIKE :search OR p.last_name ILIKE :search)';
            $params[':search'] = '%' . $filters['search'] . '%';
        }

        $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $sql = "
            SELECT rr.*,
                   COALESCE(rr.source_system, ci.source_system) AS source_system,
                   ci.external_id,
                   ci.full_name,
                   ci.badge_number,
                   p.first_name,
                   p.last_name,
                   p.status AS person_status
            FROM reconciliation_results rr
            LEFT JOIN connector_imports ci ON rr.import_id = ci.import_id
            LEFT JOIN people p             ON rr.person_id = p.person_id
            {$whereClause}
            ORDER BY rr.matched_at DESC
        ";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to fetch reconciliation results: ' . $e->getMessage());
        }
    }

    /**
     * Returns per-source counts for the summary bar.
     * e.g. [['source_system' => 'cmp', 'total' => 120, 'matched' => 95, 'ghost' => 25], ...]
     */
    public function getSourceSystemSummary(): array
    {
        $sql = "
            SELECT
                COALESCE(rr.source_system, ci.source_system) AS source_system,
                COUNT(*)                                                         AS total,
                COUNT(*) FILTER (WHERE rr.person_id IS NOT NULL)                AS matched,
                COUNT(*) FILTER (WHERE rr.issues @> '[\"ghost\"]')              AS ghost,
                COUNT(*) FILTER (WHERE rr.issues @> '[\"correct\"]')            AS correct,
                COUNT(*) FILTER (WHERE rr.issues @> '[\"missing_access\"]'
                               OR rr.issues @> '[\"extra_access\"]')            AS access_issues
            FROM reconciliation_results rr
            LEFT JOIN connector_imports ci ON rr.import_id = ci.import_id
            GROUP BY COALESCE(rr.source_system, ci.source_system)
            HAVING COALESCE(rr.source_system, ci.source_system) IS NOT NULL
            ORDER BY COALESCE(rr.source_system, ci.source_system)
        ";

        try {
            return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            return [];
        }
    }
}

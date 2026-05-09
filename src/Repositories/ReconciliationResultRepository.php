<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class ReconciliationResultRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Insert or refresh a reconciliation result, preserving manual link data.
     *
     * Two partial unique indexes define the natural key:
     *   import rows    → import_id             (uq_recon_results_import_id)
     *   no-import rows → (person_id, source)   (uq_recon_results_no_import)
     *
     * ON CONFLICT updates all reconciliation fields but keeps linked_person_id,
     * link_status, linked_by, and linked_at frozen when the existing row is
     * already 'manual'. This lets re-reconciliation refresh data without
     * destroying user-created links.
     */
    public function insertResult(
        ?int $importId,
        ?int $personId,
        int $confidenceScore,
        array $issues,
        array $details = [],
        ?string $sourceSystem = null
    ): int {
        $linkStatus = $personId !== null ? 'auto' : 'unlinked';

        $params = [
            ':import_id'     => $importId,
            ':person_id'     => $personId,
            ':confidence'    => $confidenceScore,
            ':issues'        => json_encode($issues),
            ':details'       => json_encode($details),
            ':source_system' => $sourceSystem,
            ':link_status'   => $linkStatus,
        ];

        // The CASE expression inside DO UPDATE preserves all four manual-link
        // columns untouched when the existing row has link_status = 'manual'.
        $preserveManual = "
            link_status      = CASE WHEN reconciliation_results.link_status = 'manual'
                                    THEN reconciliation_results.link_status
                                    ELSE EXCLUDED.link_status      END,
            linked_person_id = CASE WHEN reconciliation_results.link_status = 'manual'
                                    THEN reconciliation_results.linked_person_id
                                    ELSE EXCLUDED.linked_person_id END,
            linked_by        = CASE WHEN reconciliation_results.link_status = 'manual'
                                    THEN reconciliation_results.linked_by
                                    ELSE EXCLUDED.linked_by        END,
            linked_at        = CASE WHEN reconciliation_results.link_status = 'manual'
                                    THEN reconciliation_results.linked_at
                                    ELSE EXCLUDED.linked_at        END
        ";

        if ($importId !== null) {
            // Import row — conflict key is import_id
            $sql = "
                INSERT INTO reconciliation_results
                    (import_id, person_id, confidence_score, issues, details, source_system, link_status)
                VALUES
                    (:import_id, :person_id, :confidence, :issues, :details, :source_system, :link_status)
                ON CONFLICT (import_id) WHERE import_id IS NOT NULL
                DO UPDATE SET
                    person_id        = EXCLUDED.person_id,
                    confidence_score = EXCLUDED.confidence_score,
                    issues           = EXCLUDED.issues,
                    details          = EXCLUDED.details,
                    source_system    = EXCLUDED.source_system,
                    matched_at       = now(),
                    updated_at       = now(),
                    {$preserveManual}
                RETURNING result_id
            ";
        } else {
            // No-import row — conflict key is (person_id, source_system)
            $sql = "
                INSERT INTO reconciliation_results
                    (import_id, person_id, confidence_score, issues, details, source_system, link_status)
                VALUES
                    (:import_id, :person_id, :confidence, :issues, :details, :source_system, :link_status)
                ON CONFLICT (person_id, source_system) WHERE import_id IS NULL AND person_id IS NOT NULL
                DO UPDATE SET
                    confidence_score = EXCLUDED.confidence_score,
                    issues           = EXCLUDED.issues,
                    details          = EXCLUDED.details,
                    matched_at       = now(),
                    updated_at       = now(),
                    {$preserveManual}
                RETURNING result_id
            ";
        }

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to upsert reconciliation result: ' . $e->getMessage());
        }
    }

    /**
     * Wipe stale reconciliation results before regenerating them.
     *
     * The default mode preserves operator overrides (manual links and
     * service-account flags) so they survive routine re-reconciliation.
     * Pass $includeProtected = true from the "Clear All Results" UI to
     * also drop those — used when the operator wants a true reset.
     *
     * Per-source clears also sweep any legacy rows with NULL source_system
     * (left over from before the source-scoped migration) so they can't
     * silently linger as stale ghosts forever.
     *
     * Returns the row count actually deleted.
     */
    public function clearOldResults(?string $sourceSystem = null, bool $includeProtected = false): int
    {
        $protect = $includeProtected
            ? ''
            : " AND link_status != 'manual' AND is_service_account = FALSE";

        try {
            if ($sourceSystem !== null) {
                $stmt = $this->pdo->prepare(
                    "DELETE FROM reconciliation_results
                      WHERE (source_system = :sys OR source_system IS NULL)
                        {$protect}"
                );
                $stmt->execute([':sys' => $sourceSystem]);
                return $stmt->rowCount();
            }

            $stmt = $this->pdo->prepare(
                "DELETE FROM reconciliation_results WHERE TRUE {$protect}"
            );
            $stmt->execute();
            return $stmt->rowCount();
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to clear reconciliation results: ' . $e->getMessage());
        }
    }

    /**
     * Operator-driven "Clear All Results" — wipes every row across every
     * source system. Returns the number of rows removed for audit logging.
     */
    public function clearAllResults(bool $includeProtected = false): int
    {
        return $this->clearOldResults(null, $includeProtected);
    }

    /**
     * Surgical pre-reconcile cleanup for one source system.
     *
     * Only removes rows that are genuinely stale:
     *   (a) import-bound rows whose connector_imports row no longer exists
     *       (already cascade-deleted via FK, but we re-check for safety
     *       against any pre-cascade legacy data); AND
     *   (b) auto-generated gap rows (import_id IS NULL, person_id IS NOT
     *       NULL) — these are derived per run from current matrix vs.
     *       reality, so they're cheap to regenerate and shouldn't carry
     *       yesterday's compliance gaps forward.
     *
     * Manual links (link_status = 'manual') and service-account flagged
     * rows (is_service_account = TRUE) are NEVER touched, so operator
     * decisions survive every reconciliation run.
     *
     * Returns the total number of reconciliation rows removed.
     */
    public function cleanupOrphaned(string $sourceSystem): int
    {
        $stmt = $this->pdo->prepare(
            "DELETE FROM reconciliation_results rr
              WHERE rr.source_system = :sys
                AND rr.link_status        != 'manual'
                AND rr.is_service_account  = FALSE
                AND (
                      (rr.import_id IS NOT NULL
                       AND NOT EXISTS (
                           SELECT 1 FROM connector_imports ci
                            WHERE ci.import_id = rr.import_id
                       ))
                   OR rr.import_id IS NULL
                )"
        );
        try {
            $stmt->execute([':sys' => $sourceSystem]);
            return $stmt->rowCount();
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to clean up orphaned reconciliation rows: ' . $e->getMessage());
        }
    }

    /**
     * Set or clear the is_service_account flag on one or more result rows.
     * Returns the number of rows actually updated.
     */
    public function setServiceAccountFlag(array $resultIds, bool $flag, string $setBy): int
    {
        if (empty($resultIds)) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($resultIds), '?'));
        $stmt = $this->pdo->prepare(
            "UPDATE reconciliation_results
                SET is_service_account = ?,
                    updated_at         = now()
              WHERE result_id IN ({$placeholders})"
        );
        try {
            // PHP false serialises to '' (empty string) under PDO's default PARAM_STR,
            // which PostgreSQL rejects for boolean columns. Cast to int first: 1 / 0.
            $stmt->execute(array_merge([(int)$flag], array_map('intval', $resultIds)));
            return $stmt->rowCount();
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to set service account flag: ' . $e->getMessage());
        }
    }

    /**
     * Returns reconciliation rows for the admin grid, deduplicated to one
     * row per (effective person, source system).
     *
     * Why dedup is needed:
     *   - One person can have several rows in the same source system —
     *     e.g. a "no_import" placeholder from when no import existed yet,
     *     a "correct" row once a match arrives, and ghost imports for
     *     alternate accounts. The richer row should hide the placeholder.
     *
     * Quality ranking (1 = keep, larger = hide when something better exists):
     *   1. Manually-linked rows (operator's truth).
     *   2. Service-account flagged rows (operator's truth).
     *   3. Matched + correct
     *   4. Matched + extra_access
     *   5. Matched + missing_access
     *   6. Matched (any other status)
     *   7. no_import placeholder
     *   8. Anything else (no_job_code, …)
     *
     * Ghost rows (no person_id and no linked_person_id) are NEVER deduped
     * — each ghost is a distinct unmatched import.
     *
     * Filters are applied AFTER the dedup ranking so a user filtering to
     * "no_import" sees only persons who genuinely have no successful
     * import in that source.
     */
    public function getResults(array $filters = []): array
    {
        $where  = [];
        $params = [];

        if (isset($filters['confidence_min'])) {
            $where[]             = 'confidence_score >= :min_conf';
            $params[':min_conf'] = $filters['confidence_min'];
        }

        if (isset($filters['issues'])) {
            $where[]               = 'issues @> :issue_json';
            $params[':issue_json'] = json_encode([$filters['issues']]);
        }

        if (isset($filters['source_system'])) {
            $where[]           = 'source_system = :source';
            $params[':source'] = $filters['source_system'];
        }

        if (isset($filters['search'])) {
            $where[]           = '(external_id ILIKE :search OR full_name ILIKE :search
                                   OR first_name ILIKE :search OR last_name ILIKE :search
                                   OR linked_first_name ILIKE :search OR linked_last_name ILIKE :search)';
            $params[':search'] = '%' . $filters['search'] . '%';
        }

        if (isset($filters['link_status'])) {
            $where[]                = 'link_status = :link_status';
            $params[':link_status'] = $filters['link_status'];
        }

        $whereClause = $where ? 'AND ' . implode(' AND ', $where) : '';

        $sql = "
            WITH ranked AS (
                SELECT
                    rr.result_id, rr.import_id, rr.person_id, rr.linked_person_id,
                    rr.confidence_score, rr.issues, rr.details, rr.matched_at,
                    rr.link_status, rr.linked_by, rr.linked_at,
                    rr.is_service_account, rr.created_at, rr.updated_at,
                    COALESCE(rr.source_system, ci.source_system) AS source_system,
                    ci.external_id, ci.full_name, ci.badge_number,
                    p.first_name,  p.last_name,  p.status AS person_status,
                    lp.first_name  AS linked_first_name,
                    lp.last_name   AS linked_last_name,
                    lp.badge_number AS linked_badge_number,
                    lp.status      AS linked_person_status,
                    COALESCE(rr.linked_person_id, rr.person_id) AS eff_person_id,
                    ROW_NUMBER() OVER (
                        PARTITION BY COALESCE(rr.linked_person_id, rr.person_id),
                                     COALESCE(rr.source_system, ci.source_system)
                        ORDER BY
                            CASE
                                WHEN rr.link_status = 'manual'                          THEN 1
                                WHEN rr.is_service_account                               THEN 2
                                WHEN rr.import_id IS NOT NULL
                                     AND rr.issues @> '[\"correct\"]'                   THEN 3
                                WHEN rr.import_id IS NOT NULL
                                     AND rr.issues @> '[\"extra_access\"]'              THEN 4
                                WHEN rr.import_id IS NOT NULL
                                     AND rr.issues @> '[\"missing_access\"]'            THEN 5
                                WHEN rr.import_id IS NOT NULL                           THEN 6
                                WHEN rr.issues @> '[\"no_import\"]'                     THEN 7
                                ELSE 8
                            END,
                            rr.matched_at DESC,
                            rr.result_id  DESC
                    ) AS rn
                FROM reconciliation_results rr
                LEFT JOIN connector_imports ci ON rr.import_id = ci.import_id
                LEFT JOIN people p             ON rr.person_id = p.person_id
                LEFT JOIN people lp            ON rr.linked_person_id = lp.person_id
            )
            SELECT *
            FROM ranked
            WHERE (eff_person_id IS NULL OR rn = 1)
            {$whereClause}
            ORDER BY matched_at DESC
        ";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to fetch reconciliation results: ' . $e->getMessage());
        }
    }

    public function findById(int $resultId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT rr.*,
                    ci.external_id, ci.full_name, ci.badge_number,
                    p.first_name, p.last_name,
                    lp.first_name AS linked_first_name, lp.last_name AS linked_last_name
             FROM reconciliation_results rr
             LEFT JOIN connector_imports ci ON rr.import_id = ci.import_id
             LEFT JOIN people p             ON rr.person_id = p.person_id
             LEFT JOIN people lp            ON rr.linked_person_id = lp.person_id
             WHERE rr.result_id = :id"
        );
        $stmt->execute([':id' => $resultId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findByIds(array $resultIds): array
    {
        if (empty($resultIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($resultIds), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT rr.*,
                    ci.external_id, ci.full_name, ci.badge_number,
                    p.first_name, p.last_name,
                    lp.first_name AS linked_first_name, lp.last_name AS linked_last_name
             FROM reconciliation_results rr
             LEFT JOIN connector_imports ci ON rr.import_id = ci.import_id
             LEFT JOIN people p             ON rr.person_id = p.person_id
             LEFT JOIN people lp            ON rr.linked_person_id = lp.person_id
             WHERE rr.result_id IN ({$placeholders})"
        );
        $stmt->execute(array_map('intval', $resultIds));
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * One-click "Mark Correct": converts a high-confidence auto match into
     * a manual link AND collapses issues to ['correct']. The person is
     * inferred from the existing linked_person_id (if any) or the engine's
     * person_id. Returns the updated row, or null if no person is attached
     * (caller should redirect the user to the Link… modal in that case).
     */
    public function markAsCorrect(int $resultId, string $markedBy): ?array
    {
        $stmt = $this->pdo->prepare(
            "UPDATE reconciliation_results
                SET linked_person_id = COALESCE(linked_person_id, person_id),
                    link_status      = 'manual',
                    linked_by        = :by,
                    linked_at        = now(),
                    issues           = '[\"correct\"]'::jsonb,
                    updated_at       = now()
              WHERE result_id = :id
                AND COALESCE(linked_person_id, person_id) IS NOT NULL
              RETURNING result_id, person_id, linked_person_id"
        );
        try {
            $stmt->execute([':by' => $markedBy, ':id' => $resultId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to mark reconciliation result as correct: ' . $e->getMessage());
        }
    }

    /**
     * Manually link a single reconciliation result to a person.
     */
    public function linkToPerson(int $resultId, int $personId, string $linkedBy): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE reconciliation_results
                SET linked_person_id = :person_id,
                    link_status      = 'manual',
                    linked_by        = :linked_by,
                    linked_at        = now()
              WHERE result_id = :result_id"
        );
        try {
            $stmt->execute([
                ':person_id'  => $personId,
                ':linked_by'  => $linkedBy,
                ':result_id'  => $resultId,
            ]);
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to link reconciliation result: ' . $e->getMessage());
        }
    }

    /**
     * Remove a manual link from a single result.
     * Only acts when link_status = 'manual'; returns false if the row was not manual.
     */
    public function unlinkResult(int $resultId, string $unlinkedBy): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE reconciliation_results
                SET linked_person_id   = NULL,
                    link_status        = 'unlinked',
                    is_service_account = FALSE,
                    linked_by          = :by,
                    linked_at          = now()
              WHERE result_id = :id
                AND link_status = 'manual'"
        );
        try {
            $stmt->execute([':by' => $unlinkedBy, ':id' => $resultId]);
            return $stmt->rowCount() > 0;
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to unlink reconciliation result: ' . $e->getMessage());
        }
    }

    /**
     * Remove manual links from multiple results at once.
     * Skips rows that are not currently 'manual'; returns the count actually changed.
     */
    public function bulkUnlinkResults(array $resultIds, string $unlinkedBy): int
    {
        if (empty($resultIds)) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($resultIds), '?'));
        $stmt = $this->pdo->prepare(
            "UPDATE reconciliation_results
                SET linked_person_id   = NULL,
                    link_status        = 'unlinked',
                    is_service_account = FALSE,
                    linked_by          = ?,
                    linked_at          = now()
              WHERE result_id IN ({$placeholders})
                AND link_status = 'manual'"
        );
        try {
            $stmt->execute(array_merge([$unlinkedBy], array_map('intval', $resultIds)));
            return $stmt->rowCount();
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to bulk unlink reconciliation results: ' . $e->getMessage());
        }
    }

    /**
     * Manually link multiple reconciliation results to the same person.
     */
    public function bulkLinkToPerson(array $resultIds, int $personId, string $linkedBy): int
    {
        if (empty($resultIds)) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($resultIds), '?'));
        $sql = "UPDATE reconciliation_results
                   SET linked_person_id = ?,
                       link_status      = 'manual',
                       linked_by        = ?,
                       linked_at        = now()
                 WHERE result_id IN ({$placeholders})";

        $params = array_merge([$personId, $linkedBy], array_map('intval', $resultIds));

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount();
        } catch (\PDOException $e) {
            throw new \RuntimeException('Failed to bulk link reconciliation results: ' . $e->getMessage());
        }
    }

    /**
     * Returns per-source counts for the summary bar.
     * e.g. [['source_system' => 'cmp', 'total' => 120, 'matched' => 95, 'ghost' => 25], ...]
     *
     * The issues column stores the reconciliation-engine status and is never updated
     * when a row is manually linked.  The counts below compensate for this:
     *
     *   ghost        – only truly unresolved rows (excludes manual links and service accounts)
     *   correct      – auto-correct rows PLUS manually-linked rows (non-service-account).
     *                  Manual links are approximated as correct; the accurate per-row status
     *                  is computed in PHP by enrichResultsWithPersonStatus().
     *   access_issues– rows the engine flagged with access problems that have NOT been
     *                  manually overridden (manual links are excluded; their real compliance
     *                  is only determinable via PHP enrichment).
     */
    public function getSourceSystemSummary(): array
    {
        $sql = "
            SELECT
                COALESCE(rr.source_system, ci.source_system)                     AS source_system,
                COUNT(*)                                                          AS total,
                COUNT(*) FILTER (WHERE rr.person_id        IS NOT NULL
                               OR rr.linked_person_id IS NOT NULL)                AS matched,
                COUNT(*) FILTER (WHERE rr.issues @> '[\"ghost\"]'
                               AND rr.link_status        = 'unlinked'
                               AND rr.is_service_account = FALSE)                 AS ghost,
                COUNT(*) FILTER (WHERE rr.issues @> '[\"correct\"]'
                               OR  (    rr.link_status              = 'manual'
                                    AND rr.linked_person_id        IS NOT NULL
                                    AND rr.is_service_account       = FALSE
                                    AND lp.status IS DISTINCT FROM 'terminated')) AS correct,
                COUNT(*) FILTER (WHERE (   rr.issues @> '[\"missing_access\"]'
                                        OR rr.issues @> '[\"extra_access\"]')
                               AND rr.link_status != 'manual')                    AS access_issues,
                COUNT(*) FILTER (WHERE rr.link_status = 'manual')                 AS manually_linked,
                COUNT(*) FILTER (WHERE rr.is_service_account = TRUE
                               OR rr.issues @> '[\"service_account\"]')          AS service_accounts
            FROM reconciliation_results rr
            LEFT JOIN connector_imports ci ON rr.import_id = ci.import_id
            LEFT JOIN people            lp ON rr.linked_person_id = lp.person_id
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

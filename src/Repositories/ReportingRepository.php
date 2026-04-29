<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class ReportingRepository
{
    public function __construct(private PDO $pdo) {}

    // =========================================================
    // Reconciliation Report
    // =========================================================

    /**
     * Returns all reconciliation results with rich joins, supporting filtering
     * and optional pagination.
     */
    /**
     * Fetch all reconciliation rows needed for PHP-side enrichment and filtering.
     *
     * The `issue` filter is intentionally excluded from SQL: the `issues` column
     * stores the reconciliation-engine status and is never updated when a row is
     * manually linked.  Filtering by `issue` must happen in PHP after calling
     * ReconciliationService::enrichResultsWithPersonStatus(), which computes the
     * authoritative `person_issues` for every row.
     *
     * All fields required by enrichResultsWithPersonStatus() are included:
     * import_id, person_id, linked_person_id, details, first_name, last_name.
     */
    public function getReconciliationReport(array $filters = []): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['source_system'])) {
            $where[]           = "COALESCE(rr.source_system, ci.source_system) = :source";
            $params[':source'] = $filters['source_system'];
        }

        // 'issue' is intentionally omitted — applied post-enrichment in PHP.

        if (!empty($filters['link_status'])) {
            $where[]                = "rr.link_status = :link_status";
            $params[':link_status'] = $filters['link_status'];
        }

        if (!empty($filters['search'])) {
            $where[]           = "(ci.external_id ILIKE :search OR ci.full_name ILIKE :search
                                   OR p.first_name ILIKE :search OR p.last_name ILIKE :search
                                   OR lp.first_name ILIKE :search OR lp.last_name ILIKE :search
                                   OR ci.badge_number ILIKE :search OR p.badge_number ILIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }

        $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $sql = "
            SELECT
                rr.result_id,
                rr.import_id,
                rr.person_id,
                rr.linked_person_id,
                rr.confidence_score,
                rr.issues,
                rr.details,
                rr.link_status,
                rr.is_service_account,
                rr.linked_by,
                rr.linked_at,
                rr.matched_at,
                COALESCE(rr.source_system, ci.source_system) AS source_system,
                ci.external_id,
                ci.full_name                                  AS connector_name,
                ci.badge_number                               AS connector_badge,
                p.first_name,
                p.last_name,
                p.badge_number                                AS person_badge,
                p.status                                      AS person_status,
                lp.first_name                                 AS linked_first_name,
                lp.last_name                                  AS linked_last_name,
                lp.badge_number                               AS linked_badge,
                lp.status                                     AS linked_person_status
            FROM reconciliation_results rr
            LEFT JOIN connector_imports ci ON rr.import_id       = ci.import_id
            LEFT JOIN people            p  ON rr.person_id       = p.person_id
            LEFT JOIN people            lp ON rr.linked_person_id = lp.person_id
            {$whereClause}
            ORDER BY rr.matched_at DESC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * All access data across all systems for one person (person-centric view).
     */
    public function getPersonAccessView(int $personId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                rr.result_id,
                rr.confidence_score,
                rr.issues,
                rr.link_status,
                rr.is_service_account,
                rr.matched_at,
                COALESCE(rr.source_system, ci.source_system) AS source_system,
                ci.external_id,
                ci.full_name AS connector_name,
                ci.badge_number AS connector_badge
            FROM reconciliation_results rr
            LEFT JOIN connector_imports ci ON rr.import_id = ci.import_id
            WHERE rr.person_id = :pid OR rr.linked_person_id = :pid2
            ORDER BY source_system, rr.matched_at DESC
        ");
        $stmt->execute([':pid' => $personId, ':pid2' => $personId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // =========================================================
    // Ghost Access Report
    // =========================================================

    /**
     * Terminated employees who still have active logins in at least one connector.
     * Only unresolved rows (not manually linked or service accounts).
     */
    public function getGhostAccessReport(array $filters = []): array
    {
        $where  = ["rr.issues @> '[\"ghost\"]'", "rr.link_status = 'unlinked'", "rr.is_service_account = FALSE"];
        $params = [];

        if (!empty($filters['source_system'])) {
            $where[]           = "COALESCE(rr.source_system, ci.source_system) = :source";
            $params[':source'] = $filters['source_system'];
        }

        if (!empty($filters['search'])) {
            $where[]           = "(ci.external_id ILIKE :search OR ci.full_name ILIKE :search OR ci.badge_number ILIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }

        $whereClause = 'WHERE ' . implode(' AND ', $where);

        $sql = "
            SELECT
                rr.result_id,
                rr.issues,
                rr.matched_at,
                COALESCE(rr.source_system, ci.source_system) AS source_system,
                ci.external_id,
                ci.full_name     AS connector_name,
                ci.badge_number  AS connector_badge,
                ci.raw_data
            FROM reconciliation_results rr
            LEFT JOIN connector_imports ci ON rr.import_id = ci.import_id
            {$whereClause}
            ORDER BY source_system, ci.full_name
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Summary counts per source system for ghost access.
     */
    public function getGhostSummaryBySource(): array
    {
        $sql = "
            SELECT
                COALESCE(rr.source_system, ci.source_system) AS source_system,
                COUNT(*) AS ghost_count
            FROM reconciliation_results rr
            LEFT JOIN connector_imports ci ON rr.import_id = ci.import_id
            WHERE rr.issues @> '[\"ghost\"]'
              AND rr.link_status = 'unlinked'
              AND rr.is_service_account = FALSE
            GROUP BY COALESCE(rr.source_system, ci.source_system)
            HAVING COALESCE(rr.source_system, ci.source_system) IS NOT NULL
            ORDER BY ghost_count DESC
        ";
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    // =========================================================
    // Access Matrix Compliance Report
    // =========================================================

    /**
     * Job codes with their assigned systems and active person counts.
     * Flags job codes with no people assigned.
     */
    public function getJobCodeCoverage(): array
    {
        $sql = "
            SELECT
                jc.job_code_id,
                jc.job_code,
                jc.description,
                jc.active,
                COUNT(DISTINCT pjc.person_id) AS person_count,
                COALESCE(
                    json_agg(DISTINCT jsonb_build_object('system_id', s.system_id, 'system_name', s.system_name))
                    FILTER (WHERE s.system_id IS NOT NULL),
                    '[]'
                ) AS systems
            FROM job_codes jc
            LEFT JOIN job_code_system jcs  ON jcs.job_code_id = jc.job_code_id
            LEFT JOIN systems           s   ON s.system_id = jcs.system_id
            LEFT JOIN person_job_codes  pjc ON pjc.job_code_id = jc.job_code_id
            LEFT JOIN people            p   ON p.person_id = pjc.person_id AND p.status = 'active'
            GROUP BY jc.job_code_id, jc.job_code, jc.description, jc.active
            ORDER BY jc.job_code
        ";
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Systems with their job code count and usage in reconciliation.
     * Flags systems that have no job codes mapped.
     */
    public function getSystemCoverage(): array
    {
        $sql = "
            SELECT
                s.system_id,
                s.system_name,
                s.active,
                COUNT(DISTINCT jcs.job_code_id)  AS job_code_count,
                COUNT(DISTINCT jc.job_code_id)
                    FILTER (WHERE jc.active = TRUE) AS active_job_code_count
            FROM systems s
            LEFT JOIN job_code_system jcs ON jcs.system_id = s.system_id
            LEFT JOIN job_codes        jc  ON jc.job_code_id = jcs.job_code_id
            GROUP BY s.system_id, s.system_name, s.active
            ORDER BY s.system_name
        ";
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Per-department breakdown: active people, job codes mapped, coverage score.
     */
    public function getDepartmentCompliance(): array
    {
        $sql = "
            SELECT
                d.department_id,
                d.department_name,
                d.active,
                COUNT(DISTINCT p.person_id)   AS active_people,
                COUNT(DISTINCT djc.job_code_id) AS mapped_job_codes,
                -- people that have at least one of the department's expected job codes
                COUNT(DISTINCT pjc.person_id)
                    FILTER (WHERE pjc.job_code_id IS NOT NULL) AS covered_people
            FROM departments d
            LEFT JOIN people p ON p.department_id = d.department_id AND p.status = 'active'
            LEFT JOIN department_job_codes djc ON djc.department_id = d.department_id
            LEFT JOIN person_job_codes pjc
                   ON pjc.person_id = p.person_id
                  AND pjc.job_code_id = djc.job_code_id
            GROUP BY d.department_id, d.department_name, d.active
            ORDER BY d.department_name
        ";
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getTurnoverByMonth(string $dateFrom, string $dateTo): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                TO_CHAR(DATE_TRUNC('month', start_or_effective_date), 'YYYY-MM')  AS month,
                TO_CHAR(DATE_TRUNC('month', start_or_effective_date), 'Mon YYYY') AS month_label,
                COUNT(*) FILTER (WHERE request_type = 'new_hire')      AS new_hires,
                COUNT(*) FILTER (WHERE request_type = 'rehire')        AS rehires,
                COUNT(*) FILTER (WHERE request_type = 'termination')   AS terminations
            FROM hr_requests
            WHERE start_or_effective_date BETWEEN :date_from AND :date_to
              AND start_or_effective_date IS NOT NULL
              AND request_type IN ('new_hire', 'rehire', 'termination')
            GROUP BY DATE_TRUNC('month', start_or_effective_date)
            ORDER BY DATE_TRUNC('month', start_or_effective_date)
        ");
        $stmt->execute([':date_from' => $dateFrom, ':date_to' => $dateTo]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // =========================================================
    // Audit Trail Report
    // =========================================================

    public function getAuditTrail(array $filters = [], int $limit = 200, int $offset = 0): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['action'])) {
            $where[]            = "action = :action";
            $params[':action']  = $filters['action'];
        }

        if (!empty($filters['username'])) {
            $where[]              = "username ILIKE :username";
            $params[':username']  = '%' . $filters['username'] . '%';
        }

        if (!empty($filters['badge_number'])) {
            $where[]                  = "badge_number ILIKE :badge_number";
            $params[':badge_number']  = '%' . $filters['badge_number'] . '%';
        }

        if (!empty($filters['date_from'])) {
            $where[]                = "created_at >= :date_from";
            $params[':date_from']   = $filters['date_from'] . ' 00:00:00';
        }

        if (!empty($filters['date_to'])) {
            $where[]              = "created_at <= :date_to";
            $params[':date_to']   = $filters['date_to'] . ' 23:59:59';
        }

        $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $sql = "
            SELECT id, username, action, badge_number, details, ip_address, created_at
            FROM hr_audit_log
            {$whereClause}
            ORDER BY created_at DESC
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countAuditTrail(array $filters = []): int
    {
        $where  = [];
        $params = [];

        if (!empty($filters['action'])) {
            $where[]            = "action = :action";
            $params[':action']  = $filters['action'];
        }
        if (!empty($filters['username'])) {
            $where[]              = "username ILIKE :username";
            $params[':username']  = '%' . $filters['username'] . '%';
        }
        if (!empty($filters['badge_number'])) {
            $where[]                  = "badge_number ILIKE :badge_number";
            $params[':badge_number']  = '%' . $filters['badge_number'] . '%';
        }
        if (!empty($filters['date_from'])) {
            $where[]              = "created_at >= :date_from";
            $params[':date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[]            = "created_at <= :date_to";
            $params[':date_to'] = $filters['date_to'] . ' 23:59:59';
        }

        $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM hr_audit_log {$whereClause}");
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /** Distinct action types for the filter dropdown. */
    public function getDistinctAuditActions(): array
    {
        return $this->pdo->query(
            "SELECT DISTINCT action FROM hr_audit_log ORDER BY action"
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Available source systems from reconciliation results. */
    public function getDistinctSourceSystems(): array
    {
        return $this->pdo->query(
            "SELECT DISTINCT COALESCE(rr.source_system, ci.source_system) AS src
             FROM reconciliation_results rr
             LEFT JOIN connector_imports ci ON rr.import_id = ci.import_id
             WHERE COALESCE(rr.source_system, ci.source_system) IS NOT NULL
             ORDER BY src"
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    // =========================================================
    // Turnover Report
    // =========================================================

    /**
     * Overall turnover summary for a date range.
     * Returns total hires, terminations, rehires, transfers, net change,
     * and an approximate turnover % using current active headcount.
     */
    public function getTurnoverSummary(string $dateFrom, string $dateTo): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                COUNT(*) FILTER (WHERE request_type IN ('new_hire','rehire'))  AS total_hires,
                COUNT(*) FILTER (WHERE request_type = 'termination')           AS total_terminations,
                COUNT(*) FILTER (WHERE request_type = 'transfer')              AS total_transfers,
                COUNT(*) FILTER (WHERE request_type = 'new_hire')              AS new_hires,
                COUNT(*) FILTER (WHERE request_type = 'rehire')                AS rehires
            FROM hr_requests
            WHERE start_or_effective_date BETWEEN :date_from AND :date_to
              AND start_or_effective_date IS NOT NULL
        ");
        $stmt->execute([':date_from' => $dateFrom, ':date_to' => $dateTo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $activeCount = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM people WHERE status = 'active'"
        )->fetchColumn();

        $terminations = (int)($row['total_terminations'] ?? 0);
        $hires        = (int)($row['total_hires'] ?? 0);
        $headcount    = $activeCount > 0 ? $activeCount : 1;

        // Annualized turnover % = (terminations / avg headcount) * 100
        // Approximate avg headcount as current active + terminations (rough start-of-period proxy)
        $avgHeadcount   = max(1, $headcount + $terminations);
        $turnoverPct    = round($terminations / $avgHeadcount * 100, 1);

        return array_merge($row ?? [], [
            'active_headcount' => $activeCount,
            'net_change'       => $hires - $terminations,
            'turnover_pct'     => $turnoverPct,
        ]);
    }

    /**
     * Turnover breakdown by department for a date range.
     * Uses the department text snapshot stored on each HR request.
     */
    public function getTurnoverByDepartment(string $dateFrom, string $dateTo): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                COALESCE(NULLIF(TRIM(r.department), ''), '(No Department)') AS department,
                COUNT(*) FILTER (WHERE r.request_type = 'new_hire')              AS new_hires,
                COUNT(*) FILTER (WHERE r.request_type = 'rehire')                AS rehires,
                COUNT(*) FILTER (WHERE r.request_type IN ('new_hire','rehire'))  AS hires,
                COUNT(*) FILTER (WHERE r.request_type = 'termination')           AS terminations,
                COUNT(*) FILTER (WHERE r.request_type = 'transfer')              AS transfers
            FROM hr_requests r
            WHERE r.start_or_effective_date BETWEEN :date_from AND :date_to
              AND r.start_or_effective_date IS NOT NULL
            GROUP BY COALESCE(NULLIF(TRIM(r.department), ''), '(No Department)')
            ORDER BY terminations DESC, hires DESC
        ");
        $stmt->execute([':date_from' => $dateFrom, ':date_to' => $dateTo]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(function (array $r): array {
            $hires = (int)$r['hires'];
            $terms = (int)$r['terminations'];
            $headcount = $hires + $terms;
            return array_merge($r, [
                'net_change'   => $hires - $terms,
                'turnover_pct' => $headcount > 0 ? round($terms / $headcount * 100, 1) : 0,
            ]);
        }, $rows);
    }

    /**
     * Detailed list of HR actions in a date range, optionally filtered by type.
     */
    public function getTurnoverDetails(string $dateFrom, string $dateTo, string $requestType = ''): array
    {
        $where  = ["start_or_effective_date BETWEEN :date_from AND :date_to",
                   "start_or_effective_date IS NOT NULL"];
        $params = [':date_from' => $dateFrom, ':date_to' => $dateTo];

        if ($requestType !== '') {
            $where[]              = "request_type = :rtype";
            $params[':rtype']     = $requestType;
        } else {
            $where[] = "request_type IN ('new_hire','rehire','termination')";
        }

        $sql = "
            SELECT request_id, request_type, first_name, last_name, badge_number,
                   department, title, start_or_effective_date, submitted_by, submitted_at,
                   (start_or_effective_date - submitted_at::date) AS lead_days
            FROM hr_requests
            WHERE " . implode(' AND ', $where) . "
            ORDER BY start_or_effective_date DESC, last_name, first_name
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // =========================================================
    // Service Anniversaries Report
    // =========================================================

    /**
     * All active employees with their derived hire date (earliest new_hire or rehire
     * HR request), years of service, and next anniversary date.
     * Only returns people who have at least one qualifying HR request.
     */
    public function getAnniversaries(array $filters = []): array
    {
        $where  = ["p.status = 'active'"];
        $params = [];

        if (!empty($filters['department_id'])) {
            $where[]                  = "p.department_id = :dept_id";
            $params[':dept_id']       = (int)$filters['department_id'];
        }

        if (!empty($filters['min_years'])) {
            // Applied in HAVING after aggregation — handled below
        }

        $whereClause = 'WHERE ' . implode(' AND ', $where);

        $havingParts = ["MIN(hr.start_or_effective_date) IS NOT NULL"];
        if (!empty($filters['min_years'])) {
            $havingParts[] = "EXTRACT(YEAR FROM AGE(CURRENT_DATE, MIN(hr.start_or_effective_date))) >= " . (int)$filters['min_years'];
        }
        if (!empty($filters['upcoming_days'])) {
            // Next anniversary within N days
            $havingParts[] = "
                (
                    DATE_TRUNC('year', CURRENT_DATE) +
                    (MIN(hr.start_or_effective_date) - DATE_TRUNC('year', MIN(hr.start_or_effective_date)))
                    + CASE
                        WHEN (
                            DATE_TRUNC('year', CURRENT_DATE) +
                            (MIN(hr.start_or_effective_date) - DATE_TRUNC('year', MIN(hr.start_or_effective_date)))
                        ) < CURRENT_DATE
                        THEN INTERVAL '1 year'
                        ELSE INTERVAL '0'
                      END
                )::date
                BETWEEN CURRENT_DATE AND CURRENT_DATE + INTERVAL '" . (int)$filters['upcoming_days'] . " days'
            ";
        }

        $havingClause = 'HAVING ' . implode(' AND ', $havingParts);

        $sql = "
            SELECT
                p.person_id,
                p.badge_number,
                p.first_name,
                p.last_name,
                d.department_name,
                MIN(hr.start_or_effective_date)::date                              AS hire_date,
                EXTRACT(YEAR FROM AGE(CURRENT_DATE,
                    MIN(hr.start_or_effective_date)))::int                          AS years_of_service,
                (
                    DATE_TRUNC('year', CURRENT_DATE) +
                    (MIN(hr.start_or_effective_date) - DATE_TRUNC('year',
                        MIN(hr.start_or_effective_date)))
                    + CASE
                        WHEN (
                            DATE_TRUNC('year', CURRENT_DATE) +
                            (MIN(hr.start_or_effective_date) - DATE_TRUNC('year',
                                MIN(hr.start_or_effective_date)))
                        ) < CURRENT_DATE
                        THEN INTERVAL '1 year'
                        ELSE INTERVAL '0'
                      END
                )::date                                                             AS next_anniversary,
                (
                    (
                        DATE_TRUNC('year', CURRENT_DATE) +
                        (MIN(hr.start_or_effective_date) - DATE_TRUNC('year',
                            MIN(hr.start_or_effective_date)))
                        + CASE
                            WHEN (
                                DATE_TRUNC('year', CURRENT_DATE) +
                                (MIN(hr.start_or_effective_date) - DATE_TRUNC('year',
                                    MIN(hr.start_or_effective_date)))
                            ) < CURRENT_DATE
                            THEN INTERVAL '1 year'
                            ELSE INTERVAL '0'
                          END
                    )::date - CURRENT_DATE
                )                                                                   AS days_until_anniversary
            FROM people p
            LEFT JOIN departments d ON d.department_id = p.department_id
            LEFT JOIN hr_requests hr
                   ON hr.badge_number = p.badge_number
                  AND hr.request_type IN ('new_hire', 'rehire')
                  AND hr.start_or_effective_date IS NOT NULL
            {$whereClause}
            GROUP BY p.person_id, p.badge_number, p.first_name, p.last_name, d.department_name
            {$havingClause}
            ORDER BY next_anniversary, p.last_name, p.first_name
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Upcoming anniversary counts (30 / 60 / 90 days) for dashboard badge. */
    public function getUpcomingAnniversaryCounts(): array
    {
        $sql = "
            SELECT
                COUNT(*) FILTER (WHERE days BETWEEN 0 AND 30)  AS next_30,
                COUNT(*) FILTER (WHERE days BETWEEN 0 AND 60)  AS next_60,
                COUNT(*) FILTER (WHERE days BETWEEN 0 AND 90)  AS next_90
            FROM (
                SELECT
                    (
                        DATE_TRUNC('year', CURRENT_DATE) +
                        (MIN(hr.start_or_effective_date) - DATE_TRUNC('year',
                            MIN(hr.start_or_effective_date)))
                        + CASE
                            WHEN (
                                DATE_TRUNC('year', CURRENT_DATE) +
                                (MIN(hr.start_or_effective_date) - DATE_TRUNC('year',
                                    MIN(hr.start_or_effective_date)))
                            ) < CURRENT_DATE
                            THEN INTERVAL '1 year'
                            ELSE INTERVAL '0'
                          END
                    )::date - CURRENT_DATE AS days
                FROM people p
                LEFT JOIN hr_requests hr
                       ON hr.badge_number = p.badge_number
                      AND hr.request_type IN ('new_hire', 'rehire')
                      AND hr.start_or_effective_date IS NOT NULL
                WHERE p.status = 'active'
                GROUP BY p.person_id
                HAVING MIN(hr.start_or_effective_date) IS NOT NULL
            ) sub
        ";
        $row = $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC);
        return $row ?: ['next_30' => 0, 'next_60' => 0, 'next_90' => 0];
    }

    /** Active headcount for the dashboard card. */
    public function getActiveHeadcount(): int
    {
        return (int) $this->pdo->query(
            "SELECT COUNT(*) FROM people WHERE status = 'active'"
        )->fetchColumn();
    }

    // =========================================================
    // HR Activity Report
    // =========================================================

    /**
     * Summary KPIs for a period: counts by request type, by status,
     * and average lead time (days between submission and effective date).
     */
    public function getHrActivitySummary(string $dateFrom, string $dateTo): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                COUNT(*)                                                            AS total,
                COUNT(*) FILTER (WHERE request_type = 'new_hire')                  AS new_hires,
                COUNT(*) FILTER (WHERE request_type = 'rehire')                    AS rehires,
                COUNT(*) FILTER (WHERE request_type = 'transfer')                  AS transfers,
                COUNT(*) FILTER (WHERE request_type = 'termination')               AS terminations,
                COUNT(*) FILTER (WHERE status IN ('submitted','in_progress'))       AS pending,
                COUNT(*) FILTER (WHERE status = 'completed')                        AS completed,
                COUNT(*) FILTER (WHERE status = 'cancelled')                        AS cancelled,
                ROUND(AVG(
                    CASE WHEN start_or_effective_date IS NOT NULL
                    THEN start_or_effective_date - submitted_at::date
                    END
                ))                                                                  AS avg_lead_days
            FROM hr_requests
            WHERE submitted_at::date BETWEEN :date_from AND :date_to
        ");
        $stmt->execute([':date_from' => $dateFrom, ':date_to' => $dateTo]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Monthly breakdown of request counts for trend display.
     * Returns one row per month with counts by type.
     */
    public function getHrActivityByMonth(string $dateFrom, string $dateTo): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                TO_CHAR(DATE_TRUNC('month', submitted_at), 'YYYY-MM')  AS month,
                TO_CHAR(DATE_TRUNC('month', submitted_at), 'Mon YYYY') AS month_label,
                COUNT(*) FILTER (WHERE request_type = 'new_hire')      AS new_hires,
                COUNT(*) FILTER (WHERE request_type = 'rehire')        AS rehires,
                COUNT(*) FILTER (WHERE request_type = 'transfer')      AS transfers,
                COUNT(*) FILTER (WHERE request_type = 'termination')   AS terminations,
                COUNT(*)                                               AS total
            FROM hr_requests
            WHERE submitted_at::date BETWEEN :date_from AND :date_to
            GROUP BY DATE_TRUNC('month', submitted_at)
            ORDER BY DATE_TRUNC('month', submitted_at)
        ");
        $stmt->execute([':date_from' => $dateFrom, ':date_to' => $dateTo]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Pending requests (submitted or in_progress) with full detail.
     */
    public function getPendingRequests(): array
    {
        return $this->pdo->query("
            SELECT request_id, request_type, status, first_name, last_name,
                   badge_number, department, title, start_or_effective_date,
                   submitted_by, submitted_at, it_action_due_at,
                   (CURRENT_DATE - submitted_at::date) AS days_open
            FROM hr_requests
            WHERE status IN ('submitted','in_progress')
            ORDER BY submitted_at ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * All HR requests in a period for CSV export.
     */
    public function getHrActivityDetails(string $dateFrom, string $dateTo, string $requestType = '', string $status = ''): array
    {
        $where  = ["submitted_at::date BETWEEN :date_from AND :date_to"];
        $params = [':date_from' => $dateFrom, ':date_to' => $dateTo];

        if ($requestType !== '') {
            $where[]          = "request_type = :rtype";
            $params[':rtype'] = $requestType;
        }
        if ($status !== '') {
            $where[]            = "status = :status";
            $params[':status']  = $status;
        }

        $sql = "
            SELECT request_id, request_type, status, first_name, last_name,
                   badge_number, department, title, start_or_effective_date,
                   submitted_by, submitted_at,
                   (start_or_effective_date - submitted_at::date) AS lead_days
            FROM hr_requests
            WHERE " . implode(' AND ', $where) . "
            ORDER BY submitted_at DESC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // =========================================================
    // Employee Movement Report
    // =========================================================

    /**
     * Recent employee movements (transfers, terminations, rehires) with filters.
     */
    public function getEmployeeMovements(array $filters = [], int $limit = 200, int $offset = 0): array
    {
        $where  = ["request_type IN ('transfer','termination','rehire')"];
        $params = [];

        if (!empty($filters['request_type'])) {
            $where[]          = "request_type = :rtype";
            $params[':rtype'] = $filters['request_type'];
        }
        if (!empty($filters['department'])) {
            $where[]            = "TRIM(department) ILIKE :dept";
            $params[':dept']    = '%' . $filters['department'] . '%';
        }
        if (!empty($filters['date_from'])) {
            $where[]              = "start_or_effective_date >= :date_from";
            $params[':date_from'] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[]            = "start_or_effective_date <= :date_to";
            $params[':date_to'] = $filters['date_to'];
        }
        if (!empty($filters['search'])) {
            $where[]           = "(first_name ILIKE :search OR last_name ILIKE :search OR badge_number ILIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }

        $sql = "
            SELECT request_id, request_type, status, first_name, last_name,
                   badge_number, department, title, start_or_effective_date,
                   submitted_by, submitted_at
            FROM hr_requests
            WHERE " . implode(' AND ', $where) . "
            ORDER BY start_or_effective_date DESC, submitted_at DESC
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countEmployeeMovements(array $filters = []): int
    {
        $where  = ["request_type IN ('transfer','termination','rehire')"];
        $params = [];

        if (!empty($filters['request_type'])) {
            $where[]          = "request_type = :rtype";
            $params[':rtype'] = $filters['request_type'];
        }
        if (!empty($filters['department'])) {
            $where[]         = "TRIM(department) ILIKE :dept";
            $params[':dept'] = '%' . $filters['department'] . '%';
        }
        if (!empty($filters['date_from'])) {
            $where[]              = "start_or_effective_date >= :date_from";
            $params[':date_from'] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[]            = "start_or_effective_date <= :date_to";
            $params[':date_to'] = $filters['date_to'];
        }
        if (!empty($filters['search'])) {
            $where[]           = "(first_name ILIKE :search OR last_name ILIKE :search OR badge_number ILIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }

        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM hr_requests WHERE " . implode(' AND ', $where)
        );
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Movement summary: counts by type in the last N days for the dashboard card.
     */
    public function getMovementSummary(int $days = 90): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                COUNT(*) FILTER (WHERE request_type = 'transfer')    AS transfers,
                COUNT(*) FILTER (WHERE request_type = 'termination') AS terminations,
                COUNT(*) FILTER (WHERE request_type = 'rehire')      AS rehires
            FROM hr_requests
            WHERE request_type IN ('transfer','termination','rehire')
              AND start_or_effective_date >= CURRENT_DATE - INTERVAL ':days days'
        ");
        // Interval param doesn't bind cleanly; use direct interpolation after casting
        $stmt = $this->pdo->prepare("
            SELECT
                COUNT(*) FILTER (WHERE request_type = 'transfer')    AS transfers,
                COUNT(*) FILTER (WHERE request_type = 'termination') AS terminations,
                COUNT(*) FILTER (WHERE request_type = 'rehire')      AS rehires
            FROM hr_requests
            WHERE request_type IN ('transfer','termination','rehire')
              AND start_or_effective_date >= CURRENT_DATE - (:days || ' days')::interval
        ");
        $stmt->bindValue(':days', $days, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: ['transfers' => 0, 'terminations' => 0, 'rehires' => 0];
    }

    // =========================================================
    // HR Compliance Report
    // =========================================================

    /**
     * Active employees with no active job code assignments.
     */
    public function getPeopleWithoutJobCodes(): array
    {
        return $this->pdo->query("
            SELECT p.person_id, p.badge_number, p.first_name, p.last_name,
                   p.status, d.department_name, p.created_at
            FROM people p
            LEFT JOIN departments d ON d.department_id = p.department_id
            WHERE p.status = 'active'
              AND NOT EXISTS (
                  SELECT 1 FROM person_job_codes pjc
                  WHERE pjc.person_id = p.person_id
                    AND pjc.end_date IS NULL
              )
            ORDER BY p.last_name, p.first_name
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPeopleWithoutProxCards(): array
    {
        return $this->pdo->query("
            SELECT p.person_id, p.badge_number, p.first_name, p.last_name,
                   p.status, d.department_name, p.created_at
            FROM people p
            LEFT JOIN departments d ON d.department_id = p.department_id
            WHERE p.status = 'active'
              AND (p.prox_card_number IS NULL OR TRIM(p.prox_card_number) = '')
            ORDER BY p.last_name, p.first_name
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPeopleWithoutDepartment(): array
    {
        return $this->pdo->query("
            SELECT p.person_id, p.badge_number, p.first_name, p.last_name,
                   p.status, p.created_at
            FROM people p
            WHERE p.status = 'active'
              AND p.department_id IS NULL
            ORDER BY p.last_name, p.first_name
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Count-only summary for the compliance dashboard card.
     */
    public function getHrComplianceSummary(): array
    {
        $noJobCodes = (int) $this->pdo->query("
            SELECT COUNT(*) FROM people p
            WHERE p.status = 'active'
              AND NOT EXISTS (
                  SELECT 1 FROM person_job_codes pjc
                  WHERE pjc.person_id = p.person_id AND pjc.end_date IS NULL
              )
        ")->fetchColumn();

        $noProxCard = (int) $this->pdo->query("
            SELECT COUNT(*) FROM people
            WHERE status = 'active'
              AND (prox_card_number IS NULL OR TRIM(prox_card_number) = '')
        ")->fetchColumn();

        $noDept = (int) $this->pdo->query("
            SELECT COUNT(*) FROM people
            WHERE status = 'active' AND department_id IS NULL
        ")->fetchColumn();

        $pending = (int) $this->pdo->query("
            SELECT COUNT(*) FROM hr_requests
            WHERE status IN ('submitted','in_progress')
        ")->fetchColumn();

        $outOfCompliance = (int) $this->pdo->query("
            SELECT COUNT(*) FROM hr_requests
            WHERE status = 'out_of_compliance'
        ")->fetchColumn();

        $neverStarted = (int) $this->pdo->query("
            SELECT COUNT(*) FROM hr_requests
            WHERE status = 'never_started'
        ")->fetchColumn();

        return [
            'no_job_codes'      => $noJobCodes,
            'no_prox_card'      => $noProxCard,
            'no_department'     => $noDept,
            'pending_requests'  => $pending,
            'out_of_compliance' => $outOfCompliance,
            'never_started'     => $neverStarted,
            'total_issues'      => $noJobCodes + $noProxCard + $noDept + $outOfCompliance,
        ];
    }

    // =========================================================
    // Out-of-Compliance Requests
    // =========================================================

    public function getOutOfComplianceRequests(): array
    {
        return $this->pdo->query("
            SELECT
                r.request_id,
                r.request_type,
                r.status,
                r.first_name,
                r.last_name,
                r.badge_number,
                r.department,
                r.title,
                r.start_or_effective_date,
                r.submitted_by,
                r.submitted_at,
                r.it_action_due_at,
                r.compliance_flagged_at,
                EXTRACT(EPOCH FROM (NOW() - r.it_action_due_at)) / 3600 AS hours_overdue
            FROM hr_requests r
            WHERE r.status = 'out_of_compliance'
            ORDER BY r.it_action_due_at ASC
        ")->fetchAll();
    }

    public function getNeverStartedRequests(): array
    {
        return $this->pdo->query("
            SELECT
                r.request_id,
                r.request_type,
                r.status,
                r.first_name,
                r.last_name,
                r.badge_number,
                r.department,
                r.title,
                r.start_or_effective_date,
                r.submitted_by,
                r.submitted_at,
                r.it_action_due_at,
                EXTRACT(EPOCH FROM (r.it_action_due_at - NOW())) / 3600 AS hours_remaining
            FROM hr_requests r
            WHERE r.status = 'never_started'
            ORDER BY r.it_action_due_at ASC NULLS LAST
        ")->fetchAll();
    }

    // =========================================================
    // Ghost Compliance Dashboard
    // =========================================================

    public function getGhostComplianceSummary(): array
    {
        $sql = "
            WITH latest_terminations AS (
                SELECT badge_number, MAX(start_or_effective_date) AS termination_date
                FROM hr_requests
                WHERE request_type = 'termination' AND start_or_effective_date IS NOT NULL
                GROUP BY badge_number
            ),
            term_people AS (
                SELECT
                    p.person_id,
                    COALESCE(lt.termination_date, p.updated_at::date) AS termination_date
                FROM people p
                LEFT JOIN latest_terminations lt ON lt.badge_number = p.badge_number
                WHERE p.status = 'terminated'
            ),
            active_ghosts AS (
                SELECT DISTINCT tp.person_id, tp.termination_date
                FROM term_people tp
                JOIN reconciliation_results rr
                    ON (rr.person_id = tp.person_id OR rr.linked_person_id = tp.person_id)
                LEFT JOIN connector_imports ci ON rr.import_id = ci.import_id
                WHERE rr.is_service_account = FALSE
                  AND COALESCE(rr.source_system, ci.source_system) IS NOT NULL
            )
            SELECT
                COUNT(*)                                                         AS total_ghosts,
                COALESCE(ROUND(AVG(CURRENT_DATE - termination_date))::int, 0)   AS avg_days_overdue,
                COALESCE(MAX(CURRENT_DATE - termination_date), 0)               AS max_days_overdue
            FROM active_ghosts
        ";

        $summary = $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC) ?: [
            'total_ghosts'     => 0,
            'avg_days_overdue' => 0,
            'max_days_overdue' => 0,
        ];

        $bySrc = $this->pdo->query("
            WITH latest_terminations AS (
                SELECT badge_number, MAX(start_or_effective_date) AS termination_date
                FROM hr_requests
                WHERE request_type = 'termination' AND start_or_effective_date IS NOT NULL
                GROUP BY badge_number
            ),
            term_people AS (
                SELECT p.person_id
                FROM people p
                LEFT JOIN latest_terminations lt ON lt.badge_number = p.badge_number
                WHERE p.status = 'terminated'
            )
            SELECT
                COALESCE(rr.source_system, ci.source_system) AS source_system,
                COUNT(DISTINCT tp.person_id)                  AS ghost_count
            FROM term_people tp
            JOIN reconciliation_results rr
                ON (rr.person_id = tp.person_id OR rr.linked_person_id = tp.person_id)
            LEFT JOIN connector_imports ci ON rr.import_id = ci.import_id
            WHERE rr.is_service_account = FALSE
              AND COALESCE(rr.source_system, ci.source_system) IS NOT NULL
            GROUP BY COALESCE(rr.source_system, ci.source_system)
            ORDER BY ghost_count DESC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $summary['by_connector'] = $bySrc;
        return $summary;
    }

    public function getGhostComplianceDetails(array $filters = []): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['source_system'])) {
            $where[]                  = "COALESCE(rr.source_system, ci.source_system) = :source_system";
            $params[':source_system'] = $filters['source_system'];
        }

        if (!empty($filters['search'])) {
            $where[]           = "(p.first_name ILIKE :search OR p.last_name ILIKE :search OR p.badge_number ILIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }

        $extraWhere = $where ? ' AND ' . implode(' AND ', $where) : '';

        $sql = "
            WITH latest_terminations AS (
                SELECT badge_number, MAX(start_or_effective_date) AS termination_date
                FROM hr_requests
                WHERE request_type = 'termination' AND start_or_effective_date IS NOT NULL
                GROUP BY badge_number
            ),
            term_people AS (
                SELECT
                    p.person_id,
                    p.first_name,
                    p.last_name,
                    p.badge_number,
                    COALESCE(lt.termination_date, p.updated_at::date) AS termination_date
                FROM people p
                LEFT JOIN latest_terminations lt ON lt.badge_number = p.badge_number
                WHERE p.status = 'terminated'
            )
            SELECT
                tp.person_id,
                tp.first_name,
                tp.last_name,
                tp.badge_number,
                tp.termination_date,
                array_agg(DISTINCT COALESCE(rr.source_system, ci.source_system))
                    FILTER (WHERE COALESCE(rr.source_system, ci.source_system) IS NOT NULL) AS active_systems,
                COUNT(DISTINCT COALESCE(rr.source_system, ci.source_system))                AS system_count,
                (CURRENT_DATE - tp.termination_date)                                        AS days_overdue
            FROM term_people tp
            JOIN reconciliation_results rr
                ON (rr.person_id = tp.person_id OR rr.linked_person_id = tp.person_id)
            LEFT JOIN connector_imports ci ON rr.import_id = ci.import_id
            WHERE rr.is_service_account = FALSE
              AND COALESCE(rr.source_system, ci.source_system) IS NOT NULL
              {$extraWhere}
            GROUP BY tp.person_id, tp.first_name, tp.last_name, tp.badge_number, tp.termination_date
            HAVING COUNT(DISTINCT COALESCE(rr.source_system, ci.source_system)) > 0
            ORDER BY days_overdue DESC NULLS LAST, tp.last_name, tp.first_name
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($filters['min_days'])) {
            $min  = (int)$filters['min_days'];
            $rows = array_values(array_filter($rows, fn($r) => (int)($r['days_overdue'] ?? 0) >= $min));
        }

        return array_map(function (array $r): array {
            $days            = (int)($r['days_overdue'] ?? 0);
            $r['risk_level'] = match(true) {
                $days >= 90 => 'critical',
                $days >= 31 => 'high',
                $days >= 8  => 'medium',
                default     => 'low',
            };
            $raw = $r['active_systems'];
            if (is_string($raw)) {
                $raw                  = trim($raw, '{}');
                $r['active_systems']  = $raw !== '' ? explode(',', $raw) : [];
            } else {
                $r['active_systems'] = [];
            }
            return $r;
        }, $rows);
    }

    public function getTerminationComplianceMetrics(int $days = 90): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                COUNT(*) FILTER (WHERE request_type = 'termination')                          AS total_terminations,
                COUNT(*) FILTER (WHERE request_type = 'termination'
                                   AND status = 'completed')                                   AS completed,
                COUNT(*) FILTER (WHERE request_type = 'termination'
                                   AND status IN ('out_of_compliance','never_started'))        AS overdue,
                COUNT(*) FILTER (WHERE request_type = 'termination'
                                   AND status = 'out_of_compliance')                           AS out_of_compliance,
                COUNT(*) FILTER (WHERE request_type = 'termination'
                                   AND status = 'never_started')                               AS never_started,
                COUNT(*) FILTER (WHERE request_type = 'termination'
                                   AND status = 'completed'
                                   AND (it_action_due_at IS NULL
                                        OR it_completed_at IS NULL
                                        OR it_completed_at <= it_action_due_at))               AS completed_on_time
            FROM hr_requests
            WHERE request_type = 'termination'
              AND submitted_at >= CURRENT_DATE - (:days || ' days')::interval
        ");
        $stmt->bindValue(':days', $days, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $total     = max(1, (int)($row['total_terminations'] ?? 0));
        $completed = max(1, (int)($row['completed'] ?? 0));
        $onTime    = (int)($row['completed_on_time'] ?? 0);
        $overdue   = (int)($row['overdue'] ?? 0);

        $row['compliance_rate']   = round($onTime    / $completed * 100, 1);
        $row['completion_rate']   = round($completed / $total     * 100, 1);
        $row['overdue_rate']      = round($overdue   / $total     * 100, 1);

        $manualRow = $this->pdo->query("
            SELECT
                COUNT(*) FILTER (WHERE rr.link_status = 'manual') AS manual_links,
                COUNT(*)                                           AS total_links
            FROM reconciliation_results rr
            WHERE EXISTS (
                SELECT 1 FROM people p
                WHERE p.status = 'terminated'
                  AND (p.person_id = rr.person_id OR p.person_id = rr.linked_person_id)
            )
        ")->fetch(PDO::FETCH_ASSOC);

        $totalLinks  = max(1, (int)($manualRow['total_links']  ?? 0));
        $manualLinks = (int)($manualRow['manual_links'] ?? 0);

        $row['manual_intervention_rate'] = round($manualLinks / $totalLinks * 100, 1);
        $row['manual_links']             = $manualLinks;
        $row['total_links']              = $totalLinks;
        $row['period_days']              = $days;

        return $row;
    }
}

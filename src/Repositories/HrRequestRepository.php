<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class HrRequestRepository
{
    public function __construct(private PDO $pdo) {}

    // ──────────────────────────────────────────────────────────────
    // Compliance automation
    // ──────────────────────────────────────────────────────────────

    /**
     * Scan for overdue requests and flip them to out_of_compliance.
     * Safe to call on every page load — returns count of newly flagged rows.
     */
    public function checkAndFlagOverdue(): int
    {
        $stmt = $this->pdo->prepare("
            UPDATE hr_requests
               SET status                = 'out_of_compliance'::hr_request_status,
                   compliance_flagged_at = NOW()
             WHERE status IN (
                       'submitted'::hr_request_status,
                       'in_progress'::hr_request_status,
                       'never_started'::hr_request_status
                   )
               AND it_action_due_at IS NOT NULL
               AND it_action_due_at < NOW()
        ");
        $stmt->execute();
        return $stmt->rowCount();
    }

    // ──────────────────────────────────────────────────────────────
    // Single-record lookup
    // ──────────────────────────────────────────────────────────────

    public function findById(int $requestId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                r.request_id,
                r.request_type,
                r.status,
                r.first_name,
                r.last_name,
                r.badge_number,
                r.prox_card_number,
                r.start_or_effective_date,
                r.department,
                r.title,
                r.notes,
                r.submitted_by,
                r.submitted_at,
                r.it_action_due_at,
                r.compliance_flagged_at,
                r.it_completed_at,
                COALESCE(
                    string_agg(
                        COALESCE(NULLIF(TRIM(jc.description), ''), '(No description)'),
                        ', ' ORDER BY rp.sort_order
                    ),
                    ''
                ) AS positions_display
            FROM hr_requests r
            LEFT JOIN hr_request_positions rp ON rp.request_id = r.request_id
                AND rp.kind = CASE
                    WHEN r.request_type = 'termination'::hr_request_type THEN 'remove'::hr_position_kind
                    ELSE 'requested'::hr_position_kind
                END
            LEFT JOIN job_codes jc ON jc.job_code_id = rp.job_code_id
            WHERE r.request_id = :id
            GROUP BY
                r.request_id, r.request_type, r.status, r.first_name, r.last_name,
                r.badge_number, r.prox_card_number, r.start_or_effective_date,
                r.department, r.title, r.notes, r.submitted_by, r.submitted_at,
                r.it_action_due_at, r.compliance_flagged_at, r.it_completed_at
        ");
        $stmt->execute([':id' => $requestId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    // ──────────────────────────────────────────────────────────────
    // Status & compliance mutations
    // ──────────────────────────────────────────────────────────────

    public function updateStatus(int $requestId, string $status): void
    {
        $completedAt = ($status === 'completed') ? 'NOW()' : 'NULL';
        $this->pdo->prepare("
            UPDATE hr_requests
               SET status         = :status::hr_request_status,
                   it_completed_at = {$completedAt}
             WHERE request_id = :id
        ")->execute([':status' => $status, ':id' => $requestId]);
    }

    /**
     * Stamp applied_at = now() on a request so subsequent runs of the
     * "apply pending" cron skip it. Called from HrController::applyHrRequest
     * (and from submit handlers when an immediately-effective request is
     * eager-applied at submit time).
     */
    public function markApplied(int $requestId): void
    {
        $this->pdo->prepare(
            "UPDATE hr_requests SET applied_at = NOW() WHERE request_id = :id"
        )->execute([':id' => $requestId]);
    }

    /**
     * Find completed requests whose effective date has arrived but which
     * have not yet been applied to people / person_job_codes. Used by
     * bin/apply-pending-hr-requests.php (cron).
     *
     * Cancelled and never_started requests are excluded by the status
     * filter — applied_at stays NULL on them forever, ignoring the
     * pending change as the spec requires.
     */
    public function findReadyToApply(): array
    {
        $stmt = $this->pdo->query(
            "SELECT *
               FROM hr_requests
              WHERE applied_at IS NULL
                AND status     = 'completed'
                AND start_or_effective_date IS NOT NULL
                AND start_or_effective_date <= CURRENT_DATE
              ORDER BY start_or_effective_date ASC, request_id ASC"
        );
        return $stmt->fetchAll();
    }

    /**
     * Job-code IDs from hr_request_positions for one request, optionally
     * filtered by kind ('requested', 'current', 'add', 'remove'). Used by
     * the apply step to replay the position changes captured at submit time.
     */
    public function getPositionJobCodeIds(int $requestId, string $kind = 'requested'): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT job_code_id
               FROM hr_request_positions
              WHERE request_id = :rid AND kind = :kind
              ORDER BY sort_order"
        );
        $stmt->execute([':rid' => $requestId, ':kind' => $kind]);
        return array_map('intval', array_column($stmt->fetchAll(), 'job_code_id'));
    }

    /**
     * Set the IT action deadline (used when a termination or never-started
     * request is created/triggered).
     */
    public function setItActionDueAt(int $requestId, string $dueAt): void
    {
        $this->pdo->prepare("
            UPDATE hr_requests SET it_action_due_at = :due WHERE request_id = :id
        ")->execute([':due' => $dueAt, ':id' => $requestId]);
    }

    /**
     * Flip a new_hire request to never_started and arm its compliance clock.
     */
    public function markNeverStarted(int $requestId, string $dueAt): void
    {
        $this->pdo->prepare("
            UPDATE hr_requests
               SET status           = 'never_started'::hr_request_status,
                   it_action_due_at = :due
             WHERE request_id = :id
        ")->execute([':due' => $dueAt, ':id' => $requestId]);
    }

    // ──────────────────────────────────────────────────────────────
    // Compliance reporting queries
    // ──────────────────────────────────────────────────────────────

    public function getOutOfCompliance(): array
    {
        $stmt = $this->pdo->query("
            SELECT
                r.request_id,
                r.request_type,
                r.status,
                r.first_name,
                r.last_name,
                r.badge_number,
                r.start_or_effective_date,
                r.submitted_by,
                r.submitted_at,
                r.it_action_due_at,
                r.compliance_flagged_at,
                EXTRACT(EPOCH FROM (NOW() - r.it_action_due_at)) / 3600 AS hours_overdue
            FROM hr_requests r
            WHERE r.status = 'out_of_compliance'::hr_request_status
            ORDER BY r.it_action_due_at ASC
        ");
        return $stmt->fetchAll();
    }

    public function getUpcomingDeadlines(int $withinHours = 24): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                r.request_id,
                r.request_type,
                r.status,
                r.first_name,
                r.last_name,
                r.badge_number,
                r.start_or_effective_date,
                r.submitted_by,
                r.it_action_due_at,
                EXTRACT(EPOCH FROM (r.it_action_due_at - NOW())) / 3600 AS hours_remaining
            FROM hr_requests r
            WHERE r.status IN ('submitted','in_progress','never_started')
              AND r.it_action_due_at IS NOT NULL
              AND r.it_action_due_at > NOW()
              AND r.it_action_due_at <= NOW() + (:hrs || ' hours')::interval
            ORDER BY r.it_action_due_at ASC
        ");
        $stmt->execute([':hrs' => $withinHours]);
        return $stmt->fetchAll();
    }

    // ──────────────────────────────────────────────────────────────
    // List / search / pagination (unchanged + effective_date columns)
    // ──────────────────────────────────────────────────────────────

    public function countRecent(int $days = 30): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM hr_requests
            WHERE submitted_at >= NOW() - (INTERVAL '1 day' * ?)
        ");
        $stmt->execute([$days]);
        return (int)$stmt->fetchColumn();
    }

    public function listRecent(int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                r.request_id, r.request_type, r.status,
                r.first_name, r.last_name, r.badge_number, r.prox_card_number,
                r.start_or_effective_date, r.submitted_by, r.submitted_at,
                r.it_action_due_at, r.compliance_flagged_at,
                COALESCE(
                    string_agg(
                        COALESCE(NULLIF(TRIM(jc.description), ''), '(No description)'),
                        ', ' ORDER BY rp.sort_order
                    ), ''
                ) AS positions_display
            FROM hr_requests r
            LEFT JOIN hr_request_positions rp ON rp.request_id = r.request_id
                AND rp.kind = CASE
                    WHEN r.request_type = 'termination'::hr_request_type THEN 'remove'::hr_position_kind
                    ELSE 'requested'::hr_position_kind
                END
            LEFT JOIN job_codes jc ON jc.job_code_id = rp.job_code_id
            GROUP BY
                r.request_id, r.request_type, r.status, r.first_name, r.last_name,
                r.badge_number, r.prox_card_number, r.start_or_effective_date,
                r.submitted_by, r.submitted_at, r.it_action_due_at, r.compliance_flagged_at
            ORDER BY r.submitted_at DESC
            LIMIT :lim"
        );
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function listWithSearchAndPagination(string $search = '', int $limit = 25, int $offset = 0): array
    {
        $where = '';
        $params = [];
        if ($search !== '') {
            $where = "WHERE (
                r.first_name ILIKE :search OR
                r.last_name  ILIKE :search OR
                r.badge_number ILIKE :search OR
                r.request_type::text ILIKE :search OR
                r.status::text ILIKE :search OR
                r.submitted_by ILIKE :search
            )";
            $params[':search'] = '%' . $search . '%';
        }

        $stmt = $this->pdo->prepare(
            "SELECT
                r.request_id, r.request_type, r.status,
                r.first_name, r.last_name, r.badge_number, r.prox_card_number,
                r.start_or_effective_date, r.submitted_by, r.submitted_at,
                r.it_action_due_at, r.compliance_flagged_at,
                COALESCE(
                    string_agg(
                        COALESCE(NULLIF(TRIM(jc.description), ''), '(No description)'),
                        ', ' ORDER BY rp.sort_order
                    ), ''
                ) AS positions_display
            FROM hr_requests r
            LEFT JOIN hr_request_positions rp ON rp.request_id = r.request_id
                AND rp.kind = CASE
                    WHEN r.request_type = 'termination'::hr_request_type THEN 'remove'::hr_position_kind
                    ELSE 'requested'::hr_position_kind
                END
            LEFT JOIN job_codes jc ON jc.job_code_id = rp.job_code_id
            $where
            GROUP BY
                r.request_id, r.request_type, r.status, r.first_name, r.last_name,
                r.badge_number, r.prox_card_number, r.start_or_effective_date,
                r.submitted_by, r.submitted_at, r.it_action_due_at, r.compliance_flagged_at
            ORDER BY r.submitted_at DESC
            LIMIT :lim OFFSET :off"
        );
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function countWithSearch(string $search = ''): int
    {
        $where = '';
        $params = [];
        if ($search !== '') {
            $where = "WHERE (
                first_name ILIKE :search OR
                last_name  ILIKE :search OR
                badge_number ILIKE :search OR
                request_type::text ILIKE :search OR
                status::text ILIKE :search OR
                submitted_by ILIKE :search
            )";
            $params[':search'] = '%' . $search . '%';
        }
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM hr_requests $where");
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        return (int)$stmt->fetchColumn();
    }

    public function listWithSearch(string $search = ''): array
    {
        $where = '';
        $params = [];
        if ($search !== '') {
            $where = "WHERE (
                r.first_name ILIKE :search OR
                r.last_name  ILIKE :search OR
                r.badge_number ILIKE :search OR
                r.request_type::text ILIKE :search OR
                r.status::text ILIKE :search OR
                r.submitted_by ILIKE :search
            )";
            $params[':search'] = '%' . $search . '%';
        }
        $stmt = $this->pdo->prepare(
            "SELECT
                r.request_id, r.request_type, r.status,
                r.first_name, r.last_name, r.badge_number, r.prox_card_number,
                r.start_or_effective_date, r.submitted_by, r.submitted_at,
                r.it_action_due_at, r.compliance_flagged_at,
                COALESCE(
                    string_agg(
                        COALESCE(NULLIF(TRIM(jc.description), ''), '(No description)'),
                        ', ' ORDER BY rp.sort_order
                    ), ''
                ) AS positions_display
            FROM hr_requests r
            LEFT JOIN hr_request_positions rp ON rp.request_id = r.request_id
                AND rp.kind = CASE
                    WHEN r.request_type = 'termination'::hr_request_type THEN 'remove'::hr_position_kind
                    ELSE 'requested'::hr_position_kind
                END
            LEFT JOIN job_codes jc ON jc.job_code_id = rp.job_code_id
            $where
            GROUP BY
                r.request_id, r.request_type, r.status, r.first_name, r.last_name,
                r.badge_number, r.prox_card_number, r.start_or_effective_date,
                r.submitted_by, r.submitted_at, r.it_action_due_at, r.compliance_flagged_at
            ORDER BY r.submitted_at DESC"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // ──────────────────────────────────────────────────────────────
    // Create
    // ──────────────────────────────────────────────────────────────

    /**
     * @param array $data keys: request_type, first_name, last_name, badge_number,
     *   prox_card_number (optional), effective_date, department (optional),
     *   title (optional), notes (optional), submitted_by,
     *   it_action_due_at (optional — set for terminations)
     * @param array<int> $jobCodeIds  (unused; positions handled separately)
     */
    public function create(array $data, array $jobCodeIds): int
    {
        $manageTx = !$this->pdo->inTransaction();
        if ($manageTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO hr_requests
                    (request_type, status, first_name, last_name, badge_number,
                     prox_card_number, start_or_effective_date, department, department_id,
                     title, submitted_by, notes, it_action_due_at)
                VALUES
                    (:type, 'submitted', :first, :last, :badge, :prox, :eff,
                     :dept, :dept_id, :title, :submitted_by, :notes, :due_at)
                RETURNING request_id
            ");

            $prox    = trim((string)($data['prox_card_number'] ?? ''));
            $dept    = trim((string)($data['department'] ?? '')) ?: null;
            $deptId  = isset($data['department_id']) && (int)$data['department_id'] > 0
                ? (int)$data['department_id'] : null;
            $title   = trim((string)($data['title'] ?? '')) ?: null;
            $notes   = trim((string)($data['notes'] ?? '')) ?: null;
            $dueAt   = $data['it_action_due_at'] ?? null;

            $stmt->execute([
                ':type'         => $data['request_type'],
                ':first'        => $data['first_name'],
                ':last'         => $data['last_name'],
                ':badge'        => $data['badge_number'],
                ':prox'         => ($prox !== '') ? $prox : null,
                ':eff'          => $data['effective_date'],
                ':dept'         => $dept,
                ':dept_id'      => $deptId,
                ':title'        => $title,
                ':submitted_by' => $data['submitted_by'],
                ':notes'        => $notes,
                ':due_at'       => $dueAt,
            ]);

            $requestId = (int)$stmt->fetchColumn();

            if ($manageTx) {
                $this->pdo->commit();
            }
            return $requestId;
        } catch (\Throwable $e) {
            if ($manageTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}

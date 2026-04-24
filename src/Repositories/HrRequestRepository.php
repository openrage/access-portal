<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class HrRequestRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Count HR requests in the last X days
     */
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

    /**
     * List recent HR requests with position descriptions
     */
    public function listRecent(int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
	  r.request_id,
	  r.request_type,
	  r.status,
	  r.first_name,
	  r.last_name,
	  r.badge_number,
	  r.prox_card_number,
	  r.start_or_effective_date,
	  r.submitted_by,
	  r.submitted_at,
	  COALESCE(
	    string_agg(
	      COALESCE(NULLIF(TRIM(jc.description), ''), '(No description)'),
	      ', '
	      ORDER BY rp.sort_order
	    ),
	    ''
	  ) AS positions_display
	FROM hr_requests r
	LEFT JOIN hr_request_positions rp
	  ON rp.request_id = r.request_id 
	AND rp.kind = CASE
	  WHEN r.request_type = 'termination'::hr_request_type THEN 'remove'::hr_position_kind
	  ELSE 'requested'::hr_position_kind
	END
	LEFT JOIN job_codes jc
	  ON jc.job_code_id = rp.job_code_id
	GROUP BY
	  r.request_id,
	  r.request_type,
	  r.status,
	  r.first_name,
	  r.last_name,
	  r.badge_number,
	  r.prox_card_number,
	  r.start_or_effective_date,
	  r.submitted_by,
	  r.submitted_at
	ORDER BY r.submitted_at DESC
	LIMIT :lim"
        );
        $stmt->bindValue(":lim", $limit, PDO::PARAM_INT);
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
                r.last_name ILIKE :search OR
                r.badge_number ILIKE :search OR
                r.request_type::text ILIKE :search OR
                r.submitted_by ILIKE :search
            )";
            $params[':search'] = '%' . $search . '%';
        }

        $stmt = $this->pdo->prepare(
            "SELECT
	  r.request_id,
	  r.request_type,
	  r.status,
	  r.first_name,
	  r.last_name,
	  r.badge_number,
	  r.prox_card_number,
	  r.start_or_effective_date,
	  r.submitted_by,
	  r.submitted_at,
	  COALESCE(
	    string_agg(
	      COALESCE(NULLIF(TRIM(jc.description), ''), '(No description)'),
	      ', '
	      ORDER BY rp.sort_order
	    ),
	    ''
	  ) AS positions_display
	FROM hr_requests r
	LEFT JOIN hr_request_positions rp
	  ON rp.request_id = r.request_id 
	AND rp.kind = CASE
	  WHEN r.request_type = 'termination'::hr_request_type THEN 'remove'::hr_position_kind
	  ELSE 'requested'::hr_position_kind
	END
	LEFT JOIN job_codes jc
	  ON jc.job_code_id = rp.job_code_id
	$where
	GROUP BY
	  r.request_id,
	  r.request_type,
	  r.status,
	  r.first_name,
	  r.last_name,
	  r.badge_number,
	  r.prox_card_number,
	  r.start_or_effective_date,
	  r.submitted_by,
	  r.submitted_at
	ORDER BY r.submitted_at DESC
	LIMIT :lim OFFSET :off"
        );
        $stmt->bindValue(":lim", $limit, PDO::PARAM_INT);
        $stmt->bindValue(":off", $offset, PDO::PARAM_INT);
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
                last_name ILIKE :search OR
                badge_number ILIKE :search OR
                request_type::text ILIKE :search OR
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
                r.last_name ILIKE :search OR
                r.badge_number ILIKE :search OR
                r.request_type::text ILIKE :search OR
                r.submitted_by ILIKE :search
            )";
            $params[':search'] = '%' . $search . '%';
        }

        $stmt = $this->pdo->prepare(
            "SELECT
	  r.request_id,
	  r.request_type,
	  r.status,
	  r.first_name,
	  r.last_name,
	  r.badge_number,
	  r.prox_card_number,
	  r.start_or_effective_date,
	  r.submitted_by,
	  r.submitted_at,
	  COALESCE(
	    string_agg(
	      COALESCE(NULLIF(TRIM(jc.description), ''), '(No description)'),
	      ', '
	      ORDER BY rp.sort_order
	    ),
	    ''
	  ) AS positions_display
	FROM hr_requests r
	LEFT JOIN hr_request_positions rp
	  ON rp.request_id = r.request_id 
	AND rp.kind = CASE
	  WHEN r.request_type = 'termination'::hr_request_type THEN 'remove'::hr_position_kind
	  ELSE 'requested'::hr_position_kind
	END
	LEFT JOIN job_codes jc
	  ON jc.job_code_id = rp.job_code_id
	$where
	GROUP BY
	  r.request_id,
	  r.request_type,
	  r.status,
	  r.first_name,
	  r.last_name,
	  r.badge_number,
	  r.prox_card_number,
	  r.start_or_effective_date,
	  r.submitted_by,
	  r.submitted_at
	ORDER BY r.submitted_at DESC"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * @param array $data keys:
     *   request_type (new_hire|transfer|termination),
     *   first_name, last_name,
     *   badge_number,
     *   prox_card_number (optional),
     *   effective_date (date string, required by your form validation),
     *   department (optional), title (optional),
     *   notes (optional),
     *   submitted_by (AD username)
     * @param array<int> $jobCodeIds up to 3 IDs (enforced in controller)
     */
    public function create(array $data, array $jobCodeIds): int
    {
        $manageTx = !$this->pdo->inTransaction();
        if ($manageTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $stmt = $this->pdo->prepare(
                "INSERT INTO hr_requests
             (request_type, status, first_name, last_name, badge_number, prox_card_number, start_or_effective_date,
              department, title, submitted_by, notes)
             VALUES
             (:type, 'submitted', :first, :last, :badge, :prox, :eff, :dept, :title, :submitted_by, :notes)
             RETURNING request_id"
            );

            $prox = $data["prox_card_number"] ?? "";
            $prox = is_string($prox) ? trim($prox) : "";

            $dept = $data["department"] ?? null;
            $dept = is_string($dept) ? trim($dept) : null;
            $dept = ($dept === "") ? null : $dept;

            $title = $data["title"] ?? null;
            $title = is_string($title) ? trim($title) : null;
            $title = ($title === "") ? null : $title;

            $notes = $data["notes"] ?? null;
            $notes = is_string($notes) ? trim($notes) : null;
            $notes = ($notes === "") ? null : $notes;

            $stmt->execute([
                ":type" => $data["request_type"],
                ":first" => $data["first_name"],
                ":last" => $data["last_name"],
                ":badge" => $data["badge_number"],
                ":prox" => ($prox !== "") ? $prox : null,
                ":eff" => $data["effective_date"],
                ":dept" => $dept,
                ":title" => $title,
                ":submitted_by" => $data["submitted_by"],
                ":notes" => $notes,
            ]);

            $requestId = (int)$stmt->fetchColumn();

            if ($manageTx) {
                $this->pdo->commit();
            }
            return $requestId;
        } catch (Throwable $e) {
            if ($manageTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}

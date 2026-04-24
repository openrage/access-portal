<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class PersonRepository
{
  public function __construct(private PDO $pdo) {}

  public function findByBadge(string $badge): ?array
  {
    $stmt = $this->pdo->prepare(
      "SELECT person_id, badge_number, first_name, last_name, prox_card_number, status
             FROM people
             WHERE badge_number = :b"
    );
    $stmt->execute([":b" => $badge]);
    $row = $stmt->fetch();
    return $row ?: null;
  }

  /**
   * Upsert person as ACTIVE (new hire / transfer). Returns person_id.
   */
  public function upsertActive(string $badge, string $first, string $last, ?string $prox): int
  {
    $stmt = $this->pdo->prepare(
      "INSERT INTO people (badge_number, first_name, last_name, prox_card_number, status)
             VALUES (:badge, :first, :last, :prox, 'active')
             ON CONFLICT (badge_number)
             DO UPDATE SET
               first_name = EXCLUDED.first_name,
               last_name = EXCLUDED.last_name,
               prox_card_number = EXCLUDED.prox_card_number,
               status = 'active',
               updated_at = now()
             RETURNING person_id"
    );

    $stmt->execute([
      ":badge" => $badge,
      ":first" => $first,
      ":last" => $last,
      ":prox" => ($prox !== null && trim($prox) !== "") ? trim($prox) : null,
    ]);

    return (int)$stmt->fetchColumn();
  }

  public function listActiveWithPositions(int $limit = 200): array
  {
    $stmt = $this->pdo->prepare(
      "SELECT
               p.person_id,
               p.badge_number,
               p.first_name,
               p.last_name,
               p.prox_card_number,
               p.status,
               COALESCE(
                 string_agg(
                   COALESCE(NULLIF(TRIM(jc.description), ''), '(No description)'),
                   ', '
                   ORDER BY jc.job_code
                 ) FILTER (WHERE pj.end_date IS NULL),
                 ''
               ) AS positions_display,
               (SELECT MIN(hr.start_or_effective_date)
                FROM hr_requests hr
                WHERE hr.badge_number = p.badge_number
                  AND hr.start_or_effective_date IS NOT NULL
               ) AS hire_date
             FROM people p
             LEFT JOIN person_job_codes pj
               ON pj.person_id = p.person_id
             LEFT JOIN job_codes jc
               ON jc.job_code_id = pj.job_code_id
             WHERE p.status = 'active'
             GROUP BY p.person_id, p.badge_number, p.first_name, p.last_name, p.prox_card_number, p.status
             ORDER BY p.last_name, p.first_name
             LIMIT :lim"
    );
    $stmt->bindValue(":lim", $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
  }

  public function listActiveWithSearchAndPagination(string $search = '', int $limit = 25, int $offset = 0): array
  {
    $where = "WHERE p.status = 'active'";
    $params = [];
    if ($search !== '') {
      $where .= " AND (
        p.first_name ILIKE :search OR
        p.last_name ILIKE :search OR
        p.badge_number ILIKE :search OR
        p.prox_card_number ILIKE :search
      )";
      $params[':search'] = '%' . $search . '%';
    }

    $stmt = $this->pdo->prepare(
      "SELECT
               p.person_id,
               p.badge_number,
               p.first_name,
               p.last_name,
               p.prox_card_number,
               p.status,
               COALESCE(
                 string_agg(
                   COALESCE(NULLIF(TRIM(jc.description), ''), '(No description)'),
                   ', '
                   ORDER BY jc.job_code
                 ) FILTER (WHERE pj.end_date IS NULL),
                 ''
               ) AS positions_display,
               (SELECT MIN(hr.start_or_effective_date)
                FROM hr_requests hr
                WHERE hr.badge_number = p.badge_number
                AND hr.request_type = 'new_hire'::hr_request_type) AS hire_date
             FROM people p
             LEFT JOIN person_job_codes pj
               ON pj.person_id = p.person_id
             LEFT JOIN job_codes jc
               ON jc.job_code_id = pj.job_code_id
             $where
             GROUP BY p.person_id, p.badge_number, p.first_name, p.last_name, p.prox_card_number, p.status
             ORDER BY p.last_name, p.first_name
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

  public function countActiveWithSearch(string $search = ''): int
  {
    $where = "WHERE status = 'active'";
    $params = [];
    if ($search !== '') {
      $where .= " AND (
        first_name ILIKE :search OR
        last_name ILIKE :search OR
        badge_number ILIKE :search OR
        prox_card_number ILIKE :search
      )";
      $params[':search'] = '%' . $search . '%';
    }

    $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM people $where");
    foreach ($params as $key => $value) {
      $stmt->bindValue($key, $value);
    }
    $stmt->execute();
    return (int)$stmt->fetchColumn();
  }

  public function listActiveWithSearch(string $search = ''): array
  {
    $where = "WHERE p.status = 'active'";
    $params = [];
    if ($search !== '') {
      $where .= " AND (
        p.first_name ILIKE :search OR
        p.last_name ILIKE :search OR
        p.badge_number ILIKE :search OR
        p.prox_card_number ILIKE :search
      )";
      $params[':search'] = '%' . $search . '%';
    }

    $stmt = $this->pdo->prepare(
      "SELECT
               p.person_id,
               p.badge_number,
               p.first_name,
               p.last_name,
               p.prox_card_number,
               p.status,
               COALESCE(
                 string_agg(
                   COALESCE(NULLIF(TRIM(jc.description), ''), '(No description)'),
                   ', '
                   ORDER BY jc.job_code
                 ) FILTER (WHERE pj.end_date IS NULL),
                 ''
               ) AS positions_display,
               (SELECT MAX(hr.start_or_effective_date)
                FROM hr_requests hr
                WHERE hr.badge_number = p.badge_number
                  AND hr.start_or_effective_date IS NOT NULL
               ) AS hire_date
             FROM people p
             LEFT JOIN person_job_codes pj
               ON pj.person_id = p.person_id
             LEFT JOIN job_codes jc
               ON jc.job_code_id = pj.job_code_id
             $where
             GROUP BY p.person_id, p.badge_number, p.first_name, p.last_name, p.prox_card_number, p.status
             ORDER BY p.last_name, p.first_name"
    );
    foreach ($params as $key => $value) {
      $stmt->bindValue($key, $value);
    }
    $stmt->execute();
    return $stmt->fetchAll();
  }
  public function listByStatusWithPositions(string $status, int $limit = 300): array
  {
    $stmt = $this->pdo->prepare(
      "SELECT
	           p.person_id,
	           p.badge_number,
	           p.first_name,
	           p.last_name,
	           p.prox_card_number,
	           p.status,
	           COALESCE(
	             string_agg(
	               COALESCE(NULLIF(TRIM(jc.description), ''), '(No description)'),
	               ', '
	               ORDER BY jc.job_code
	             ) FILTER (WHERE CASE WHEN :st::person_status = 'terminated' THEN TRUE ELSE pj.end_date IS NULL END),
	             ''
	           ) AS positions_display
	         FROM people p
	         LEFT JOIN person_job_codes pj
	           ON pj.person_id = p.person_id
	         LEFT JOIN job_codes jc
	           ON jc.job_code_id = pj.job_code_id
	         WHERE p.status = :st::person_status
	         GROUP BY p.person_id, p.badge_number, p.first_name, p.last_name, p.prox_card_number, p.status
	         ORDER BY p.last_name, p.first_name
	         LIMIT :lim"
    );
    $stmt->bindValue(":st", $status, PDO::PARAM_STR);
    $stmt->bindValue(":lim", $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
  }

  public function listTerminatedWithSearchAndPagination(string $search = '', int $limit = 25, int $offset = 0): array
  {
    $where = "WHERE p.status = 'terminated'";
    $params = [];
    if ($search !== '') {
      $where .= " AND (
        p.first_name ILIKE :search OR
        p.last_name ILIKE :search OR
        p.badge_number ILIKE :search OR
        p.prox_card_number ILIKE :search
      )";
      $params[':search'] = '%' . $search . '%';
    }

    $stmt = $this->pdo->prepare(
      "SELECT
               p.person_id,
               p.badge_number,
               p.first_name,
               p.last_name,
               p.prox_card_number,
               p.status,
               COALESCE(
                 string_agg(
                   COALESCE(NULLIF(TRIM(jc.description), ''), '(No description)'),
                   ', '
                   ORDER BY jc.job_code
                 ) FILTER (WHERE TRUE),  -- For terminated, show all positions
                 ''
               ) AS positions_display
             FROM people p
             LEFT JOIN person_job_codes pj
               ON pj.person_id = p.person_id
             LEFT JOIN job_codes jc
               ON jc.job_code_id = pj.job_code_id
             $where
             GROUP BY p.person_id, p.badge_number, p.first_name, p.last_name, p.prox_card_number, p.status
             ORDER BY p.last_name, p.first_name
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

  public function countTerminatedWithSearch(string $search = ''): int
  {
    $where = "WHERE status = 'terminated'";
    $params = [];
    if ($search !== '') {
      $where .= " AND (
        first_name ILIKE :search OR
        last_name ILIKE :search OR
        badge_number ILIKE :search OR
        prox_card_number ILIKE :search
      )";
      $params[':search'] = '%' . $search . '%';
    }

    $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM people $where");
    foreach ($params as $key => $value) {
      $stmt->bindValue($key, $value);
    }
    $stmt->execute();
    return (int)$stmt->fetchColumn();
  }
  public function setTerminated(int $personId): int
  {
    $stmt = $this->pdo->prepare("UPDATE people SET status='terminated', updated_at=now() WHERE person_id=:pid");
    $stmt->execute([":pid" => $personId]);
    return $stmt->rowCount();
  }
  /**
   * Count total active people
   */
  public function countActive(): int
  {
    $stmt = $this->pdo->prepare("
            SELECT COUNT(*) 
            FROM people 
            WHERE status = 'active'
        ");
    $stmt->execute();
    return (int)$stmt->fetchColumn();
  }
}

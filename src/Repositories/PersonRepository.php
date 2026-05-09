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
      "SELECT p.person_id, p.badge_number, p.first_name, p.last_name,
              p.prox_card_number, p.status, p.department_id,
              d.department_name
         FROM people p
         LEFT JOIN departments d ON d.department_id = p.department_id
        WHERE p.badge_number = :b"
    );
    $stmt->execute([":b" => $badge]);
    $row = $stmt->fetch();
    return $row ?: null;
  }

  public function setDepartment(int $personId, ?int $departmentId): void
  {
    $stmt = $this->pdo->prepare(
      "UPDATE people SET department_id = :dept_id, updated_at = now() WHERE person_id = :id"
    );
    $stmt->bindValue(':dept_id', $departmentId, $departmentId !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
    $stmt->bindValue(':id', $personId, PDO::PARAM_INT);
    $stmt->execute();
  }

  /**
   * Finds a person whose full badge number ends with $suffix but is longer than it.
   * Used when a source system (e.g. CMP) stores only the last N digits of the badge.
   * Returns null if zero or more than one person matches (ambiguous).
   */
  public function findByBadgeSuffix(string $suffix): ?array
  {
    $stmt = $this->pdo->prepare(
      "SELECT person_id, badge_number, first_name, last_name, prox_card_number, status
             FROM people
             WHERE LENGTH(badge_number) > LENGTH(:suffix)
               AND badge_number LIKE :pattern
             LIMIT 2"
    );
    $stmt->execute([':suffix' => $suffix, ':pattern' => '%' . $suffix]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    return count($rows) === 1 ? $rows[0] : null;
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
               p.department_id,
               d.department_name,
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
             LEFT JOIN departments d ON p.department_id = d.department_id
             LEFT JOIN person_job_codes pj
               ON pj.person_id = p.person_id
             LEFT JOIN job_codes jc
               ON jc.job_code_id = pj.job_code_id
             WHERE p.status = 'active'
             GROUP BY p.person_id, p.badge_number, p.first_name, p.last_name, p.prox_card_number, p.status, p.department_id, d.department_name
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
               p.department_id,
               d.department_name,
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
             LEFT JOIN departments d ON p.department_id = d.department_id
             LEFT JOIN person_job_codes pj
               ON pj.person_id = p.person_id
             LEFT JOIN job_codes jc
               ON jc.job_code_id = pj.job_code_id
             $where
             GROUP BY p.person_id, p.badge_number, p.first_name, p.last_name, p.prox_card_number, p.status, p.department_id, d.department_name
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
    $params  = [];
    $extra   = '';
    if ($search !== '') {
      $extra = " AND (
        p.first_name ILIKE :search OR
        p.last_name ILIKE :search OR
        p.badge_number ILIKE :search OR
        p.prox_card_number ILIKE :search
      )";
      $params[':search'] = '%' . $search . '%';
    }

    // The effective_state CTE picks the most recent COMPLETED hr_request
    // whose effective date has arrived and uses its request_type to decide
    // whether the person is currently active or terminated. Cancelled and
    // never_started requests are excluded by the status filter, so any
    // voided in-flight request leaves the prior effective state unchanged.
    //
    // The has_hr_history CTE prevents a regression where the eager-apply
    // at submit time corrupts people.status before the effective_date
    // arrives: a person with a future-dated completed termination has no
    // effective_state row (the date hasn't arrived) but DOES have HR
    // history, so we default them to 'active' instead of trusting the
    // eager-applied 'terminated' status. Only people with NO HR history
    // at all (legacy / manual rows) fall back to people.status directly.
    $stmt = $this->pdo->prepare(
      "WITH effective_state AS (
                SELECT DISTINCT ON (badge_number)
                       badge_number,
                       CASE WHEN request_type = 'termination'
                            THEN 'terminated'::person_status
                            ELSE 'active'::person_status
                       END AS effective_status
                  FROM hr_requests
                 WHERE status = 'completed'
                   AND start_or_effective_date IS NOT NULL
                   AND start_or_effective_date <= CURRENT_DATE
                   AND request_type IN ('new_hire', 'rehire', 'transfer', 'termination')
                 ORDER BY badge_number, start_or_effective_date DESC, request_id DESC
            ),
            has_hr_history AS (
                SELECT DISTINCT badge_number
                  FROM hr_requests
                 WHERE badge_number IS NOT NULL
            )
            SELECT
               p.person_id,
               p.badge_number,
               p.first_name,
               p.last_name,
               p.prox_card_number,
               p.status,
               p.department_id,
               d.department_name,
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
             LEFT JOIN effective_state es ON es.badge_number = p.badge_number
             LEFT JOIN has_hr_history  hh ON hh.badge_number = p.badge_number
             LEFT JOIN departments d ON p.department_id = d.department_id
             LEFT JOIN person_job_codes pj
               ON pj.person_id = p.person_id
             LEFT JOIN job_codes jc
               ON jc.job_code_id = pj.job_code_id
             WHERE COALESCE(
                       es.effective_status,
                       CASE WHEN hh.badge_number IS NOT NULL
                            THEN 'active'::person_status
                            ELSE p.status
                       END
                   ) = 'active'
             {$extra}
             GROUP BY p.person_id, p.badge_number, p.first_name, p.last_name, p.prox_card_number, p.status, p.department_id, d.department_name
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

  /**
   * All terminated people in one shot — no LIMIT/OFFSET. Used by the
   * pagination-free /hr/terminated-people view; the page does sort/filter
   * client-side via table-utils.js.
   */
  public function listTerminatedWithSearch(string $search = ''): array
  {
    $params = [];
    $extra  = '';
    if ($search !== '') {
      $extra = " AND (
        p.first_name ILIKE :search OR
        p.last_name ILIKE :search OR
        p.badge_number ILIKE :search OR
        p.prox_card_number ILIKE :search
      )";
      $params[':search'] = '%' . $search . '%';
    }

    // Same effective-state overlay as listActiveWithSearch (including the
    // has_hr_history fallback that prevents future-dated terminations from
    // moving people to Terminated before their effective date arrives, even
    // when the eager-apply at submit time has already mutated p.status).
    $stmt = $this->pdo->prepare(
      "WITH effective_state AS (
                SELECT DISTINCT ON (badge_number)
                       badge_number,
                       CASE WHEN request_type = 'termination'
                            THEN 'terminated'::person_status
                            ELSE 'active'::person_status
                       END AS effective_status
                  FROM hr_requests
                 WHERE status = 'completed'
                   AND start_or_effective_date IS NOT NULL
                   AND start_or_effective_date <= CURRENT_DATE
                   AND request_type IN ('new_hire', 'rehire', 'transfer', 'termination')
                 ORDER BY badge_number, start_or_effective_date DESC, request_id DESC
            ),
            has_hr_history AS (
                SELECT DISTINCT badge_number
                  FROM hr_requests
                 WHERE badge_number IS NOT NULL
            )
            SELECT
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
                 ) FILTER (WHERE TRUE),
                 ''
               ) AS positions_display
             FROM people p
             LEFT JOIN effective_state es ON es.badge_number = p.badge_number
             LEFT JOIN has_hr_history  hh ON hh.badge_number = p.badge_number
             LEFT JOIN person_job_codes pj
               ON pj.person_id = p.person_id
             LEFT JOIN job_codes jc
               ON jc.job_code_id = pj.job_code_id
             WHERE COALESCE(
                       es.effective_status,
                       CASE WHEN hh.badge_number IS NOT NULL
                            THEN 'active'::person_status
                            ELSE p.status
                       END
                   ) = 'terminated'
             {$extra}
             GROUP BY p.person_id, p.badge_number, p.first_name, p.last_name, p.prox_card_number, p.status
             ORDER BY p.last_name, p.first_name"
    );
    foreach ($params as $key => $value) {
      $stmt->bindValue($key, $value);
    }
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

  public function findById(int $personId): ?array
  {
    $stmt = $this->pdo->prepare(
      "SELECT
         p.person_id,
         p.badge_number,
         p.first_name,
         p.last_name,
         p.prox_card_number,
         p.department_id,
         d.department_name,
         p.status,
         p.created_at,
         p.updated_at,
         (SELECT MIN(hr.start_or_effective_date)
          FROM hr_requests hr
          WHERE hr.badge_number = p.badge_number
            AND hr.request_type = 'new_hire'::hr_request_type) AS hire_date
       FROM people p
       LEFT JOIN departments d ON p.department_id = d.department_id
       WHERE p.person_id = :id"
    );
    $stmt->execute([':id' => $personId]);
    return $stmt->fetch() ?: null;
  }

  public function updateCoreFields(
    int $personId,
    string $firstName,
    string $lastName,
    ?string $proxCard,
    ?int $departmentId
  ): void {
    $stmt = $this->pdo->prepare(
      "UPDATE people SET
         first_name       = :first,
         last_name        = :last,
         prox_card_number = :prox,
         department_id    = :dept_id,
         updated_at       = now()
       WHERE person_id = :id"
    );
    $stmt->bindValue(':first',   $firstName,    PDO::PARAM_STR);
    $stmt->bindValue(':last',    $lastName,     PDO::PARAM_STR);
    $stmt->bindValue(':prox',    ($proxCard !== null && trim($proxCard) !== '') ? trim($proxCard) : null, PDO::PARAM_STR);
    $stmt->bindValue(':dept_id', $departmentId, $departmentId !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
    $stmt->bindValue(':id',      $personId,     PDO::PARAM_INT);
    $stmt->execute();
  }

  public function findByNameSimilarity(string $fullName): array
  {
    $search = trim($fullName);
    if (empty($search)) {
      return [];
    }

    // Split search terms
    $terms = array_filter(explode(' ', strtolower($search)));

    $conditions = [];
    $params = [':status' => 'active'];

    foreach ($terms as $i => $term) {
      // PDO with native prepares (the default for pgsql) requires each
      // named placeholder to appear exactly once in the SQL, so use two
      // distinct names for the same value rather than reusing :term{$i}.
      $first = ":term{$i}_first";
      $last  = ":term{$i}_last";
      $conditions[]   = "(LOWER(first_name) LIKE {$first} OR LOWER(last_name) LIKE {$last})";
      $params[$first] = "%{$term}%";
      $params[$last]  = "%{$term}%";
    }

    // Extra broad search for first initial + last name (tfredrickson)
    if (count($terms) >= 1) {
      $lastTerm = end($terms);
      $conditions[] = "LOWER(last_name) LIKE :last_term";
      $params[':last_term'] = "%{$lastTerm}%";
    }

    $sql = "
            SELECT person_id, first_name, last_name, badge_number
            FROM people 
            WHERE status = :status
              AND (" . implode(' OR ', $conditions) . ")
            LIMIT 20
        ";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);

    $results = $stmt->fetchAll();

    error_log("findByNameSimilarity('{$search}') returned " . count($results) . " candidates");

    return $results;
  }

  public function getActiveJobCodes(int $personId): array
  {
    $stmt = $this->pdo->prepare(
      "SELECT jc.job_code_id, jc.job_code, jc.description
       FROM person_job_codes pj
       JOIN job_codes jc ON pj.job_code_id = jc.job_code_id
       WHERE pj.person_id = :pid AND pj.end_date IS NULL AND jc.active = true"
    );
    $stmt->execute([':pid' => $personId]);
    return $stmt->fetchAll();
  }

  public function listAll(): array
  {
    $stmt = $this->pdo->prepare(
      "SELECT person_id, badge_number, first_name, last_name, prox_card_number, status
       FROM people
       ORDER BY last_name, first_name"
    );
    $stmt->execute();
    return $stmt->fetchAll();
  }

  /**
   * Fast search used by the "Link to Person" modal. Pass $hideTerminated
   * = false to also return terminated people (used for ghost-assignment
   * detection); the modal defaults to active-only.
   */
  public function searchForLinking(string $query, int $limit = 25, bool $hideTerminated = true): array
  {
    $q          = trim($query);
    $statusSql  = $hideTerminated ? "AND status = 'active'" : '';

    if ($q === '') {
      $stmt = $this->pdo->prepare(
        "SELECT person_id, badge_number, first_name, last_name, status
         FROM people
         WHERE TRUE {$statusSql}
         ORDER BY last_name, first_name
         LIMIT :lim"
      );
      $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
      $stmt->execute();
      return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $stmt = $this->pdo->prepare(
      "SELECT person_id, badge_number, first_name, last_name, status
       FROM people
       WHERE (badge_number ILIKE :q
          OR first_name   ILIKE :q
          OR last_name    ILIKE :q
          OR (first_name || ' ' || last_name) ILIKE :q)
          {$statusSql}
       ORDER BY
           CASE WHEN badge_number = :exact THEN 0 ELSE 1 END,
           last_name, first_name
       LIMIT :lim"
    );
    $stmt->bindValue(':q',     '%' . $q . '%');
    $stmt->bindValue(':exact', $q);
    $stmt->bindValue(':lim',   $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }

  /**
   * Lightweight list of active people for person-reference dropdowns.
   * Returns [person_id, badge_number, first_name, last_name].
   */
  public function listActiveForDropdown(): array
  {
    $stmt = $this->pdo->prepare(
      "SELECT person_id, badge_number, first_name, last_name
       FROM people
       WHERE status = 'active'
       ORDER BY last_name, first_name"
    );
    $stmt->execute();
    return $stmt->fetchAll();
  }

  /**
   * Active people who currently hold at least one active job code that is
   * flagged as management (job_codes.is_management = TRUE). Used to scope
   * the "manager" person-type custom field on the People edit form so
   * operators can only pick someone who's actually a manager.
   *
   * Returns [person_id, badge_number, first_name, last_name].
   */
  public function getManagementEmployees(): array
  {
    $stmt = $this->pdo->prepare(
      "SELECT DISTINCT p.person_id, p.badge_number, p.first_name, p.last_name
         FROM people p
         JOIN person_job_codes pjc ON pjc.person_id   = p.person_id
                                  AND pjc.end_date    IS NULL
         JOIN job_codes        jc  ON jc.job_code_id  = pjc.job_code_id
                                  AND jc.is_management = TRUE
                                  AND jc.active        = TRUE
        WHERE p.status = 'active'
        ORDER BY p.last_name, p.first_name"
    );
    $stmt->execute();
    return $stmt->fetchAll();
  }

  /**
   * Returns [person_id => 'First Last'] for the given IDs.
   * Used to resolve stored person-reference field values to display names.
   */
  public function getNamesByIds(array $ids): array
  {
    if (empty($ids)) {
      return [];
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $this->pdo->prepare(
      "SELECT person_id, first_name, last_name FROM people WHERE person_id IN ($placeholders)"
    );
    $stmt->execute(array_values($ids));
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
      $map[(int)$row['person_id']] = $row['first_name'] . ' ' . $row['last_name'];
    }
    return $map;
  }
}

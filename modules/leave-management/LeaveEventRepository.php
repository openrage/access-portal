<?php

declare(strict_types=1);

namespace Modules\LeaveManagement;

use PDO;

final class LeaveEventRepository
{
    private const ACTIVE_STATUSES = ['pending', 'on_leave'];

    public function __construct(private PDO $pdo) {}

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO loa_events
                (badge_number, employee_name, leave_type, leave_start, expected_return,
                 status, access_action, affected_systems, notes, submitted_by)
            VALUES
                (:badge_number, :employee_name, :leave_type, :leave_start, :expected_return,
                 'pending', :access_action, :affected_systems, :notes, :submitted_by)
            RETURNING id
        ");
        $stmt->execute([
            ':badge_number'     => $data['badge_number'],
            ':employee_name'    => $data['employee_name'],
            ':leave_type'       => $data['leave_type'],
            ':leave_start'      => $data['leave_start'],
            ':expected_return'  => $data['expected_return'] ?: null,
            ':access_action'    => $data['access_action'],
            ':affected_systems' => $data['affected_systems'],
            ':notes'            => $data['notes'],
            ':submitted_by'     => $data['submitted_by'],
        ]);
        return (int) $stmt->fetchColumn();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM loa_events WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * All active LOA events. Pagination args retained for back-compat with
     * existing callers; the index view no longer paginates and passes 0/0
     * (or omits them) to fetch every active row, sorted/filtered client-side.
     */
    public function listActive(int $limit = 0, int $offset = 0): array
    {
        $ph   = implode(',', array_map(fn($i) => ":s{$i}", array_keys(self::ACTIVE_STATUSES)));
        $sql  = "SELECT * FROM loa_events
                 WHERE status IN ({$ph})
                 ORDER BY leave_start ASC, id DESC";
        if ($limit > 0) {
            $sql .= " LIMIT :lim OFFSET :off";
        }
        $stmt = $this->pdo->prepare($sql);
        foreach (self::ACTIVE_STATUSES as $i => $s) {
            $stmt->bindValue(":s{$i}", $s);
        }
        if ($limit > 0) {
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countActive(): int
    {
        $ph   = implode(',', array_map(fn($i) => ":s{$i}", array_keys(self::ACTIVE_STATUSES)));
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM loa_events WHERE status IN ({$ph})");
        foreach (self::ACTIVE_STATUSES as $i => $s) {
            $stmt->bindValue(":s{$i}", $s);
        }
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    /**
     * History view. $limit = 0 returns every matching row (pagination-free
     * client-side filtering). Positive $limit / $offset retained for any
     * future paginated caller.
     */
    public function listHistory(array $filters = [], int $limit = 0, int $offset = 0): array
    {
        [$where, $params] = $this->buildHistoryWhere($filters);
        $wSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $sql  = "SELECT * FROM loa_events
                 {$wSql}
                 ORDER BY leave_start DESC, id DESC";
        if ($limit > 0) {
            $sql .= " LIMIT :lim OFFSET :off";
        }
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        if ($limit > 0) {
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countHistory(array $filters = []): int
    {
        [$where, $params] = $this->buildHistoryWhere($filters);
        $wSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM loa_events {$wSql}");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    public function countByStatus(array $statuses): int
    {
        if (empty($statuses)) {
            return 0;
        }
        $ph   = implode(',', array_map(fn($i) => ":s{$i}", array_keys($statuses)));
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM loa_events WHERE status IN ({$ph})");
        foreach ($statuses as $i => $s) {
            $stmt->bindValue(":s{$i}", $s);
        }
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    public function updateStatus(int $id, string $status, array $extra = []): void
    {
        $sets   = ['status = :status', 'updated_at = NOW()'];
        $params = [':status' => $status, ':id' => $id];

        if (isset($extra['started_by'])) {
            $sets[]                = 'started_by = :started_by';
            $sets[]                = 'started_at = NOW()';
            $params[':started_by'] = $extra['started_by'];
        }
        if (isset($extra['actual_return'])) {
            $sets[]                   = 'actual_return = :actual_return';
            $sets[]                   = 'returned_at = NOW()';
            $params[':actual_return'] = $extra['actual_return'];
        }
        if (isset($extra['returned_by'])) {
            $sets[]                 = 'returned_by = :returned_by';
            $params[':returned_by'] = $extra['returned_by'];
        }

        $stmt = $this->pdo->prepare(
            'UPDATE loa_events SET ' . implode(', ', $sets) . ' WHERE id = :id'
        );
        $stmt->execute($params);
    }

    // =========================================================
    // IT action checklist
    // =========================================================

    /**
     * Returns per-system progress for the given LOA event and phase.
     * Systems are resolved from the stored affected_systems JSON array.
     *
     * $onlySystems — when non-empty, only systems whose name appears in this
     *                list (case-insensitive) are included. Pass [] to include
     *                every system from the employee's Access Matrix.
     *
     * Result is sorted: incomplete first.
     */
    public function getSystemProgress(int $loaId, string $phase, array $onlySystems = []): array
    {
        $event = $this->findById($loaId);
        if (!$event) {
            return [];
        }

        $systemNames = json_decode($event['affected_systems'] ?? '[]', true) ?: [];
        if (empty($systemNames)) {
            return [];
        }

        // Apply configured system filter (case-insensitive)
        if (!empty($onlySystems)) {
            $lower       = array_map('strtolower', $onlySystems);
            $systemNames = array_values(array_filter(
                $systemNames,
                fn($n) => in_array(strtolower($n), $lower, true)
            ));
            if (empty($systemNames)) {
                return [];
            }
        }

        // Resolve names → system rows
        $ph   = implode(',', array_map(fn($i) => ":n{$i}", array_keys($systemNames)));
        $stmt = $this->pdo->prepare(
            "SELECT system_id, system_name FROM systems WHERE system_name IN ({$ph}) AND active = TRUE ORDER BY system_name"
        );
        $params = [];
        foreach (array_values($systemNames) as $i => $name) {
            $params[":n{$i}"] = $name;
        }
        $stmt->execute($params);
        $systems = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($systems)) {
            return [];
        }

        // Fetch latest action per system for this phase in one query
        $sysIds = array_column($systems, 'system_id');
        $ph2    = implode(',', array_map(fn($i) => ":s{$i}", array_keys($sysIds)));
        $stmt2  = $this->pdo->prepare("
            SELECT DISTINCT ON (system_id)
                system_id, action, actor, notes, performed_at
            FROM loa_system_actions
            WHERE loa_id = :loa_id AND phase = :phase AND system_id IN ({$ph2})
            ORDER BY system_id, performed_at DESC
        ");
        $p2 = [':loa_id' => $loaId, ':phase' => $phase];
        foreach (array_values($sysIds) as $i => $sid) {
            $p2[":s{$i}"] = $sid;
        }
        $stmt2->execute($p2);
        $actionsRaw = $stmt2->fetchAll(PDO::FETCH_ASSOC);

        $actions = [];
        foreach ($actionsRaw as $a) {
            $actions[(int)$a['system_id']] = $a;
        }

        $progress = [];
        foreach ($systems as $sys) {
            $sid    = (int)$sys['system_id'];
            $latest = $actions[$sid] ?? null;
            $progress[] = [
                'system_id'     => $sid,
                'system_name'   => $sys['system_name'],
                'logged_action' => $latest['action']      ?? null,
                'logged_actor'  => $latest['actor']       ?? null,
                'logged_at'     => $latest['performed_at'] ?? null,
                'logged_notes'  => $latest['notes']       ?? null,
                'is_complete'   => $latest !== null,
            ];
        }

        usort($progress, fn($a, $b) => (int)$a['is_complete'] - (int)$b['is_complete']);

        return $progress;
    }

    /**
     * Counts events that still require IT action for the given phase,
     * without needing to load row IDs first.  Used by the dashboard widget.
     *
     * suspend phase: on_leave events where access_action != 'none'
     * restore phase: returned  events where access_action  = 'suspend'
     */
    public function countPendingItActions(string $phase, array $onlySystems = []): int
    {
        $statusClause = $phase === 'suspend'
            ? "e.status = 'on_leave' AND e.access_action != 'none'"
            : "e.status = 'returned' AND e.access_action = 'suspend'";

        $sysFilter = '';
        $params    = [':phase' => $phase];
        if (!empty($onlySystems)) {
            $sysPh     = implode(',', array_map(fn($i) => ":sys{$i}", array_keys($onlySystems)));
            $sysFilter = "AND LOWER(s.system_name) IN ({$sysPh})";
            foreach (array_values($onlySystems) as $i => $name) {
                $params[":sys{$i}"] = strtolower($name);
            }
        }

        $stmt = $this->pdo->prepare("
            SELECT COUNT(DISTINCT e.id)
            FROM loa_events e
            WHERE {$statusClause}
              AND e.affected_systems != '[]'
              AND EXISTS (
                  SELECT 1
                  FROM json_array_elements_text(e.affected_systems::json) AS sys_name
                  JOIN systems s ON LOWER(s.system_name) = LOWER(sys_name) AND s.active = TRUE
                  LEFT JOIN loa_system_actions sa
                      ON sa.loa_id = e.id AND sa.system_id = s.system_id AND sa.phase = :phase
                  WHERE sa.id IS NULL
                    {$sysFilter}
              )
        ");
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Given a list of loa_ids, returns the subset that have at least one
     * system still unactioned for the given phase.
     *
     * $onlySystems — when non-empty, only those system names count as
     * requiring action (same filter as the detail checklist).
     */
    public function getIdsWithPendingActions(array $loaIds, string $phase, array $onlySystems = []): array
    {
        if (empty($loaIds)) {
            return [];
        }

        $idPh   = implode(',', array_map(fn($i) => ":lid{$i}", array_keys($loaIds)));
        $params = [':phase' => $phase];
        foreach (array_values($loaIds) as $i => $id) {
            $params[":lid{$i}"] = $id;
        }

        $sysFilter = '';
        if (!empty($onlySystems)) {
            $sysPh     = implode(',', array_map(fn($i) => ":sys{$i}", array_keys($onlySystems)));
            $sysFilter = "AND LOWER(s.system_name) IN ({$sysPh})";
            foreach (array_values($onlySystems) as $i => $name) {
                $params[":sys{$i}"] = strtolower($name);
            }
        }

        $stmt = $this->pdo->prepare("
            SELECT DISTINCT e.id
            FROM loa_events e
            WHERE e.id IN ({$idPh})
              AND e.affected_systems != '[]'
              AND EXISTS (
                  SELECT 1
                  FROM json_array_elements_text(e.affected_systems::json) AS sys_name
                  JOIN systems s ON LOWER(s.system_name) = LOWER(sys_name) AND s.active = TRUE
                  LEFT JOIN loa_system_actions sa
                      ON sa.loa_id = e.id AND sa.system_id = s.system_id AND sa.phase = :phase
                  WHERE sa.id IS NULL
                    {$sysFilter}
              )
        ");
        $stmt->execute($params);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function logSystemAction(
        int    $loaId,
        int    $systemId,
        string $systemName,
        string $phase,
        string $action,
        string $actor,
        string $notes
    ): void {
        $stmt = $this->pdo->prepare("
            INSERT INTO loa_system_actions
                (loa_id, system_id, system_name, phase, action, actor, notes)
            VALUES
                (:loa_id, :system_id, :system_name, :phase, :action, :actor, :notes)
        ");
        $stmt->execute([
            ':loa_id'      => $loaId,
            ':system_id'   => $systemId,
            ':system_name' => $systemName,
            ':phase'       => $phase,
            ':action'      => $action,
            ':actor'       => $actor,
            ':notes'       => $notes,
        ]);
    }

    public function findPersonByBadge(string $badge): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT person_id, badge_number, first_name, last_name, status
             FROM people WHERE badge_number = :b LIMIT 1"
        );
        $stmt->execute([':b' => $badge]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getAccessImpact(string $badge): array
    {
        $stmt = $this->pdo->prepare("
            SELECT DISTINCT s.system_id, s.system_name
            FROM people p
            JOIN person_job_codes pjc ON pjc.person_id = p.person_id
            JOIN job_code_system jcs  ON jcs.job_code_id = pjc.job_code_id
            JOIN systems s            ON s.system_id = jcs.system_id
            WHERE p.badge_number = :badge
              AND pjc.end_date IS NULL
              AND s.active = TRUE
            ORDER BY s.system_name
        ");
        $stmt->execute([':badge' => $badge]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function buildHistoryWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['search'])) {
            $where[]           = "(badge_number ILIKE :search OR employee_name ILIKE :search OR submitted_by ILIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }
        if (!empty($filters['status'])) {
            $where[]           = 'status = :status';
            $params[':status'] = $filters['status'];
        }
        if (!empty($filters['leave_type'])) {
            $where[]              = 'leave_type = :leave_type';
            $params[':leave_type'] = $filters['leave_type'];
        }
        if (!empty($filters['date_from'])) {
            $where[]              = 'leave_start >= :date_from';
            $params[':date_from'] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[]            = 'leave_start <= :date_to';
            $params[':date_to'] = $filters['date_to'];
        }

        return [$where, $params];
    }
}

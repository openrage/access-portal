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

    public function listActive(int $limit = 100, int $offset = 0): array
    {
        $ph   = implode(',', array_map(fn($i) => ":s{$i}", array_keys(self::ACTIVE_STATUSES)));
        $stmt = $this->pdo->prepare("
            SELECT * FROM loa_events
            WHERE status IN ({$ph})
            ORDER BY leave_start ASC, id DESC
            LIMIT :lim OFFSET :off
        ");
        foreach (self::ACTIVE_STATUSES as $i => $s) {
            $stmt->bindValue(":s{$i}", $s);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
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

    public function listHistory(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        [$where, $params] = $this->buildHistoryWhere($filters);
        $wSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $stmt = $this->pdo->prepare("
            SELECT * FROM loa_events
            {$wSql}
            ORDER BY leave_start DESC, id DESC
            LIMIT :lim OFFSET :off
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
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

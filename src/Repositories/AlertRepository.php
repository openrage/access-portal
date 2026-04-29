<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class AlertRepository
{
    public function __construct(private PDO $pdo) {}

    // ─────────────────────────────────────────────────────────────
    // Write
    // ─────────────────────────────────────────────────────────────

    public function insert(array $data): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO alert_events
                (alert_type, severity, title, message, details, email_sent, email_sent_at)
            VALUES
                (:alert_type, :severity, :title, :message, :details, :email_sent, :email_sent_at)
            RETURNING alert_id
        ");
        $stmt->execute([
            ':alert_type'    => $data['alert_type'],
            ':severity'      => $data['severity']      ?? 'warning',
            ':title'         => $data['title'],
            ':message'       => $data['message'],
            ':details'       => isset($data['details']) ? json_encode($data['details']) : null,
            ':email_sent'    => ($data['email_sent'] ?? false) ? 'true' : 'false',
            ':email_sent_at' => $data['email_sent_at'] ?? null,
        ]);
        return (int) $stmt->fetchColumn();
    }

    public function markEmailSent(int $alertId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE alert_events
            SET email_sent = TRUE, email_sent_at = NOW()
            WHERE alert_id = :id
        ");
        $stmt->execute([':id' => $alertId]);
    }

    public function acknowledge(int $alertId, string $username): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE alert_events
            SET is_acknowledged = TRUE,
                acknowledged_by = :username,
                acknowledged_at = NOW()
            WHERE alert_id = :id
              AND is_acknowledged = FALSE
        ");
        $stmt->execute([':id' => $alertId, ':username' => $username]);
        return $stmt->rowCount() > 0;
    }

    public function acknowledgeAll(string $username): int
    {
        $stmt = $this->pdo->prepare("
            UPDATE alert_events
            SET is_acknowledged = TRUE,
                acknowledged_by = :username,
                acknowledged_at = NOW()
            WHERE is_acknowledged = FALSE
        ");
        $stmt->execute([':username' => $username]);
        return $stmt->rowCount();
    }

    // ─────────────────────────────────────────────────────────────
    // Read
    // ─────────────────────────────────────────────────────────────

    public function countUnacknowledged(): int
    {
        return (int) $this->pdo->query(
            "SELECT COUNT(*) FROM alert_events WHERE is_acknowledged = FALSE"
        )->fetchColumn();
    }

    /**
     * Returns true if an unacknowledged alert of $type exists created within
     * the last $withinHours hours.  Used to suppress duplicate alerts.
     */
    public function hasRecentAlert(string $type, int $withinHours): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM alert_events
            WHERE alert_type = :type
              AND is_acknowledged = FALSE
              AND created_at >= NOW() - (:hours * INTERVAL '1 hour')
        ");
        $stmt->bindValue(':type',  $type);
        $stmt->bindValue(':hours', $withinHours, PDO::PARAM_INT);
        $stmt->execute();
        return (int) $stmt->fetchColumn() > 0;
    }

    public function listWithFilters(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        [$where, $params] = $this->buildWhere($filters);
        $wSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmt = $this->pdo->prepare("
            SELECT alert_id, alert_type, severity, title, message, details,
                   is_acknowledged, acknowledged_by, acknowledged_at,
                   email_sent, email_sent_at, created_at
            FROM alert_events
            {$wSql}
            ORDER BY created_at DESC, alert_id DESC
            LIMIT :lim OFFSET :off
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim',  $limit,  PDO::PARAM_INT);
        $stmt->bindValue(':off',  $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countWithFilters(array $filters = []): int
    {
        [$where, $params] = $this->buildWhere($filters);
        $wSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM alert_events {$wSql}");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    public function getDistinctTypes(): array
    {
        return $this->pdo->query(
            "SELECT DISTINCT alert_type FROM alert_events ORDER BY alert_type"
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    // ─────────────────────────────────────────────────────────────
    // Internal
    // ─────────────────────────────────────────────────────────────

    private function buildWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (array_key_exists('is_acknowledged', $filters)) {
            $where[]          = 'is_acknowledged = :acked';
            $params[':acked'] = $filters['is_acknowledged'] ? 'true' : 'false';
        }

        if (!empty($filters['alert_type'])) {
            $where[]         = 'alert_type = :type';
            $params[':type'] = $filters['alert_type'];
        }

        if (!empty($filters['severity'])) {
            $where[]             = 'severity = :severity';
            $params[':severity'] = $filters['severity'];
        }

        if (!empty($filters['date_from'])) {
            $where[]              = 'created_at >= :date_from';
            $params[':date_from'] = $filters['date_from'] . ' 00:00:00';
        }

        if (!empty($filters['date_to'])) {
            $where[]            = 'created_at <= :date_to';
            $params[':date_to'] = $filters['date_to'] . ' 23:59:59';
        }

        return [$where, $params];
    }
}

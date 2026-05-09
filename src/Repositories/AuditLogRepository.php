<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\AuditSummary;
use PDO;

final class AuditLogRepository
{
    public function __construct(private PDO $pdo) {}

    // ──────────────────────────────────────────────────────────────
    // Write
    // ──────────────────────────────────────────────────────────────

    /**
     * Append one audit log entry.
     * A human-readable summary is auto-generated via AuditSummary if not
     * already present in $details['summary'].
     */
    public function logAction(
        ?string $username,
        string  $action,
        ?string $badgeNumber,
        array   $details,
        string  $ipAddress
    ): void {
        $summary = AuditSummary::generate($action, $details);

        $stmt = $this->pdo->prepare("
            INSERT INTO hr_audit_log
                (username, action, badge_number, details, ip_address, summary)
            VALUES
                (:username, :action, :badge_number, :details, :ip_address, :summary)
        ");
        $stmt->execute([
            ':username'     => $username ?? 'system',
            ':action'       => $action,
            ':badge_number' => $badgeNumber,
            ':details'      => json_encode($details),
            ':ip_address'   => $ipAddress,
            ':summary'      => $summary,
        ]);
    }

    // ──────────────────────────────────────────────────────────────
    // Read — paginated + filtered
    // ──────────────────────────────────────────────────────────────

    /**
     * Filters accepted:
     *   search      — free-text across summary, action, username, badge_number
     *   action      — exact action string
     *   category    — 'hr' | 'it' | 'admin' | 'recon' (mapped to action prefixes)
     *   username    — partial match
     *   badge       — partial match
     *   date_from   — YYYY-MM-DD
     *   date_to     — YYYY-MM-DD
     */
    public function listWithFilters(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        [$where, $params] = $this->buildWhere($filters);
        $wSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmt = $this->pdo->prepare("
            SELECT id, username, action, badge_number, summary, details, ip_address, created_at
            FROM hr_audit_log
            {$wSql}
            ORDER BY created_at DESC, id DESC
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

    /**
     * Same WHERE as listWithFilters but no LIMIT/OFFSET. Used by the
     * pagination-free /hr/audit-log view; filtering and sorting happen
     * client-side via table-utils.js once the rows are loaded.
     */
    public function listAllWithFilters(array $filters = []): array
    {
        [$where, $params] = $this->buildWhere($filters);
        $wSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmt = $this->pdo->prepare("
            SELECT id, username, action, badge_number, summary, details, ip_address, created_at
            FROM hr_audit_log
            {$wSql}
            ORDER BY created_at DESC, id DESC
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countWithFilters(array $filters = []): int
    {
        [$where, $params] = $this->buildWhere($filters);
        $wSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM hr_audit_log {$wSql}");
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->execute();
        return (int)$stmt->fetchColumn();
    }

    public function getRecent(int $limit = 100): array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, username, action, badge_number, summary, details, ip_address, created_at
            FROM hr_audit_log
            ORDER BY created_at DESC, id DESC
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Distinct action strings for filter dropdowns. */
    public function getDistinctActions(): array
    {
        return $this->pdo->query(
            "SELECT DISTINCT action FROM hr_audit_log ORDER BY action"
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    // ──────────────────────────────────────────────────────────────
    // Internal helpers
    // ──────────────────────────────────────────────────────────────

    private function buildWhere(array $filters): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['search'])) {
            $where[] = "(summary ILIKE :search
                         OR action ILIKE :search
                         OR username ILIKE :search
                         OR badge_number ILIKE :search)";
            $params[':search'] = '%' . $filters['search'] . '%';
        }

        if (!empty($filters['action'])) {
            $where[]           = 'action = :action';
            $params[':action'] = $filters['action'];
        }

        if (!empty($filters['category'])) {
            $prefixes = match ($filters['category']) {
                'hr'    => ['new_hire','transfer','termination','rehire'],
                'it'    => ['never_started','request_status_change','request_completed','system_action','system_note'],
                'recon' => ['reconciliation_link_manual','reconciliation_bulk_link_manual',
                            'reconciliation_unlink_manual','reconciliation_mark_service_account',
                            'reconciliation_unmark_service_account','reconciliation_started',
                            'reconciliation_completed'],
                'admin' => ['update_access_matrix','create_system','update_system','delete_system',
                            'create_job_code','update_job_code','delete_job_code',
                            'create_department','update_department','delete_department',
                            'run_connector','connector_mapping_added','connector_mapping_removed',
                            'create_custom_field','update_custom_field','delete_custom_field',
                            'report_export',
                            'create_portal_user','update_portal_user','delete_portal_user',
                            'ad_mapping_created','ad_mapping_toggled','ad_mapping_deleted',
                            'ad_sync_run','ad_sync_import_config'],
                default => [],
            };
            if (!empty($prefixes)) {
                $phs = [];
                foreach ($prefixes as $i => $p) {
                    $key        = ":cat{$i}";
                    $phs[]      = $key;
                    $params[$key] = $p;
                }
                $where[] = 'action IN (' . implode(',', $phs) . ')';
            }
        }

        if (!empty($filters['username'])) {
            $where[]             = 'username ILIKE :username';
            $params[':username'] = '%' . $filters['username'] . '%';
        }

        if (!empty($filters['badge'])) {
            $where[]          = 'badge_number ILIKE :badge';
            $params[':badge'] = '%' . $filters['badge'] . '%';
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

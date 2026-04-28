<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

/**
 * Tracks per-system access actions on an HR request, driving the
 * access-matrix checklist on the Request Detail page.
 */
final class HrRequestSystemActionRepository
{
    public function __construct(private PDO $pdo) {}

    // ──────────────────────────────────────────────────────────────
    // Write
    // ──────────────────────────────────────────────────────────────

    /**
     * Log one system-level action for a request.
     * Multiple entries per system are allowed (full history preserved).
     */
    public function log(
        int    $requestId,
        int    $systemId,
        string $actor,
        string $action,
        string $notes
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO hr_request_system_actions
                (request_id, system_id, actor, action, notes)
            VALUES (:rid, :sid, :actor, :action, :notes)
            RETURNING id
        ");
        $stmt->execute([
            ':rid'    => $requestId,
            ':sid'    => $systemId,
            ':actor'  => $actor,
            ':action' => $action,
            ':notes'  => ($notes !== '') ? $notes : null,
        ]);
        return (int) $stmt->fetchColumn();
    }

    // ──────────────────────────────────────────────────────────────
    // Read — system progress board
    // ──────────────────────────────────────────────────────────────

    /**
     * Returns the expected systems for this request (from the access matrix)
     * together with the latest logged action per system.
     *
     * $kinds  — hr_position_kind values to join through
     *           new_hire/rehire:  ['requested']
     *           termination:      ['remove']
     *           transfer:         ['add', 'remove']
     *           never_started:    ['requested']  (override expected action separately)
     *
     * $forceExpected — if non-null, override every row's expected_action
     *                  (used for never_started where positions stay as 'requested'
     *                   but IT now needs to revoke instead of grant)
     */
    public function getProgress(int $requestId, array $kinds, ?string $forceExpected = null): array
    {
        if (empty($kinds)) {
            return [];
        }

        // PostgreSQL ANY(?) with a text[] literal
        $kindList = '{' . implode(',', array_map(
            fn($k) => pg_escape_string($k),
            $kinds
        )) . '}';

        $expectedExpr = ($forceExpected !== null)
            ? "'" . pg_escape_string($forceExpected) . "'"
            : "CASE rp.kind::text
                   WHEN 'add'       THEN 'access_added'
                   WHEN 'requested' THEN 'access_added'
                   WHEN 'remove'    THEN 'access_removed'
                   WHEN 'current'   THEN 'access_removed'
                   ELSE 'access_added'
               END";

        $sql = "
            WITH expected AS (
                SELECT DISTINCT ON (s.system_id)
                    s.system_id,
                    s.system_name,
                    COALESCE(s.description, '') AS system_description,
                    {$expectedExpr} AS expected_action
                FROM hr_request_positions rp
                JOIN job_code_system jcs
                    ON jcs.job_code_id = rp.job_code_id
                JOIN systems s
                    ON s.system_id = jcs.system_id AND s.active = TRUE
                WHERE rp.request_id = :rid
                  AND rp.kind::text = ANY(:kinds)
                ORDER BY s.system_id,
                    CASE rp.kind::text
                        WHEN 'add'       THEN 1
                        WHEN 'requested' THEN 2
                        WHEN 'remove'    THEN 3
                        WHEN 'current'   THEN 4
                    END
            ),
            latest AS (
                SELECT DISTINCT ON (system_id)
                    system_id,
                    action       AS logged_action,
                    actor        AS logged_actor,
                    notes        AS logged_notes,
                    performed_at AS logged_at
                FROM hr_request_system_actions
                WHERE request_id = :rid2
                ORDER BY system_id, performed_at DESC
            )
            SELECT
                e.system_id,
                e.system_name,
                e.system_description,
                e.expected_action,
                la.logged_action,
                la.logged_actor,
                la.logged_notes,
                la.logged_at,
                (la.logged_action IS NOT NULL) AS is_complete
            FROM expected e
            LEFT JOIN latest la ON la.system_id = e.system_id
            ORDER BY (la.logged_action IS NOT NULL) ASC, e.system_name
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':rid' => $requestId, ':rid2' => $requestId, ':kinds' => $kindList]);
        return $stmt->fetchAll();
    }

    // ──────────────────────────────────────────────────────────────
    // Read — full history (for audit timeline)
    // ──────────────────────────────────────────────────────────────

    /**
     * All logged system actions for a request, newest first, with system name.
     */
    public function getHistoryForRequest(int $requestId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                sa.id,
                sa.system_id,
                s.system_name,
                sa.action,
                sa.actor,
                sa.notes,
                sa.performed_at
            FROM hr_request_system_actions sa
            JOIN systems s ON s.system_id = sa.system_id
            WHERE sa.request_id = :rid
            ORDER BY sa.performed_at ASC, sa.id ASC
        ");
        $stmt->execute([':rid' => $requestId]);
        return $stmt->fetchAll();
    }

    // ──────────────────────────────────────────────────────────────
    // Helpers
    // ──────────────────────────────────────────────────────────────

    /**
     * Derive position kinds and optional forced expected-action from
     * request_type + status.  Central place so controller and template agree.
     *
     * Returns [kinds[], forceExpected|null]
     */
    public static function kindsFor(string $requestType, string $requestStatus): array
    {
        if ($requestStatus === 'never_started') {
            return [['requested'], 'access_removed'];
        }
        return match ($requestType) {
            'termination' => [['remove'], null],
            'transfer'    => [['add', 'remove'], null],
            default       => [['requested'], null],  // new_hire, rehire
        };
    }
}

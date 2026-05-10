<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AlertRepository;
use App\Repositories\AuditLogRepository;
use PDO;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Detects compliance and operations conditions and persists alert_events.
 *
 * Each checker:
 *   1. Checks enabled flag in config/alerts.php
 *   2. Evaluates the condition against live data
 *   3. Skips if a recent unacknowledged alert of the same type already exists (dedup)
 *   4. Inserts an alert_events row and attempts email notification
 *
 * Add new alert types by implementing a private checkXxx() method and calling
 * it from detect().
 */
final class AlertService
{
    private array $config;
    private array $emailConfig;

    public function __construct(
        private PDO              $pdo,
        private AlertRepository  $repo,
        private AuditLogRepository $auditRepo
    ) {
        $this->config      = require __DIR__ . '/../../config/alerts.php';
        $this->emailConfig = require __DIR__ . '/../../config/email.php';
    }

    /**
     * Override the configured dedup_hours for this run only.
     * Pass 0 to force all enabled rules to fire regardless of recent alerts.
     */
    public function setDedupHours(int $hours): void
    {
        $this->config['dedup_hours'] = $hours;
    }

    /**
     * Run all enabled checkers. Returns alert IDs of newly generated alerts.
     */
    public function detect(string $triggeredBy = 'system'): array
    {
        return array_merge(
            $this->checkGhostAccess($triggeredBy),
            $this->checkOverdueTerminations($triggeredBy),
            $this->checkHighReconDrift($triggeredBy),
            $this->checkNeverStartedNewHires($triggeredBy),
            $this->checkHighManualInterventions($triggeredBy),
            $this->checkLoaAccessNotSuspended($triggeredBy),
            $this->checkLoaAccessNotRestored($triggeredBy)
        );
    }

    // ─────────────────────────────────────────────────────────────
    // Checkers
    // ─────────────────────────────────────────────────────────────

    private function checkGhostAccess(string $triggeredBy): array
    {
        $rule = $this->config['rules']['ghost_access'] ?? [];
        if (empty($rule['enabled'])) {
            return [];
        }

        $threshold  = (int)($rule['threshold'] ?? 1);
        $dedupHours = (int)($this->config['dedup_hours'] ?? 24);

        $count = (int) $this->pdo->query("
            SELECT COUNT(*)
            FROM reconciliation_results rr
            LEFT JOIN connector_imports ci ON rr.import_id = ci.import_id
            WHERE rr.issues @> '[\"ghost\"]'
              AND rr.link_status = 'unlinked'
              AND rr.is_service_account = FALSE
        ")->fetchColumn();

        if ($count < $threshold || $this->repo->hasRecentAlert('ghost_access', $dedupHours)) {
            return [];
        }

        $message = "{$count} terminated employee(s) have active system access. Immediate review required.";
        $alertId = $this->persist('ghost_access', $rule['severity'] ?? 'critical', $rule['label'], $message, ['ghost_count' => $count]);
        $this->trySendEmail($alertId, $rule['label'], $message);
        $this->logGenerated($triggeredBy, 'ghost_access', $count, $alertId);

        return [$alertId];
    }

    private function checkOverdueTerminations(string $triggeredBy): array
    {
        $rule = $this->config['rules']['overdue_termination'] ?? [];
        if (empty($rule['enabled'])) {
            return [];
        }

        $threshold  = (int)($rule['threshold'] ?? 1);
        $dedupHours = (int)($this->config['dedup_hours'] ?? 24);

        $count = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM hr_requests WHERE status = 'out_of_compliance'"
        )->fetchColumn();

        if ($count < $threshold || $this->repo->hasRecentAlert('overdue_termination', $dedupHours)) {
            return [];
        }

        $message = "{$count} termination request(s) are past the IT compliance deadline without completion.";
        $alertId = $this->persist('overdue_termination', $rule['severity'] ?? 'critical', $rule['label'], $message, ['count' => $count]);
        $this->trySendEmail($alertId, $rule['label'], $message);
        $this->logGenerated($triggeredBy, 'overdue_termination', $count, $alertId);

        return [$alertId];
    }

    private function checkHighReconDrift(string $triggeredBy): array
    {
        $rule = $this->config['rules']['high_recon_drift'] ?? [];
        if (empty($rule['enabled'])) {
            return [];
        }

        $thresholdPct = (float)($rule['threshold_pct'] ?? 10.0);
        $dedupHours   = (int)($this->config['dedup_hours'] ?? 24);

        $rows = $this->pdo->query("
            SELECT
                COALESCE(rr.source_system, ci.source_system) AS source_system,
                COUNT(*)                                      AS total,
                COUNT(*) FILTER (
                    WHERE rr.issues @> '[\"ghost\"]'
                      AND rr.link_status = 'unlinked'
                      AND rr.is_service_account = FALSE
                )                                             AS ghosts
            FROM reconciliation_results rr
            LEFT JOIN connector_imports ci ON rr.import_id = ci.import_id
            GROUP BY COALESCE(rr.source_system, ci.source_system)
            HAVING COALESCE(rr.source_system, ci.source_system) IS NOT NULL
        ")->fetchAll(PDO::FETCH_ASSOC);

        $drifting = [];
        foreach ($rows as $row) {
            $total  = (int)$row['total'];
            $ghosts = (int)$row['ghosts'];
            if ($total > 0 && ($ghosts / $total * 100) >= $thresholdPct) {
                $drifting[] = [
                    'source_system' => $row['source_system'],
                    'total'         => $total,
                    'ghosts'        => $ghosts,
                    'pct'           => round($ghosts / $total * 100, 1),
                ];
            }
        }

        if (empty($drifting) || $this->repo->hasRecentAlert('high_recon_drift', $dedupHours)) {
            return [];
        }

        $parts   = array_map(fn($s) => "{$s['source_system']} ({$s['pct']}%)", $drifting);
        $message = "Ghost rate exceeds {$thresholdPct}% threshold in: " . implode(', ', $parts) . '.';
        $alertId = $this->persist('high_recon_drift', $rule['severity'] ?? 'warning', $rule['label'], $message, ['systems' => $drifting, 'threshold_pct' => $thresholdPct]);
        $this->trySendEmail($alertId, $rule['label'], $message);
        $this->logGenerated($triggeredBy, 'high_recon_drift', count($drifting), $alertId);

        return [$alertId];
    }

    private function checkNeverStartedNewHires(string $triggeredBy): array
    {
        $rule = $this->config['rules']['never_started_new_hires'] ?? [];
        if (empty($rule['enabled'])) {
            return [];
        }

        $threshold  = (int)($rule['threshold'] ?? 1);
        $dedupHours = (int)($this->config['dedup_hours'] ?? 24);

        $count = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM hr_requests WHERE status = 'never_started'"
        )->fetchColumn();

        if ($count < $threshold || $this->repo->hasRecentAlert('never_started_new_hires', $dedupHours)) {
            return [];
        }

        $message = "{$count} new hire request(s) in Never-Started status require access revocation action.";
        $alertId = $this->persist('never_started_new_hires', $rule['severity'] ?? 'warning', $rule['label'], $message, ['count' => $count]);
        $this->trySendEmail($alertId, $rule['label'], $message);
        $this->logGenerated($triggeredBy, 'never_started_new_hires', $count, $alertId);

        return [$alertId];
    }

    private function checkHighManualInterventions(string $triggeredBy): array
    {
        $rule = $this->config['rules']['high_manual_interventions'] ?? [];
        if (empty($rule['enabled'])) {
            return [];
        }

        $threshold  = (int)($rule['threshold']   ?? 10);
        $windowDays = (int)($rule['window_days'] ?? 30);
        $dedupHours = (int)($this->config['dedup_hours'] ?? 24);

        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM hr_audit_log
            WHERE action IN ('reconciliation_link_manual', 'reconciliation_bulk_link_manual')
              AND created_at >= NOW() - (:days * INTERVAL '1 day')
        ");
        $stmt->bindValue(':days', $windowDays, PDO::PARAM_INT);
        $stmt->execute();
        $count = (int) $stmt->fetchColumn();

        if ($count < $threshold || $this->repo->hasRecentAlert('high_manual_interventions', $dedupHours)) {
            return [];
        }

        $message = "{$count} manual reconciliation links in the last {$windowDays} days. This may indicate poor auto-matching quality.";
        $alertId = $this->persist('high_manual_interventions', $rule['severity'] ?? 'info', $rule['label'], $message, ['count' => $count, 'window_days' => $windowDays]);
        $this->trySendEmail($alertId, $rule['label'], $message);
        $this->logGenerated($triggeredBy, 'high_manual_interventions', $count, $alertId);

        return [$alertId];
    }

    private function checkLoaAccessNotSuspended(string $triggeredBy): array
    {
        $rule = $this->config['rules']['loa_access_not_suspended'] ?? [];
        if (empty($rule['enabled'])) {
            return [];
        }

        $thresholdHours = (int)($rule['threshold_hours'] ?? 24);
        $dedupHours     = (int)($this->config['dedup_hours'] ?? 24);

        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(DISTINCT e.id)
                FROM loa_events e
                WHERE e.status = 'on_leave'
                  AND e.access_action != 'none'
                  AND e.affected_systems != '[]'
                  AND e.started_at IS NOT NULL
                  AND e.started_at < NOW() - (:hours * INTERVAL '1 hour')
                  AND EXISTS (
                      SELECT 1
                      FROM json_array_elements_text(e.affected_systems::json) AS sys_name
                      JOIN systems s ON s.system_name = sys_name AND s.active = TRUE
                      WHERE NOT EXISTS (
                          SELECT 1 FROM loa_system_actions sa
                          WHERE sa.loa_id = e.id
                            AND sa.system_id = s.system_id
                            AND sa.phase = 'suspend'
                      )
                  )
            ");
            $stmt->bindValue(':hours', $thresholdHours, PDO::PARAM_INT);
            $stmt->execute();
            $count = (int) $stmt->fetchColumn();
        } catch (\Throwable) {
            return [];
        }

        if ($count < 1 || $this->repo->hasRecentAlert('loa_access_not_suspended', $dedupHours)) {
            return [];
        }

        $message = "{$count} leave event(s) have not had access suspended more than {$thresholdHours} hours after leave started.";
        $alertId = $this->persist('loa_access_not_suspended', $rule['severity'] ?? 'critical', $rule['label'], $message, ['count' => $count, 'threshold_hours' => $thresholdHours]);
        $this->trySendEmail($alertId, $rule['label'], $message);
        $this->logGenerated($triggeredBy, 'loa_access_not_suspended', $count, $alertId);

        return [$alertId];
    }

    private function checkLoaAccessNotRestored(string $triggeredBy): array
    {
        $rule = $this->config['rules']['loa_access_not_restored'] ?? [];
        if (empty($rule['enabled'])) {
            return [];
        }

        $thresholdHours = (int)($rule['threshold_hours'] ?? 48);
        $dedupHours     = (int)($this->config['dedup_hours'] ?? 24);

        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(DISTINCT e.id)
                FROM loa_events e
                WHERE e.status = 'returned'
                  AND e.access_action = 'suspend'
                  AND e.affected_systems != '[]'
                  AND e.returned_at IS NOT NULL
                  AND e.returned_at < NOW() - (:hours * INTERVAL '1 hour')
                  AND EXISTS (
                      SELECT 1
                      FROM json_array_elements_text(e.affected_systems::json) AS sys_name
                      JOIN systems s ON s.system_name = sys_name AND s.active = TRUE
                      WHERE NOT EXISTS (
                          SELECT 1 FROM loa_system_actions sa
                          WHERE sa.loa_id = e.id
                            AND sa.system_id = s.system_id
                            AND sa.phase = 'restore'
                      )
                  )
            ");
            $stmt->bindValue(':hours', $thresholdHours, PDO::PARAM_INT);
            $stmt->execute();
            $count = (int) $stmt->fetchColumn();
        } catch (\Throwable) {
            return [];
        }

        if ($count < 1 || $this->repo->hasRecentAlert('loa_access_not_restored', $dedupHours)) {
            return [];
        }

        $message = "{$count} returned employee(s) have not had access restored more than {$thresholdHours} hours after their recorded return.";
        $alertId = $this->persist('loa_access_not_restored', $rule['severity'] ?? 'warning', $rule['label'], $message, ['count' => $count, 'threshold_hours' => $thresholdHours]);
        $this->trySendEmail($alertId, $rule['label'], $message);
        $this->logGenerated($triggeredBy, 'loa_access_not_restored', $count, $alertId);

        return [$alertId];
    }

    // ─────────────────────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────────────────────

    private function persist(string $type, string $severity, string $title, string $message, array $details = []): int
    {
        return $this->repo->insert([
            'alert_type' => $type,
            'severity'   => $severity,
            'title'      => $title,
            'message'    => $message,
            'details'    => $details,
            'email_sent' => false,
        ]);
    }

    private function trySendEmail(int $alertId, string $title, string $message): void
    {
        $recipients = $this->config['recipients'] ?? [];
        if (empty($recipients)) {
            return;
        }

        try {
            $from     = $this->emailConfig['from_email'];
            $fromName = $this->emailConfig['from_name'];
            $subject  = '[KCC Alert] ' . $title;
            $eol      = "\r\n";
            $body     = "KCC Access Portal — Compliance Alert{$eol}";
            $body    .= str_repeat('=', 45) . $eol . $eol;
            $body    .= "Alert:     {$title}{$eol}";
            $body    .= "Generated: " . date('Y-m-d H:i:s') . " UTC{$eol}{$eol}";
            $body    .= $message . $eol . $eol;
            $body    .= "Review alerts at /admin/alerts{$eol}";

            if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
                $mail = new PHPMailer(true);
                $mail->isSMTP();
                $mail->Host       = $this->emailConfig['smtp_host'];
                $mail->Port       = (int)$this->emailConfig['smtp_port'];
                $mail->SMTPAuth   = (bool)$this->emailConfig['smtp_auth'];
                $mail->SMTPAutoTLS = false;
                $mail->setFrom($from, $fromName);
                foreach ($recipients as $to) {
                    $mail->addAddress($to);
                }
                $mail->isHTML(false);
                $mail->Subject = $subject;
                $mail->Body    = $body;
                $mail->send();
            } else {
                $headers = "From: {$from}\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
                foreach ($recipients as $to) {
                    mail($to, $subject, $body, $headers);
                }
            }

            $this->repo->markEmailSent($alertId);
        } catch (\Throwable $e) {
            error_log('AlertService email failed: ' . $e->getMessage());
        }
    }

    private function logGenerated(string $actor, string $alertType, int $count, int $alertId): void
    {
        try {
            $this->auditRepo->logAction(
                $actor,
                'alert_generated',
                null,
                [
                    'summary'    => "Alert generated: {$alertType} (count: {$count})",
                    'alert_id'   => $alertId,
                    'alert_type' => $alertType,
                    'count'      => $count,
                ],
                '127.0.0.1'
            );
        } catch (\Throwable) {
            // Logging must not block alert generation
        }
    }
}

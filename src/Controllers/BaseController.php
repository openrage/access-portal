<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Security\Session;
use App\Views\View;
use App\Database\Connection;
use App\Services\EmailNotificationService;

class BaseController
{
    protected function getPdo()
    {
        $db = require __DIR__ . '/../../config/database.php';
        return Connection::pdo($db);
    }

    protected function checkCsrfToken(string $redirectUrl): void
    {
        try {
            Session::requireCsrfToken($_POST["csrf_token"] ?? null);
        } catch (\RuntimeException $e) {
            \App\Http\Flash::set('error', 'Invalid session token. Please try again.');
            header("Location: $redirectUrl");
            exit;
        }
    }

    /**
     * CSRF check for AJAX/JSON endpoints.
     * Returns a 403 JSON Response on failure instead of redirecting.
     * Usage: if ($err = $this->checkCsrfTokenForAjax()) return $err;
     */
    protected function checkCsrfTokenForAjax(): ?Response
    {
        try {
            Session::requireCsrfToken($_POST['csrf_token'] ?? null);
            return null;
        } catch (\RuntimeException) {
            return new Response(403, ['Content-Type' => 'application/json'],
                json_encode(['ok' => false, 'error' => 'Invalid session token — please reload the page and try again.']));
        }
    }

    protected function render(string $template, array $data = [], int $status = 200): Response
    {
        $html = View::render($template, $data);
        return new Response($status, ["Content-Type" => "text/html; charset=utf-8"], $html);
    }

    protected function requireLogin(): array
    {
        $u = Session::user();
        if (!$u) {
            \App\Http\Flash::set('info', 'Please log in to continue.');
            header("Location: /login");
            exit;
        }
        return $u;
    }

    protected function requireHrOrAdmin(): array
    {
        $u     = $this->requireLogin();
        $roles = $u["roles"] ?? [];
        if (!in_array("hr", $roles, true) && !in_array("admin", $roles, true)) {
            $this->accessDenied();
        }
        return $u;
    }

    // ========================
    // Permission Helpers
    // ========================

    protected function requireHr(): array
    {
        $u = $this->requireLogin();
        if (!Session::hasRole("hr")) {
            $this->accessDenied();
        }
        return $u;
    }

    protected function requireAdmin(): array
    {
        $u = $this->requireLogin();
        if (!Session::hasRole("admin")) {
            $this->accessDenied();
        }
        return $u;
    }

    protected function requireAuditor(): array
    {
        $u = $this->requireLogin();
        if (!Session::hasRole("auditor")) {
            $this->accessDenied();
        }
        return $u;
    }

    protected function requireViewer(): array
    {
        $u = $this->requireLogin();
        if (!Session::hasRole("viewer")) {
            $this->accessDenied();
        }
        return $u;
    }

    protected function requireReportsAccess(): array
    {
        $u = $this->requireLogin();
        if (!Session::hasRole("hr") && !Session::hasRole("reports") && !Session::hasRole("auditor")) {
            $this->accessDenied();
        }
        return $u;
    }

    protected function canManageRequests(): bool
    {
        return Session::hasRole("hr");
    }

    protected function canDeleteRequests(): bool
    {
        return Session::hasRole("admin");
    }

    protected function canManagePeople(): bool
    {
        return Session::hasRole("hr");
    }

    protected function canViewAuditLog(): bool
    {
        return Session::hasRole("hr");
    }

    protected function canViewReports(): bool
    {
        return Session::hasRole("hr") || Session::hasRole("reports") || Session::hasRole("auditor");
    }

    protected function accessDenied(): void
    {
        http_response_code(403);
        header("Content-Type: text/html; charset=utf-8");
        echo "<!DOCTYPE html><html><head><title>Access Denied</title></head><body><h1>403 Forbidden</h1><p>You do not have permission to access this resource.</p></body></html>";
        exit;
    }

    protected function buildJobCodeDescriptions(array $jobCodes, array $jobCodeIds): array
    {
        $descMap = [];
        foreach ($jobCodes as $jc) {
            $descMap[(int)$jc["job_code_id"]] = $jc["description"] ?: "(No description)";
        }

        $curDesc = [];
        foreach ($jobCodeIds as $jid) {
            if (isset($descMap[$jid])) {
                $curDesc[] = $descMap[$jid];
            }
        }
        return $curDesc;
    }

    // ========================
    // Validation Helpers
    // ========================
    protected function getPost(string $key): string
    {
        return trim($_POST[$key] ?? "");
    }

    protected function getQuery(string $key): string
    {
        return trim($_GET[$key] ?? "");
    }

    protected function getPostArray(string $key): array
    {
        $value = $_POST[$key] ?? [];
        if (!is_array($value)) {
            $value = [$value];
        }
        return array_values(array_map('trim', $value));
    }

    protected function addValidationError(array &$errors, string $field, string $message): void
    {
        $errors[$field][] = $message;
    }

    protected function validateRequiredString(array &$errors, string $key, string $label): string
    {
        $v = $this->getPost($key);
        if ($v === "") {
            $this->addValidationError($errors, $key, $label . ' is required.');
        }
        return $v;
    }

    protected function validateRequiredDate(array &$errors, string $key, string $label): string
    {
        $v = $this->validateRequiredString($errors, $key, $label);
        if ($v !== "" && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            $this->addValidationError($errors, $key, $label . ' must be a valid date.');
        }
        return $v;
    }

    protected function validateRequiredDigits(array &$errors, string $key, string $label, int $len): string
    {
        $v = $this->validateRequiredString($errors, $key, $label);
        if ($v !== "" && !preg_match('/^\d{' . $len . '}$/', $v)) {
            $this->addValidationError($errors, $key, $label . ' must be exactly ' . $len . ' digits.');
        }
        return $v;
    }

    protected function validateOptionalDigits(array &$errors, string $key, string $label, int $len): ?string
    {
        $v = $this->getPost($key);
        if ($v === "") {
            return null;
        }
        if (!preg_match('/^\d{' . $len . '}$/', $v)) {
            $this->addValidationError($errors, $key, $label . ' must be exactly ' . $len . ' digits if provided.');
            return null;
        }
        return $v;
    }

    protected function validateJobCodes(array &$errors): array
    {
        $jobCodes = $this->getPostArray('job_codes');
        $ids = array_values(array_filter(array_unique(array_map('intval', $jobCodes))));
        if (count($ids) < 1) {
            $this->addValidationError($errors, 'job_codes', 'Select at least one job code.');
        }
        if (count($ids) > 3) {
            $this->addValidationError($errors, 'job_codes', 'Select no more than 3 job codes.');
        }
        return $ids;
    }

    protected function debugLog(string $message, array $context = []): void
    {
        static $cfg = null;
        if ($cfg === null) {
            $cfg = require __DIR__ . '/../../config/debug.php';
        }

        if (!($cfg['debug_enabled'] ?? false)) {
            return;
        }

        $levels = ['error' => 0, 'warning' => 1, 'info' => 2, 'debug' => 3];
        $configured = $levels[$cfg['log_level'] ?? 'error'] ?? 0;
        if ($configured < $levels['debug']) {
            return;
        }

        $entry = '[KCC-PORTAL][DEBUG] ' . $message;
        if (!empty($context)) {
            $entry .= ' ' . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        $path = $cfg['log_path'] ?? '/var/log/php8.3-fpm.log';
        if ($path === '/var/log/php8.3-fpm.log') {
            error_log($entry);
        } else {
            error_log($entry . PHP_EOL, 3, $path);
        }
    }

    protected function logAction(string $action, array $details): void
    {
        try {
            $user = Session::user();
            if (!$user) {
                return; // no user, skip logging
            }
            $username = $user['username'] ?? 'unknown';
            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

            $pdo = $this->getPdo();
            $auditRepo = new \App\Repositories\AuditLogRepository($pdo);
            $auditRepo->logAction($username, $action, $details['badge_number'] ?? null, $details, $ipAddress);
        } catch (\Throwable $e) {
            // Logging failure should not break main flow
            error_log('Audit log failed: ' . $e->getMessage());
        }
    }

    protected function exportCsv(string $filename, array $headers, array $rows): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, $headers);

        foreach ($rows as $row) {
            fputcsv($output, $row);
        }

        fclose($output);
        exit;
    }

    protected function exportCsvWithMeta(
        string $filename,
        string $title,
        array  $params,
        array  $headers,
        array  $rows
    ): void {
        $user        = Session::user();
        $exportedBy  = $user['username'] ?? 'unknown';
        $generatedAt = date('Y-m-d H:i:s') . ' UTC';

        $paramStr = empty($params)
            ? 'All records (no filters applied)'
            : implode('; ', array_map(fn($k, $v) => "{$k}: {$v}", array_keys($params), $params));

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

        fputcsv($output, [$title]);
        fputcsv($output, ['Generated:', $generatedAt, 'Exported By:', $exportedBy]);
        fputcsv($output, ['Parameters:', $paramStr]);
        fputcsv($output, []);
        fputcsv($output, $headers);

        foreach ($rows as $row) {
            fputcsv($output, $row);
        }

        fclose($output);
        exit;
    }

    /**
     * Dispatch a configurable email event by key.
     * Templates and recipients live in the database (admin-editable at
     * /admin/email-notifications). Modules call this directly with their
     * own event key after registering it via $registry->addEmailEvent().
     */
    protected function dispatchEmailEvent(string $eventKey, array $data, ?string $subjectOverride = null): void
    {
        EmailNotificationService::instance()->dispatch($eventKey, $data, $subjectOverride);
    }

    /**
     * Convenience wrapper for the five core HR events. Pre-renders the
     * action-specific blocks (access_requested, access_removed, etc.) from
     * job-code IDs, then dispatches via the configurable system.
     */
    protected function sendHrNotification(string $action, array $data, ?string $subject = null): void
    {
        try {
            $jcRepo = new \App\Repositories\JobCodeRepository($this->getPdo());
            $eol    = "\r\n";

            $data['action_label'] = ucfirst(str_replace('_', ' ', $action));

            switch ($action) {
                case 'new_hire':
                case 'rehire':
                    $data['access_requested'] = $this->formatJobCodeAccessBlock($jcRepo, $data['job_codes'] ?? [], $eol);
                    break;
                case 'transfer':
                    $data['access_removed']   = $this->formatJobCodeAccessBlock($jcRepo, $data['old_job_codes'] ?? [], $eol);
                    $data['access_requested'] = $this->formatJobCodeAccessBlock($jcRepo, $data['job_codes'] ?? [], $eol);
                    break;
                case 'termination':
                    $data['access_removed']   = $this->formatJobCodeAccessBlock($jcRepo, $data['job_codes'] ?? [], $eol);
                    break;
                case 'never_started':
                    $data['access_to_revoke'] = $this->formatJobCodeAccessBlock($jcRepo, $data['job_codes'] ?? [], $eol);
                    break;
            }

            if (!empty($data['notes'])) {
                $data['notes'] = trim((string) $data['notes']);
            }

            $this->dispatchEmailEvent($action, $data, $subject);
        } catch (\Throwable $e) {
            error_log('=== EMAIL ERROR: sendHrNotification failed: ' . $e->getMessage());
        }
    }

    protected function formatJobCodeAccessBlock(
        \App\Repositories\JobCodeRepository $jcRepo,
        array $jobCodeIds,
        string $eol = "\r\n"
    ): string {
        $body = '';
        foreach ($jobCodeIds as $jobCodeId) {
            $jc = $jcRepo->findById((int) $jobCodeId);
            if (!$jc) {
                continue;
            }
            $body .= "- " . $jc['job_code'] . " (" . ($jc['description'] ?: 'No description') . ")" . $eol;
            foreach ($jcRepo->getSystemsForJobCode((int) $jobCodeId) as $system) {
                $body .= "  System: " . $system['system_name'] . $eol;
            }
            $body .= $eol;
        }
        return rtrim($body, "\r\n");
    }
}

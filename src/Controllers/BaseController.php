<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Security\Session;
use App\Views\View;
use App\Database\Connection;
use PHPMailer\PHPMailer\PHPMailer;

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

    protected function sendHrNotification(string $action, array $data, ?string $subject = null): void
    {
        try {
            $emailConfig = require __DIR__ . '/../../config/email.php';
            $pdo = $this->getPdo();
            $jcRepo = new \App\Repositories\JobCodeRepository($pdo);

            if ($subject === null) {
                $subject = ucfirst(str_replace('_', ' ', $action)) . ' - ' . $data['first_name'] . ' ' . $data['last_name'] . ' - ' . $data['effective_date'];
            }
            $body = $this->buildEmailBody($action, $data, $jcRepo);

            $to = $emailConfig['helpdesk_email'];
            $from = $emailConfig['from_email'];
            $fromName = $emailConfig['from_name'];
            $cc = $emailConfig['cc_email'] ?? null;

            if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
                try {
                    $this->sendViaPhpMailer($subject, $body, $to, $from, $fromName, $cc, $emailConfig);
                } catch (\Throwable $e) {
                    error_log('=== EMAIL ERROR: PHPMailer failed, falling back to native mail(): ' . $e->getMessage());
                    if (function_exists('mail')) {
                        $this->sendViaNativeMail($subject, $body, $to, $from, $cc, $emailConfig['message_id_domain'] ?? 'localhost');
                    } else {
                        throw $e;
                    }
                }
            } elseif (function_exists('mail')) {
                $this->sendViaNativeMail($subject, $body, $to, $from, $cc, $emailConfig['message_id_domain'] ?? 'localhost');
            } else {
                throw new \RuntimeException('No email transport available');
            }
        } catch (\Throwable $e) {
            error_log('=== EMAIL ERROR: sendHrNotification failed: ' . $e->getMessage());
        }
    }

    private function sendViaPhpMailer(string $subject, string $body, string $to, string $from, string $fromName, ?string $cc = null, array $emailConfig = []): void
    {
        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $emailConfig['smtp_host'];
            $mail->Port = (int)$emailConfig['smtp_port'];
            $mail->SMTPAuth = (bool)$emailConfig['smtp_auth'];

            if (!empty($emailConfig['smtp_secure'])) {
                $mail->SMTPSecure = $emailConfig['smtp_secure'];
            } else {
                $mail->SMTPAutoTLS = false;
            }

            $mail->setFrom($from, $fromName);
            $mail->addAddress($to);

            if ($cc) {
                $mail->addCC($cc);
            }

            $mail->isHTML(false);
            $mail->Subject = $subject;
            $mail->Body = $body;
            $mail->MessageID = $this->generateMessageId($emailConfig['message_id_domain'] ?? 'localhost');

            $mail->send();
        } catch (\Exception $e) {
            error_log('=== EMAIL ERROR: PHPMailer send failed: ' . $e->getMessage());
            throw $e;
        }
    }

    private function sendViaNativeMail(string $subject, string $body, string $to, string $from, ?string $cc = null, string $domain = 'localhost'): void
    {
        try {
            $headers = "From: " . $from . "\r\n";
            if ($cc !== null && $cc !== '') {
                $headers .= "Cc: " . $cc . "\r\n";
            }
            $headers .= "Message-ID: " . $this->generateMessageId($domain) . "\r\n";
            $headers .= "MIME-Version: 1.0\r\n";
            $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

            $additionalParameters = '-f ' . escapeshellarg($from);
            $mailResult = mail($to, $subject, $body, $headers, $additionalParameters);

            if (!$mailResult) {
                throw new \RuntimeException('Native mail() function returned false');
            }
        } catch (\Throwable $e) {
            error_log('=== EMAIL ERROR: native mail() failed: ' . $e->getMessage());
            throw $e;
        }
    }



    private function buildEmailBody(string $action, array $data, \App\Repositories\JobCodeRepository $jcRepo): string
    {
        $eol = "\r\n";
        $body = "HR Action: " . ucfirst(str_replace('_', ' ', $action)) . $eol;
        $body .= "First Name: " . $data['first_name'] . $eol;
        $body .= "Last Name: " . $data['last_name'] . $eol;
        $body .= "Badge Number: " . $data['badge_number'] . $eol;
        if (!empty($data['prox_card_number'])) {
            $body .= "Prox Card Number: " . $data['prox_card_number'] . $eol;
        }
        $body .= "Effective Date: " . $data['effective_date'] . $eol;
        $body .= "Submitted By: " . $data['submitted_by'] . $eol;

        if ($action === 'new_hire' || $action === 'rehire') {
            $body .= $eol . "Access Requested:" . $eol;
            $body .= $this->formatJobCodeSystems($jcRepo, $data['job_codes'] ?? [], $eol);
        } elseif ($action === 'transfer') {
            $body .= $eol . "Access Removed:" . $eol;
            $body .= $this->formatJobCodeSystems($jcRepo, $data['old_job_codes'] ?? [], $eol);
            $body .= $eol . "Access Requested:" . $eol;
            $body .= $this->formatJobCodeSystems($jcRepo, $data['job_codes'] ?? [], $eol);
        } elseif ($action === 'termination') {
            $body .= $eol . "Access Removed:" . $eol;
            $body .= $this->formatJobCodeSystems($jcRepo, $data['job_codes'] ?? [], $eol);
        } elseif ($action === 'never_started') {
            if (!empty($data['job_codes'])) {
                $body .= $eol . "Access to Revoke:" . $eol;
                $body .= $this->formatJobCodeSystems($jcRepo, $data['job_codes'], $eol);
            }
        } elseif ($action === 'loa_submitted') {
            $leaveTypeLabels = [
                'medical'  => 'Medical Leave',
                'fmla'     => 'FMLA',
                'parental' => 'Parental Leave',
                'military' => 'Military Leave',
                'personal' => 'Personal Leave',
                'other'    => 'Other',
            ];
            $accessActionLabels = [
                'suspend' => 'Suspend Access',
                'revoke'  => 'Revoke Access',
                'none'    => 'No Access Change',
            ];
            $body .= "Leave Type: " . ($leaveTypeLabels[$data['leave_type'] ?? ''] ?? ($data['leave_type'] ?? '')) . $eol;
            $body .= "Leave Start: " . ($data['leave_start'] ?? '') . $eol;
            $body .= "Expected Return: " . ((!empty($data['expected_return'])) ? $data['expected_return'] : 'Not specified') . $eol;
            $body .= "Access Action: " . ($accessActionLabels[$data['access_action'] ?? ''] ?? '') . $eol;
            $systems = (array)($data['affected_systems'] ?? []);
            if (!empty($systems)) {
                $verb = match ($data['access_action'] ?? '') {
                    'suspend' => 'Suspend',
                    'revoke'  => 'Revoke',
                    default   => 'Note',
                };
                $body .= $eol . "Systems to {$verb}:" . $eol;
                foreach ($systems as $sys) {
                    $body .= "  - " . $sys . $eol;
                }
            }
        } elseif ($action === 'loa_returned') {
            $leaveTypeLabels = [
                'medical'  => 'Medical Leave',
                'fmla'     => 'FMLA',
                'parental' => 'Parental Leave',
                'military' => 'Military Leave',
                'personal' => 'Personal Leave',
                'other'    => 'Other',
            ];
            $body .= "Leave Type: " . ($leaveTypeLabels[$data['leave_type'] ?? ''] ?? ($data['leave_type'] ?? '')) . $eol;
            $body .= "Return Date: " . ($data['actual_return'] ?? '') . $eol;
            $accessRestoreLabels = [
                'suspend' => 'Unsuspend Access',
                'revoke'  => 'Re-provision Access',
                'none'    => 'No Access Change',
            ];
            $body .= "Action Required: " . ($accessRestoreLabels[$data['access_action'] ?? ''] ?? '') . $eol;
            $systems = (array)($data['affected_systems'] ?? []);
            if (!empty($systems)) {
                $body .= $eol . "Systems to Restore:" . $eol;
                foreach ($systems as $sys) {
                    $body .= "  - " . $sys . $eol;
                }
            }
        }

        if (!empty($data['notes'])) {
            $body .= $eol . "Notes: " . trim($data['notes']) . $eol;
        }

        return trim($body, "\r\n") . $eol;
    }

    private function formatJobCodeSystems(\App\Repositories\JobCodeRepository $jcRepo, array $jobCodeIds, string $eol): string
    {
        $body = '';
        foreach ($jobCodeIds as $jobCodeId) {
            $jc = $jcRepo->findById((int)$jobCodeId);
            if (!$jc) {
                continue;
            }
            $body .= "- " . $jc['job_code'] . " (" . ($jc['description'] ?: 'No description') . ")" . $eol;
            $systems = $jcRepo->getSystemsForJobCode((int)$jobCodeId);
            foreach ($systems as $system) {
                $body .= "  System: " . $system['system_name'] . $eol;
            }
            $body .= $eol;
        }
        return $body;
    }

    private function generateMessageId(string $domain = 'kansascrossingcasino.com'): string
    {
        $uniquePart = bin2hex(random_bytes(8));
        return '<KCC-WEB-' . time() . '-' . $uniquePart . '@' . $domain . '>';
    }
}

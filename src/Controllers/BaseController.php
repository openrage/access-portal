<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Security\Session;
use App\Views\View;
use App\Database\Connection;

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

    protected function render(string $template, array $data = [], int $status = 200): Response
    {
        $html = View::render($template, $data);
        return new Response($status, ["Content-Type" => "text/html; charset=utf-8"], $html);
    }

    protected function requireLogin(): array
    {
        $u = Session::user();
        if (!$u) {
            header("Location: /login");
            exit;
        }
        return $u;
    }

    protected function requireHrOrAdmin(): array
    {
        $u = Session::user();
        $roles = $u["roles"] ?? [];
        if (!$u || !is_array($roles) || (!in_array("hr", $roles, true) && !in_array("admin", $roles, true))) {
            $this->accessDenied();
        }
        return $u;
    }

    // ========================
    // Permission Helpers
    // ========================

    protected function requireHr(): array
    {
        $u = Session::user();
        if (!Session::hasRole("hr")) {
            $this->accessDenied();
        }
        return $u;
    }

    protected function requireAdmin(): array
    {
        $u = Session::user();
        if (!Session::hasRole("admin")) {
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
        // Set headers for CSV download
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');

        // Open output stream
        $output = fopen('php://output', 'w');

        // Write BOM for UTF-8
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

        // Write headers
        fputcsv($output, $headers);

        // Write rows
        foreach ($rows as $row) {
            fputcsv($output, $row);
        }

        // Close stream
        fclose($output);
        exit;
    }
}

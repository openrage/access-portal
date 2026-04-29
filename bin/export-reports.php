#!/usr/bin/env php
<?php

/**
 * Scheduled Report Export
 *
 * Generates key CSV reports and writes them to storage/reports/{YYYY-MM-DD}/.
 * Designed to be run via cron. All output goes to stdout.
 *
 * Usage:
 *   php bin/export-reports.php [--report=all|turnover|compliance|ghosts|audit]
 *
 * Cron examples:
 *   # Daily at 6 AM — full report set
 *   0 6 * * * php /var/www/access-portal/bin/export-reports.php >> /var/log/kcc-report-export.log 2>&1
 *
 *   # Weekly Monday at 7 AM — turnover only
 *   0 7 * * 1 php /var/www/access-portal/bin/export-reports.php --report=turnover >> /var/log/kcc-report-export.log 2>&1
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

$db  = require __DIR__ . '/../config/database.php';
$pdo = App\Database\Connection::pdo($db);

// ── Parse args ───────────────────────────────────────────────
$reportArg = 'all';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--report=')) {
        $reportArg = substr($arg, 9);
    }
}

// ── Output directory ─────────────────────────────────────────
$dateDir   = date('Y-m-d');
$outputDir = __DIR__ . '/../storage/reports/' . $dateDir;
if (!is_dir($outputDir)) {
    mkdir($outputDir, 0750, true);
}

$ts  = date('Y-m-d H:i:s');
$log = fn(string $msg) => print("[{$ts}] {$msg}" . PHP_EOL);

$log("Starting export (report={$reportArg}) → {$outputDir}");

// ── Helpers ───────────────────────────────────────────────────
function writeCsv(string $path, string $title, array $params, array $headers, array $rows): int
{
    $paramStr = empty($params)
        ? 'All records'
        : implode('; ', array_map(fn($k, $v) => "{$k}: {$v}", array_keys($params), $params));

    $fp = fopen($path, 'w');
    // UTF-8 BOM for Excel compatibility
    fwrite($fp, "\xEF\xBB\xBF");
    fputcsv($fp, [$title]);
    fputcsv($fp, ['Generated:', date('Y-m-d H:i:s') . ' UTC', 'Script:', 'bin/export-reports.php']);
    fputcsv($fp, ['Parameters:', $paramStr]);
    fputcsv($fp, []);
    fputcsv($fp, $headers);
    foreach ($rows as $row) {
        fputcsv($fp, $row);
    }
    fclose($fp);
    return count($rows);
}

$repo      = new App\Repositories\ReportingRepository($pdo);
$reconRepo = new App\Repositories\ReconciliationResultRepository($pdo);
$exported  = [];

// ── Date ranges ───────────────────────────────────────────────
$dateFrom12 = date('Y-m-d', strtotime('-12 months'));
$dateTo     = date('Y-m-d');
$dateFromYtd = date('Y-01-01');

// ── Turnover ──────────────────────────────────────────────────
if ($reportArg === 'all' || $reportArg === 'turnover') {

    // Details
    $data    = $repo->getTurnoverDetails($dateFrom12, $dateTo, '');
    $headers = ['Request ID', 'Type', 'First Name', 'Last Name', 'Badge #', 'Department', 'Title', 'Effective Date', 'Submitted By', 'Submitted At', 'Lead Days'];
    $rows    = array_map(fn($r) => [
        $r['request_id'], $r['request_type'], $r['first_name'], $r['last_name'],
        $r['badge_number'] ?? '', $r['department'] ?? '', $r['title'] ?? '',
        $r['start_or_effective_date'], $r['submitted_by'], $r['submitted_at'], $r['lead_days'] ?? '',
    ], $data);
    $path  = "{$outputDir}/turnover-details-{$dateDir}.csv";
    $count = writeCsv($path, 'Turnover Details Report', ['Period' => "Last 12 months ({$dateFrom12} to {$dateTo})"], $headers, $rows);
    $log("  turnover-details: {$count} rows → " . basename($path));
    $exported[] = $path;

    // By department
    $data    = $repo->getTurnoverByDepartment($dateFrom12, $dateTo);
    $headers = ['Department', 'New Hires', 'Rehires', 'Total Hires', 'Terminations', 'Transfers', 'Net Change', 'Turnover %'];
    $rows    = array_map(fn($r) => [
        $r['department'], $r['new_hires'], $r['rehires'], $r['hires'],
        $r['terminations'], $r['transfers'], $r['net_change'], $r['turnover_pct'] . '%',
    ], $data);
    $path  = "{$outputDir}/turnover-by-dept-{$dateDir}.csv";
    $count = writeCsv($path, 'Turnover by Department', ['Period' => "Last 12 months ({$dateFrom12} to {$dateTo})"], $headers, $rows);
    $log("  turnover-by-dept: {$count} rows → " . basename($path));
    $exported[] = $path;
}

// ── HR Compliance ─────────────────────────────────────────────
if ($reportArg === 'all' || $reportArg === 'compliance') {

    $data    = $repo->getOutOfComplianceRequests();
    $headers = ['Request ID', 'Type', 'Status', 'First Name', 'Last Name', 'Badge #', 'Department', 'Effective Date', 'IT Deadline', 'Hours Overdue', 'Flagged At'];
    $rows    = array_map(fn($r) => [
        $r['request_id'], $r['request_type'], $r['status'],
        $r['first_name'], $r['last_name'], $r['badge_number'] ?? '',
        $r['department'] ?? '', $r['start_or_effective_date'] ?? '', $r['it_action_due_at'] ?? '',
        round((float)$r['hours_overdue'], 1), $r['compliance_flagged_at'] ?? '',
    ], $data);
    $path  = "{$outputDir}/out-of-compliance-{$dateDir}.csv";
    $count = writeCsv($path, 'Out-of-Compliance Requests', [], $headers, $rows);
    $log("  out-of-compliance: {$count} rows → " . basename($path));
    $exported[] = $path;

    $data    = $repo->getPeopleWithoutJobCodes();
    $headers = ['First Name', 'Last Name', 'Badge #', 'Department', 'Status', 'Record Added'];
    $rows    = array_map(fn($r) => [
        $r['first_name'], $r['last_name'], $r['badge_number'],
        $r['department_name'] ?? '', $r['status'], $r['created_at'],
    ], $data);
    $path  = "{$outputDir}/no-job-codes-{$dateDir}.csv";
    $count = writeCsv($path, 'HR Compliance: No Job Codes', [], $headers, $rows);
    $log("  no-job-codes: {$count} rows → " . basename($path));
    $exported[] = $path;

    $data    = $repo->getPendingRequests();
    $headers = ['Request ID', 'Type', 'Status', 'First Name', 'Last Name', 'Badge #', 'Department', 'Effective Date', 'IT Due', 'Submitted By', 'Submitted At', 'Days Open'];
    $rows    = array_map(fn($r) => [
        $r['request_id'], $r['request_type'], $r['status'],
        $r['first_name'], $r['last_name'], $r['badge_number'] ?? '',
        $r['department'] ?? '', $r['start_or_effective_date'] ?? '', $r['it_action_due_at'] ?? '',
        $r['submitted_by'], $r['submitted_at'], $r['days_open'],
    ], $data);
    $path  = "{$outputDir}/pending-requests-{$dateDir}.csv";
    $count = writeCsv($path, 'Pending HR Requests', [], $headers, $rows);
    $log("  pending-requests: {$count} rows → " . basename($path));
    $exported[] = $path;
}

// ── Ghost Access ──────────────────────────────────────────────
if ($reportArg === 'all' || $reportArg === 'ghosts') {

    $data    = $repo->getGhostAccessReport([]);
    $headers = ['Source System', 'External ID', 'Connector Name', 'Connector Badge #', 'Issues', 'Email', 'Department', 'Last Scanned'];
    $rows    = array_map(function (array $r): array {
        $issues  = json_decode($r['issues']   ?? '[]', true) ?? [];
        $rawData = json_decode($r['raw_data'] ?? '{}', true) ?? [];
        return [
            $r['source_system'] ?? '', $r['external_id'] ?? '', $r['connector_name'] ?? '', $r['connector_badge'] ?? '',
            implode(', ', $issues),
            $rawData['email'] ?? $rawData['Email'] ?? $rawData['mail'] ?? '',
            $rawData['department'] ?? $rawData['Department'] ?? '',
            $r['matched_at'] ?? '',
        ];
    }, $data);
    $path  = "{$outputDir}/ghost-access-{$dateDir}.csv";
    $count = writeCsv($path, 'Ghost Access Report', [], $headers, $rows);
    $log("  ghost-access: {$count} rows → " . basename($path));
    $exported[] = $path;

    $data    = $repo->getGhostComplianceDetails([]);
    $headers = ['First Name', 'Last Name', 'Badge #', 'Termination Date', 'Days Overdue', 'Risk Level', 'Active Systems', 'System Count'];
    $rows    = array_map(fn($r) => [
        $r['first_name'], $r['last_name'], $r['badge_number'],
        $r['termination_date'] ?? '', $r['days_overdue'] ?? '', strtoupper($r['risk_level']),
        implode(', ', $r['active_systems'] ?? []), $r['system_count'],
    ], $data);
    $path  = "{$outputDir}/ghost-compliance-{$dateDir}.csv";
    $count = writeCsv($path, 'Ghost Compliance Report', [], $headers, $rows);
    $log("  ghost-compliance: {$count} rows → " . basename($path));
    $exported[] = $path;
}

// ── Audit Trail (last 30 days) ────────────────────────────────
if ($reportArg === 'all' || $reportArg === 'audit') {

    $auditFrom = date('Y-m-d', strtotime('-30 days'));
    $data      = $repo->getAuditTrail(['date_from' => $auditFrom, 'date_to' => $dateTo], 50000, 0);
    $headers   = ['Timestamp (UTC)', 'User', 'Action', 'Badge #', 'Summary', 'Details', 'IP Address'];
    $rows      = array_map(function (array $log): array {
        $decoded = json_decode($log['details'] ?? '{}', true) ?? [];
        $summary = $decoded['summary'] ?? '';
        unset($decoded['summary']);
        $detailStr = empty($decoded) ? '' : implode('; ', array_map(
            fn($k, $v) => is_array($v) ? "{$k}: " . json_encode($v) : "{$k}: {$v}",
            array_keys($decoded), $decoded
        ));
        return [
            $log['created_at'], $log['username'], $log['action'],
            $log['badge_number'] ?? '', $summary, $detailStr, $log['ip_address'] ?? '',
        ];
    }, $data);
    $path  = "{$outputDir}/audit-trail-30d-{$dateDir}.csv";
    $count = writeCsv($path, 'Audit Trail (Last 30 Days)', ['From' => $auditFrom, 'To' => $dateTo], $headers, $rows);
    $log("  audit-trail: {$count} rows → " . basename($path));
    $exported[] = $path;
}

// ── Summary ───────────────────────────────────────────────────
$ts = date('Y-m-d H:i:s');
$log("Export complete. " . count($exported) . " file(s) written to {$outputDir}");

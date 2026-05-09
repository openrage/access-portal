#!/usr/bin/env php
<?php

/**
 * Purge Transactional / Test Data
 *
 * Wipes operational and test data (HR requests, leave events, reconciliation
 * results, connector imports, audit logs, custom field values, people, etc.)
 * while preserving configuration (departments, job codes, systems, access
 * matrix, email rules, portal users, custom field definitions, connector
 * configurations).
 *
 * Use this to reset a pilot or pre-prod instance without re-running every
 * migration and reseeding configuration.
 *
 * Usage:
 *   php bin/purge-test-data.php [--dry-run] [--yes]
 *
 *   --dry-run   Report row counts that would be removed; do not delete.
 *   --yes       Skip the interactive confirmation prompt.
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

$db  = require __DIR__ . '/../config/database.php';
$pdo = App\Database\Connection::pdo($db);

$dryRun  = in_array('--dry-run', $argv, true);
$autoYes = in_array('--yes', $argv, true) || in_array('-y', $argv, true);

$ts  = fn() => date('Y-m-d H:i:s');
$log = fn(string $msg) => print('[' . $ts() . "] {$msg}" . PHP_EOL);

// Tables purged in dependency-safe order. TRUNCATE … CASCADE handles any
// stragglers, but we list explicitly so dry-run row counts are accurate
// and the operator sees exactly what is touched.
$purgeTables = [
    // HR request stack
    'hr_request_system_actions',
    'hr_request_actions',
    'hr_request_positions',
    'hr_request_jobcodes',
    'hr_request_systems',
    'hr_requests',

    // Leave management module
    'loa_system_actions',
    'loa_events',

    // Reconciliation + connector ingest
    'reconciliation_results',
    'connector_imports',
    'connector_runs',

    // Operational logs
    'audit_log',
    'hr_audit_log',
    'alert_events',
    'ad_sync_log',

    // People and their per-row data (custom field VALUES, not definitions)
    'people_custom_field_values',
    'person_job_codes',
    'people',

    // Connector-specific staging
    'ad_users',
];

// Tables explicitly preserved — shown to operator for transparency.
$keepTables = [
    'departments',
    'job_codes',
    'department_job_codes',
    'job_code_system',
    'systems',
    'connector_configurations',
    'connector_group_system',
    'people_custom_fields',
    'email_events',
    'email_event_recipients',
    'email_template_groups',
    'portal_users',
    'ad_group_role_mappings',
    'schema_migrations',
];

$log('═══════════════════════════════════════════════════════════');
$log(' Purge Transactional / Test Data');
$log('═══════════════════════════════════════════════════════════');
$log($dryRun ? 'Mode: DRY-RUN (no changes will be made)' : 'Mode: LIVE');

// ── Filter to tables that actually exist (module tables may be absent) ──
$existing = [];
$missing  = [];
$check    = $pdo->prepare(
    "SELECT 1 FROM information_schema.tables
      WHERE table_schema = current_schema() AND table_name = :t"
);
foreach ($purgeTables as $table) {
    $check->execute([':t' => $table]);
    if ($check->fetchColumn()) {
        $existing[] = $table;
    } else {
        $missing[] = $table;
    }
}

// ── Count rows for reporting ───────────────────────────────────
$counts = [];
$total  = 0;
foreach ($existing as $table) {
    $n = (int) $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
    $counts[$table] = $n;
    $total         += $n;
}

$log('');
$log('Tables to PURGE:');
foreach ($existing as $table) {
    $log(sprintf('  %-32s %10d row(s)', $table, $counts[$table]));
}
if (!empty($missing)) {
    $log('');
    $log('Tables not present in this database (skipped):');
    foreach ($missing as $table) {
        $log("  {$table}");
    }
}

$log('');
$log('Tables PRESERVED (configuration):');
foreach ($keepTables as $table) {
    $log("  {$table}");
}

$log('');
$log("Total rows to delete: {$total}");

if ($total === 0) {
    $log('Nothing to do. Exiting.');
    exit(0);
}

if ($dryRun) {
    $log('');
    $log('Dry-run complete. No changes made.');
    exit(0);
}

// ── Confirmation ────────────────────────────────────────────────
if (!$autoYes) {
    echo PHP_EOL;
    echo "This will permanently delete {$total} row(s) across " . count($existing) . " table(s)." . PHP_EOL;
    echo "Type 'PURGE' (uppercase) to confirm, anything else to abort: ";
    $answer = trim((string) fgets(STDIN));
    if ($answer !== 'PURGE') {
        $log('Aborted by operator.');
        exit(1);
    }
}

// ── Execute ────────────────────────────────────────────────────
$log('');
$log('Beginning purge…');

try {
    $pdo->beginTransaction();

    // RESTART IDENTITY resets sequences so re-imports start at 1.
    // CASCADE protects against any FK we did not list (e.g. future module tables).
    $tableList = implode(', ', $existing);
    $sql       = "TRUNCATE TABLE {$tableList} RESTART IDENTITY CASCADE";
    $log("  SQL: {$sql}");
    $pdo->exec($sql);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $log('FAILED: ' . $e->getMessage());
    throw $e;
}

// ── Verify ─────────────────────────────────────────────────────
$log('');
$log('Verifying…');
$remaining = 0;
foreach ($existing as $table) {
    $n          = (int) $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
    $remaining += $n;
    if ($n !== 0) {
        $log(sprintf('  WARNING: %s still has %d row(s)', $table, $n));
    }
}

if ($remaining === 0) {
    $log('All purged tables are empty.');
}

$log('');
$log("Purge complete. Removed {$total} row(s) across " . count($existing) . ' table(s).');

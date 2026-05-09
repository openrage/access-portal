#!/usr/bin/env php
<?php

/**
 * One-time cleanup: end-date duplicate active person_job_codes rows.
 *
 * A pre-fix transfer flow could create multiple active (end_date IS NULL)
 * rows for the same (person_id, job_code_id) — surfacing as
 * "Bartender, Bartender" on the People page. The repository fix prevents
 * new duplicates, but pre-existing rows need a one-shot heal.
 *
 * For each (person_id, job_code_id) pair with >1 active row, this keeps
 * the row with the EARLIEST start_date and end-dates the rest with
 * CURRENT_DATE. The job-code history is preserved (we don't delete);
 * the rows just stop counting as "currently held".
 *
 * Idempotent: re-running finds zero duplicates and exits cleanly.
 *
 * Usage:
 *   php bin/cleanup-duplicate-jobcodes.php [--dry-run] [--yes]
 *
 *   --dry-run   Report what would change; do not write.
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

$log('═══════════════════════════════════════════════════════════');
$log(' Duplicate Active Job-Code Cleanup');
$log('═══════════════════════════════════════════════════════════');
$log($dryRun ? 'Mode: DRY-RUN (no changes will be made)' : 'Mode: LIVE');

// ── Preview: every (person, job_code) pair with multiple active rows ──
$preview = $pdo->query(
    "WITH duplicates AS (
        SELECT person_id, job_code_id,
               COUNT(*)         AS active_rows,
               MIN(start_date)  AS keep_start_date
          FROM person_job_codes
         WHERE end_date IS NULL
         GROUP BY person_id, job_code_id
        HAVING COUNT(*) > 1
    )
    SELECT d.person_id, d.job_code_id,
           d.active_rows, d.keep_start_date,
           p.first_name, p.last_name, p.badge_number, p.status,
           jc.job_code, jc.description
      FROM duplicates d
      JOIN people    p  ON p.person_id     = d.person_id
      JOIN job_codes jc ON jc.job_code_id  = d.job_code_id
     ORDER BY p.last_name, p.first_name, jc.job_code"
)->fetchAll(PDO::FETCH_ASSOC);

if (empty($preview)) {
    $log('');
    $log('No duplicate active job-code assignments found. Nothing to do.');
    exit(0);
}

$rowsToEnd = 0;
foreach ($preview as $r) {
    $rowsToEnd += ((int) $r['active_rows'] - 1);
}

$log('');
$log(sprintf(
    'Found %d duplicate (person, job_code) pair%s — %d row%s will be end-dated:',
    count($preview),
    count($preview) === 1 ? '' : 's',
    $rowsToEnd,
    $rowsToEnd === 1 ? '' : 's'
));
$log('');
$log(sprintf('  %-9s  %-26s  %-10s  %-10s  %-26s  %-12s  %s',
    'Badge', 'Name', 'Status', 'JobCode', 'Description', 'Keep start', 'Active'));
$log('  ' . str_repeat('─', 110));

foreach ($preview as $r) {
    $name = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
    $log(sprintf(
        '  %-9s  %-26s  %-10s  %-10s  %-26s  %-12s  %d',
        substr((string)($r['badge_number'] ?? ''), 0, 9),
        substr($name, 0, 26),
        substr((string)($r['status']       ?? ''), 0, 10),
        substr((string) $r['job_code'], 0, 10),
        substr((string)($r['description']  ?? ''), 0, 26),
        (string) $r['keep_start_date'],
        (int)    $r['active_rows']
    ));
}

if ($dryRun) {
    $log('');
    $log('Dry-run complete. No changes made.');
    exit(0);
}

// ── Confirmation ──────────────────────────────────────────────
if (!$autoYes) {
    echo PHP_EOL;
    echo "About to end-date {$rowsToEnd} duplicate row(s) with end_date = CURRENT_DATE." . PHP_EOL;
    echo "Type 'CLEANUP' (uppercase) to confirm, anything else to abort: ";
    $answer = trim((string) fgets(STDIN));
    if ($answer !== 'CLEANUP') {
        $log('Aborted by operator.');
        exit(1);
    }
}

// ── Execute ───────────────────────────────────────────────────
$log('');
$log('Cleaning up…');

try {
    $pdo->beginTransaction();

    // End every active row that has at least one OLDER active sibling for
    // the same (person_id, job_code_id). The earliest-start_date row in
    // each duplicate group has no older sibling and therefore survives.
    // The PK (person_id, job_code_id, start_date) guarantees no two rows
    // share the same start_date, so no tiebreak is needed.
    $stmt = $pdo->prepare(
        "UPDATE person_job_codes pjc
            SET end_date = CURRENT_DATE
          WHERE pjc.end_date IS NULL
            AND EXISTS (
                SELECT 1 FROM person_job_codes older
                 WHERE older.person_id   = pjc.person_id
                   AND older.job_code_id = pjc.job_code_id
                   AND older.end_date    IS NULL
                   AND older.start_date  < pjc.start_date
            )"
    );
    $stmt->execute();
    $endedCount = $stmt->rowCount();

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $log('FAILED: ' . $e->getMessage());
    throw $e;
}

// ── Verify ────────────────────────────────────────────────────
$remaining = (int) $pdo->query(
    "SELECT COUNT(*) FROM (
        SELECT 1 FROM person_job_codes
         WHERE end_date IS NULL
         GROUP BY person_id, job_code_id
        HAVING COUNT(*) > 1
    ) x"
)->fetchColumn();

$log('');
$log('Summary:');
$log(sprintf('  Pairs healed:      %d', count($preview)));
$log(sprintf('  Rows end-dated:    %d', $endedCount));
$log(sprintf('  Pairs remaining:   %d', $remaining));

if ($remaining > 0) {
    $log('');
    $log("WARNING: {$remaining} duplicate pair(s) still remain — re-run --dry-run to investigate.");
    exit(1);
}

$log('');
$log('All (person, job_code) pairs now have exactly one active row.');

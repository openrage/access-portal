#!/usr/bin/env php
<?php

/**
 * Job Codes + Departments Import
 *
 * Bulk imports departments and their job codes from a simple CSV. Both
 * lookups are auto-created if missing, and the department↔job-code link
 * is recorded in department_job_codes.
 *
 * Expected CSV header (case-insensitive, order-independent):
 *   department, job_code, description
 *
 *   - department:  required. Created if not present.
 *   - job_code:    required. Created if not present.
 *   - description: optional. Updated when supplied; leave blank to keep existing.
 *
 * The same job_code may appear under multiple departments — each unique
 * (department, job_code) row produces one link.
 *
 * Usage:
 *   php bin/import-job-codes.php --file=/path/to/jobcodes.csv [--dry-run] [--yes]
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

$db  = require __DIR__ . '/../config/database.php';
$pdo = App\Database\Connection::pdo($db);

// ── Parse args ────────────────────────────────────────────────
$file    = null;
$dryRun  = false;
$autoYes = false;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--file=')) {
        $file = substr($arg, 7);
    } elseif ($arg === '--dry-run') {
        $dryRun = true;
    } elseif ($arg === '--yes' || $arg === '-y') {
        $autoYes = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Usage: php bin/import-job-codes.php --file=PATH [--dry-run] [--yes]" . PHP_EOL;
        exit(0);
    }
}

$ts  = fn() => date('Y-m-d H:i:s');
$log = fn(string $msg) => print('[' . $ts() . "] {$msg}" . PHP_EOL);

if ($file === null || $file === '') {
    $log('ERROR: --file=PATH is required.');
    exit(2);
}
if (!is_readable($file)) {
    $log("ERROR: cannot read file: {$file}");
    exit(2);
}

// ── Parse CSV ─────────────────────────────────────────────────
$fp = fopen($file, 'r');
if ($fp === false) {
    $log("ERROR: failed to open {$file}");
    exit(2);
}

$rawHeader = fgetcsv($fp);
if ($rawHeader === false) {
    $log('ERROR: CSV is empty.');
    fclose($fp);
    exit(2);
}
if (isset($rawHeader[0])) {
    $rawHeader[0] = preg_replace('/^\xEF\xBB\xBF/', '', $rawHeader[0]);
}

$headerMap = [];
foreach ($rawHeader as $idx => $cell) {
    $key = strtolower(trim((string) $cell));
    $key = preg_replace('/[\s\-]+/', '_', $key);
    if ($key !== '') {
        $headerMap[$key] = $idx;
    }
}

foreach (['department', 'job_code'] as $required) {
    if (!array_key_exists($required, $headerMap)) {
        $log("ERROR: missing required column: {$required}");
        $log('Found columns: ' . implode(', ', array_keys($headerMap)));
        fclose($fp);
        exit(2);
    }
}

$col = function (array $row, string $name) use ($headerMap): ?string {
    $idx = $headerMap[$name] ?? null;
    if ($idx === null || !array_key_exists($idx, $row)) {
        return null;
    }
    $v = $row[$idx];
    return $v === null ? null : trim((string) $v);
};

$rows     = [];
$warnings = [];
$lineNo   = 1;
while (($row = fgetcsv($fp)) !== false) {
    $lineNo++;
    if (count($row) === 1 && trim((string) $row[0]) === '') {
        continue;
    }
    $dept = $col($row, 'department');
    $code = $col($row, 'job_code');
    $desc = $col($row, 'description');

    if ($dept === null || $dept === '' || $code === null || $code === '') {
        $warnings[] = "line {$lineNo}: missing department or job_code, skipped";
        continue;
    }

    $rows[] = [
        'line'        => $lineNo,
        'department'  => $dept,
        'job_code'    => $code,
        'description' => $desc,
    ];
}
fclose($fp);

$log('═══════════════════════════════════════════════════════════');
$log(' Job Codes + Departments Import');
$log('═══════════════════════════════════════════════════════════');
$log('File:   ' . $file);
$log('Mode:   ' . ($dryRun ? 'DRY-RUN' : 'LIVE'));
$log('Rows:   ' . count($rows) . ' valid');
if (!empty($warnings)) {
    $log('Warnings (' . count($warnings) . '):');
    foreach (array_slice($warnings, 0, 25) as $w) {
        $log('  ' . $w);
    }
    if (count($warnings) > 25) {
        $log('  … (' . (count($warnings) - 25) . ' more)');
    }
}

if (empty($rows)) {
    $log('No valid rows to import. Exiting.');
    exit(0);
}

// ── Confirmation ──────────────────────────────────────────────
if (!$dryRun && !$autoYes) {
    echo PHP_EOL;
    echo 'About to upsert ' . count($rows) . ' department/job-code link(s). Proceed? [y/N]: ';
    $answer = strtolower(trim((string) fgets(STDIN)));
    if ($answer !== 'y' && $answer !== 'yes') {
        $log('Aborted by operator.');
        exit(1);
    }
}

// ── Pre-load caches ───────────────────────────────────────────
$deptCache = [];
foreach ($pdo->query("SELECT department_id, department_name FROM departments")->fetchAll() as $d) {
    $deptCache[strtolower($d['department_name'])] = (int) $d['department_id'];
}

$codeCache = [];
foreach ($pdo->query("SELECT job_code_id, job_code, description FROM job_codes")->fetchAll() as $c) {
    $codeCache[strtolower($c['job_code'])] = [
        'id'          => (int) $c['job_code_id'],
        'description' => (string) ($c['description'] ?? ''),
    ];
}

$stats = [
    'depts_created' => 0,
    'codes_created' => 0,
    'codes_updated' => 0,
    'links_created' => 0,
    'links_existed' => 0,
    'errors'        => 0,
];

if (!$dryRun) {
    $pdo->beginTransaction();
}

try {
    $insertDept = $pdo->prepare(
        "INSERT INTO departments (department_name) VALUES (:n)
         ON CONFLICT (department_name) DO UPDATE SET department_name = EXCLUDED.department_name
         RETURNING department_id"
    );
    $insertCode = $pdo->prepare(
        "INSERT INTO job_codes (job_code, description) VALUES (:c, :d)
         ON CONFLICT (job_code) DO UPDATE SET description = EXCLUDED.description
         RETURNING job_code_id"
    );
    $updateCodeDesc = $pdo->prepare(
        "UPDATE job_codes SET description = :d WHERE job_code_id = :id"
    );
    $insertLink = $pdo->prepare(
        "INSERT INTO department_job_codes (department_id, job_code_id)
         VALUES (:dept, :code)
         ON CONFLICT DO NOTHING"
    );

    foreach ($rows as $r) {
        $deptKey = strtolower($r['department']);
        $codeKey = strtolower($r['job_code']);

        // Department
        if (!isset($deptCache[$deptKey])) {
            if ($dryRun) {
                $log("  [dry] create department: {$r['department']}");
                $deptCache[$deptKey] = -1;
            } else {
                $insertDept->execute([':n' => $r['department']]);
                $deptCache[$deptKey] = (int) $insertDept->fetchColumn();
                $stats['depts_created']++;
                $log("  created department: {$r['department']} (id={$deptCache[$deptKey]})");
            }
        }
        $deptId = $deptCache[$deptKey];

        // Job code
        if (!isset($codeCache[$codeKey])) {
            if ($dryRun) {
                $log("  [dry] create job_code: {$r['job_code']} ({$r['description']})");
                $codeCache[$codeKey] = ['id' => -1, 'description' => (string) $r['description']];
            } else {
                $insertCode->execute([
                    ':c' => $r['job_code'],
                    ':d' => $r['description'] ?? '',
                ]);
                $codeCache[$codeKey] = [
                    'id'          => (int) $insertCode->fetchColumn(),
                    'description' => (string) ($r['description'] ?? ''),
                ];
                $stats['codes_created']++;
                $log("  created job_code: {$r['job_code']} (id={$codeCache[$codeKey]['id']})");
            }
        } elseif ($r['description'] !== null && $r['description'] !== ''
                  && $r['description'] !== $codeCache[$codeKey]['description']) {
            if ($dryRun) {
                $log("  [dry] update description for {$r['job_code']}: '{$r['description']}'");
            } else {
                $updateCodeDesc->execute([
                    ':d'  => $r['description'],
                    ':id' => $codeCache[$codeKey]['id'],
                ]);
                $codeCache[$codeKey]['description'] = $r['description'];
                $stats['codes_updated']++;
            }
        }
        $codeId = $codeCache[$codeKey]['id'];

        // Link
        if ($dryRun) {
            $log("  [dry] link: {$r['department']} ↔ {$r['job_code']}");
            $stats['links_created']++;
        } else {
            $insertLink->execute([':dept' => $deptId, ':code' => $codeId]);
            if ($insertLink->rowCount() > 0) {
                $stats['links_created']++;
            } else {
                $stats['links_existed']++;
            }
        }
    }

    if (!$dryRun) {
        $pdo->commit();
    }
} catch (Throwable $e) {
    if (!$dryRun && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $stats['errors']++;
    $log('Import FAILED — transaction rolled back.');
    throw $e;
}

$log('');
$log('Summary:');
$log(sprintf('  Departments created:  %d', $stats['depts_created']));
$log(sprintf('  Job codes created:    %d', $stats['codes_created']));
$log(sprintf('  Job codes updated:    %d (description)', $stats['codes_updated']));
$log(sprintf('  Links created:        %d', $stats['links_created']));
$log(sprintf('  Links already linked: %d', $stats['links_existed']));
$log(sprintf('  Errors:               %d', $stats['errors']));
$log('');
$log($dryRun ? 'Dry-run complete. No changes made.' : 'Import complete.');

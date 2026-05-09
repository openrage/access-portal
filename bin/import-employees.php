#!/usr/bin/env php
<?php

/**
 * Employee Roster Import (HR source-of-truth)
 *
 * Bulk imports employees (active + terminated) from a CSV exported by HR.
 * Treats the CSV as authoritative: rows are upserted by badge_number first,
 * then by employee_number as a fallback. Departments and job codes
 * referenced by the CSV are auto-created if missing.
 *
 * Master HR exports often contain MULTIPLE rows per employee — one per
 * historical hire/transfer/termination/rehire event. The importer groups
 * by badge_number (falling back to employee_number) and:
 *   1. Picks the most-recent row in the group as canonical and writes it
 *      to the people table (status, name, primary department, etc.).
 *   2. Replays EVERY row in the group as a person_job_codes history
 *      entry: start_date = hire_date, end_date = term_date (NULL when
 *      the row was still active).
 * "Most recent" = active rows (term_date empty) win over terminated; ties
 * break on hire_date / term_date / CSV line order.
 *
 * Multi-value columns (department, departments, job_codes) accept a
 * comma-separated list. The first listed department is set as the
 * employee's primary (people.department_id); the full deduped list is
 * stored on the "departments" custom field for reference.
 *
 * Expected CSV header (case-insensitive, order-independent):
 *   employee_number, last_name, first_name, job_title, department,
 *   badge_number, hire_date, prox_card, license_level, status, term_date,
 *   job_codes, departments
 *
 * Required: employee_number OR badge_number, last_name, first_name,
 * department, status, job_codes. job_title and departments are optional —
 * if absent in the header they're simply skipped.
 *
 * Extended attributes (employee_number, job_title, hire_date,
 * license_level, term_date, departments) are written to the people
 * custom-fields system; field definitions are auto-created on first run.
 *
 * Status values supported (case-insensitive):
 *   active                → people.status = 'active'
 *   active - rehire       → people.status = 'active'
 *   voluntary             → people.status = 'terminated'
 *   involuntary           → people.status = 'terminated'
 *   released              → people.status = 'terminated'
 *   resigned              → people.status = 'terminated'
 * Any non-empty term_date forces status to 'terminated' regardless of the
 * status column.
 *
 * License level: integer 1, 2, or 3 (other values are stored as-is and
 * logged as a warning).
 *
 * Usage:
 *   php bin/import-employees.php --file=/path/to/roster.csv [--dry-run] [--yes]
 *
 *   --file=PATH   CSV file to import (required).
 *   --dry-run     Parse, validate, and report; make no changes.
 *   --yes         Skip the interactive confirmation prompt.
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
        echo "Usage: php bin/import-employees.php --file=PATH [--dry-run] [--yes]" . PHP_EOL;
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

// ── Required columns and the custom fields they back ──────────
// Maps CSV header (canonical) → custom field definition for any column we
// store outside the people table. people-table columns are handled inline.
// Array key is the row attribute (and matches the CSV column where
// possible). 'name' is the DB field_name written to people_custom_fields —
// override it when the CSV header should land on a differently-named field.
$customFieldDefs = [
    'employee_number' => ['name' => 'number',          'label' => 'Number',           'type' => 'text',   'sort' => 10, 'show' => true],
    'job_title'       => ['name' => 'job_title',       'label' => 'Job Title',        'type' => 'text',   'sort' => 20, 'show' => true],
    'hire_date'       => ['name' => 'hire_date',       'label' => 'Hire Date',        'type' => 'date',   'sort' => 30, 'show' => false],
    'license_level'   => ['name' => 'license',         'label' => 'License',          'type' => 'number', 'sort' => 40, 'show' => true],
    'term_date'       => ['name' => 'term_date',       'label' => 'Termination Date', 'type' => 'date',   'sort' => 50, 'show' => false],
    'departments'     => ['name' => 'all_departments',     'label' => 'All Departments',  'type' => 'text',   'sort' => 60, 'show' => true],
];

// Required headers — import aborts if any are missing.
$expectedHeaders = [
    'employee_number',
    'last_name',
    'first_name',
    'job_codes',
    'department',
    'badge_number',
    'hire_date',
    'prox_card',
    'license_level',
    'status',
    'term_date',
];

// Optional headers — read if present, otherwise ignored. Lets HR add
// columns over time without breaking existing rosters.
$optionalHeaders = ['job_title', 'departments'];

// ── Helpers ────────────────────────────────────────────────────
$normalizeStatus = function (string $raw, ?string $termDate): string {
    $s = strtolower(trim($raw));
    $hasTerm = $termDate !== null && trim($termDate) !== '';
    if ($hasTerm) {
        return 'terminated';
    }
    return match ($s) {
        '', 'active', 'active - rehire', 'rehire' => 'active',
        'voluntary', 'involuntary', 'released', 'resigned', 'terminated' => 'terminated',
        default => 'active', // unknown → assume active, warn at row level
    };
};

$normalizeDate = function (?string $raw): ?string {
    if ($raw === null) {
        return null;
    }
    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }
    // Accept common formats: YYYY-MM-DD, M/D/YYYY, MM/DD/YYYY, etc.
    $ts = strtotime($raw);
    return $ts !== false ? date('Y-m-d', $ts) : null;
};

// ── Open and parse CSV ────────────────────────────────────────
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

// Strip UTF-8 BOM from first header cell if present.
if (isset($rawHeader[0])) {
    $rawHeader[0] = preg_replace('/^\xEF\xBB\xBF/', '', $rawHeader[0]);
}

$headerMap = [];
foreach ($rawHeader as $idx => $cell) {
    $key = strtolower(trim((string) $cell));
    // Tolerate spaces/dashes in headers ("Employee Number", "Prox-Card")
    $key = preg_replace('/[\s\-]+/', '_', $key);
    if ($key !== '') {
        $headerMap[$key] = $idx;
    }
}

$missingHeaders = [];
foreach ($expectedHeaders as $h) {
    if (!array_key_exists($h, $headerMap)) {
        $missingHeaders[] = $h;
    }
}
if (!empty($missingHeaders)) {
    $log('ERROR: missing required column(s): ' . implode(', ', $missingHeaders));
    $log('Found columns: ' . implode(', ', array_keys($headerMap)));
    fclose($fp);
    exit(2);
}

$col = function (array $row, string $name) use ($headerMap): ?string {
    $idx = $headerMap[$name] ?? null;
    if ($idx === null || !array_key_exists($idx, $row)) {
        return null;
    }
    $v = $row[$idx];
    return $v === null ? null : trim((string) $v);
};

// Split a comma-separated cell, trim, drop empties, dedup case-insensitively
// while preserving the first occurrence's casing/order.
$splitMulti = function (?string $raw): array {
    if ($raw === null || $raw === '') {
        return [];
    }
    $out = [];
    foreach (explode(',', $raw) as $part) {
        $v = trim($part);
        if ($v === '') {
            continue;
        }
        $key = strtolower($v);
        if (!isset($out[$key])) {
            $out[$key] = $v;
        }
    }
    return array_values($out);
};

// ── Pass 1: load all rows into memory, validate ───────────────
$rows = [];
$lineNo = 1; // header is line 1
$warnings = [];

while (($row = fgetcsv($fp)) !== false) {
    $lineNo++;
    // Skip blank lines
    if (count($row) === 1 && trim((string) $row[0]) === '') {
        continue;
    }

    $badge       = $col($row, 'badge_number');
    $empNo       = $col($row, 'employee_number');
    $first       = $col($row, 'first_name') ?? '';
    $last        = $col($row, 'last_name') ?? '';
    $deptRaw     = $col($row, 'department');
    $deptsRaw    = $col($row, 'departments');
    $jobTitle    = $col($row, 'job_title');
    $jobCodeRaw  = $col($row, 'job_codes');
    $hire        = $normalizeDate($col($row, 'hire_date'));
    $prox        = $col($row, 'prox_card');
    $lvlRaw      = $col($row, 'license_level');
    $statusR     = $col($row, 'status') ?? '';
    $term        = $normalizeDate($col($row, 'term_date'));

    $jobCodes = $splitMulti($jobCodeRaw);

    // Departments: combine `department` + `departments` columns into a single
    // ordered, deduped list. The first item is the employee's primary; the
    // remainder are stored on the "departments" custom field for reference.
    $departments = [];
    foreach (array_merge($splitMulti($deptRaw), $splitMulti($deptsRaw)) as $d) {
        $key = strtolower($d);
        if (!isset($departments[$key])) {
            $departments[$key] = $d;
        }
    }
    $departments = array_values($departments);

    if (($badge === null || $badge === '') && ($empNo === null || $empNo === '')) {
        $warnings[] = "line {$lineNo}: missing both badge_number and employee_number, skipped";
        continue;
    }
    if ($first === '' || $last === '') {
        $warnings[] = "line {$lineNo}: missing first_name or last_name, skipped";
        continue;
    }

    $licenseLevel = null;
    if ($lvlRaw !== null && $lvlRaw !== '') {
        if (in_array($lvlRaw, ['1', '2', '3'], true)) {
            $licenseLevel = $lvlRaw;
        } else {
            $warnings[] = "line {$lineNo}: license_level '{$lvlRaw}' is not 1/2/3; storing raw value";
            $licenseLevel = $lvlRaw;
        }
    }

    $status = $normalizeStatus($statusR, $term);
    if ($statusR !== '' && !in_array(strtolower($statusR), [
        'active',
        'active - rehire',
        'rehire',
        'voluntary',
        'involuntary',
        'released',
        'resigned',
        'terminated',
    ], true)) {
        $warnings[] = "line {$lineNo}: unknown status '{$statusR}', defaulted to '{$status}'";
    }

    $rows[] = [
        'line'            => $lineNo,
        'badge_number'    => ($badge !== null && $badge !== '') ? $badge : null,
        'employee_number' => ($empNo !== null && $empNo !== '') ? $empNo : null,
        'first_name'      => $first,
        'last_name'       => $last,
        'departments'     => $departments,
        'job_title'       => ($jobTitle !== null && $jobTitle !== '') ? $jobTitle : null,
        'job_codes'       => $jobCodes,
        'hire_date'       => $hire,
        'prox_card'       => ($prox !== null && $prox !== '') ? $prox : null,
        'license_level'   => $licenseLevel,
        'status'          => $status,
        'term_date'       => $term,
    ];
}
fclose($fp);

$log('═══════════════════════════════════════════════════════════');
$log(' Employee Roster Import');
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
    echo 'About to upsert ' . count($rows) . ' employee(s) into people. Proceed? [y/N]: ';
    $answer = strtolower(trim((string) fgets(STDIN)));
    if ($answer !== 'y' && $answer !== 'yes') {
        $log('Aborted by operator.');
        exit(1);
    }
}

// ── Ensure custom field definitions exist ─────────────────────
// Done outside the row transaction so re-runs are idempotent and the
// definitions are visible in the admin UI immediately on first import.
$customFieldIds = [];
foreach ($customFieldDefs as $key => $def) {
    $fieldName = $def['name'];
    $stmt = $pdo->prepare("SELECT field_id FROM people_custom_fields WHERE field_name = :n");
    $stmt->execute([':n' => $fieldName]);
    $existing = $stmt->fetchColumn();
    if ($existing !== false) {
        $customFieldIds[$key] = (int) $existing;
        continue;
    }
    if ($dryRun) {
        $log("  would create custom field: {$fieldName} ({$def['label']})");
        $customFieldIds[$key] = -1; // placeholder so we still log writes
        continue;
    }
    $ins = $pdo->prepare(
        "INSERT INTO people_custom_fields
            (field_label, field_name, field_type, sort_order, show_in_list, active)
         VALUES (:label, :name, :type, :sort, :show, TRUE)
         RETURNING field_id"
    );
    $ins->execute([
        ':label' => $def['label'],
        ':name'  => $fieldName,
        ':type'  => $def['type'],
        ':sort'  => $def['sort'],
        ':show'  => $def['show'] ? 'true' : 'false',
    ]);
    $customFieldIds[$key] = (int) $ins->fetchColumn();
    $log("  created custom field: {$fieldName} (id={$customFieldIds[$key]})");
}

// ── Department cache ──────────────────────────────────────────
$deptCache = [];
$loadDept  = $pdo->query("SELECT department_id, department_name FROM departments");
foreach ($loadDept->fetchAll() as $d) {
    $deptCache[strtolower($d['department_name'])] = (int) $d['department_id'];
}

$resolveDept = function (?string $name) use (&$deptCache, $pdo, $dryRun, $log): ?int {
    if ($name === null || $name === '') {
        return null;
    }
    $key = strtolower($name);
    if (isset($deptCache[$key])) {
        return $deptCache[$key];
    }
    if ($dryRun) {
        $log("  would create department: {$name}");
        $deptCache[$key] = -1;
        return null;
    }
    $stmt = $pdo->prepare(
        "INSERT INTO departments (department_name) VALUES (:n)
         ON CONFLICT (department_name) DO UPDATE SET department_name = EXCLUDED.department_name
         RETURNING department_id"
    );
    $stmt->execute([':n' => $name]);
    $id = (int) $stmt->fetchColumn();
    $deptCache[$key] = $id;
    $log("  created department: {$name} (id={$id})");
    return $id;
};

// ── Job code cache ────────────────────────────────────────────
$jobCodeCache = [];
foreach ($pdo->query("SELECT job_code_id, job_code FROM job_codes")->fetchAll() as $j) {
    $jobCodeCache[strtolower($j['job_code'])] = (int) $j['job_code_id'];
}

$jobCodesCreated = 0;
$resolveJobCode  = function (string $code) use (&$jobCodeCache, &$jobCodesCreated, $pdo, $dryRun, $log): ?int {
    $key = strtolower($code);
    if (isset($jobCodeCache[$key])) {
        return $jobCodeCache[$key];
    }
    if ($dryRun) {
        $log("  would create job_code: {$code}");
        $jobCodeCache[$key] = -1;
        return null;
    }
    $stmt = $pdo->prepare(
        "INSERT INTO job_codes (job_code) VALUES (:c)
         ON CONFLICT (job_code) DO UPDATE SET job_code = EXCLUDED.job_code
         RETURNING job_code_id"
    );
    $stmt->execute([':c' => $code]);
    $id = (int) $stmt->fetchColumn();
    $jobCodeCache[$key] = $id;
    $jobCodesCreated++;
    $log("  created job_code: {$code} (id={$id})");
    return $id;
};

// ── Pre-built statements (live mode) ──────────────────────────
$findByBadge = $pdo->prepare("SELECT person_id, status FROM people WHERE badge_number = :b");
$findByEmpNo = $pdo->prepare(
    "SELECT v.person_id, p.status, p.badge_number
       FROM people_custom_field_values v
       JOIN people p ON p.person_id = v.person_id
      WHERE v.field_id = :fid AND v.field_value = :v
      LIMIT 1"
);

$insertPerson = $pdo->prepare(
    "INSERT INTO people
        (badge_number, first_name, last_name, prox_card_number, status, department_id)
     VALUES (:badge, :first, :last, :prox, :status::person_status, :dept)
     RETURNING person_id"
);

$updatePerson = $pdo->prepare(
    "UPDATE people SET
        badge_number     = COALESCE(:badge, badge_number),
        first_name       = :first,
        last_name        = :last,
        prox_card_number = :prox,
        status           = :status::person_status,
        department_id    = :dept,
        updated_at       = now()
      WHERE person_id = :pid"
);

$upsertCustom = $pdo->prepare(
    "INSERT INTO people_custom_field_values (person_id, field_id, field_value, updated_at)
     VALUES (:pid, :fid, :val, now())
     ON CONFLICT (person_id, field_id)
     DO UPDATE SET field_value = EXCLUDED.field_value, updated_at = now()"
);

// person_job_codes upsert. PK is (person_id, job_code_id, start_date), so
// replaying the same (badge, code, hire_date) tuple is idempotent. The
// end_date is refreshed on every conflict to reflect the most recent CSV
// state for that historical period.
$upsertPjc = $pdo->prepare(
    "INSERT INTO person_job_codes (person_id, job_code_id, start_date, end_date)
     VALUES (:pid, :jid, :start, :end)
     ON CONFLICT (person_id, job_code_id, start_date)
     DO UPDATE SET end_date = EXCLUDED.end_date"
);

// Safety net for terminated canonicals: close any assignment still left
// open after history replay. Without this a stale prior-import row could
// keep someone "active" in person_job_codes after they're terminated.
$endAllOpen = $pdo->prepare(
    "UPDATE person_job_codes
        SET end_date = :eff
      WHERE person_id = :pid
        AND end_date IS NULL"
);

// ── Group rows by badge ───────────────────────────────────────
// HR rosters can include the same badge multiple times — one row per
// historical hire/transfer/termination/rehire. Group all rows for a badge
// together; the most-recent row drives the people table, every row drives
// person_job_codes history.
$groups = [];
foreach ($rows as $r) {
    $key = $r['badge_number'] !== null
        ? 'badge:' . $r['badge_number']
        : 'emp:' . ($r['employee_number'] ?? ('line' . $r['line']));
    $groups[$key][] = $r;
}

// Recency: terminated rows first, active rows last; ties broken by date
// then CSV line. After sort, end($group) is the canonical row.
$recency = function (array $a, array $b): int {
    $aActive = $a['term_date'] === null || $a['term_date'] === '';
    $bActive = $b['term_date'] === null || $b['term_date'] === '';
    if ($aActive !== $bActive) {
        return $aActive ? 1 : -1;
    }
    $aDate = $a['term_date'] ?? $a['hire_date'] ?? '';
    $bDate = $b['term_date'] ?? $b['hire_date'] ?? '';
    if ($aDate !== $bDate) {
        return strcmp((string) $aDate, (string) $bDate);
    }
    return $a['line'] <=> $b['line'];
};
foreach ($groups as &$g) {
    usort($g, $recency);
}
unset($g);

$log('Badges: ' . count($groups) . ' (history rows: ' . count($rows) . ')');

// ── Main import loop ──────────────────────────────────────────
$stats = [
    'inserted'         => 0,
    'updated'          => 0,
    'reactivated'      => 0,
    'terminated'       => 0,
    'skipped'          => 0,
    'depts_created'    => 0,
    'jobcodes_created' => 0,
    'history_rows'     => 0,
    'jobcode_links'    => 0,
    'errors'           => 0,
];
$preDeptCount = (int) $pdo->query("SELECT COUNT(*) FROM departments")->fetchColumn();

if (!$dryRun) {
    $pdo->beginTransaction();
}

try {
    foreach ($groups as $groupKey => $groupRows) {
        $canonical = end($groupRows);
        reset($groupRows);

        // Canonical departments: first becomes primary FK; full list is
        // written to the "departments" custom field for queryability.
        $resolvedDeptIds = [];
        foreach ($canonical['departments'] as $name) {
            $id = $resolveDept($name);
            if ($id !== null && $id > 0) {
                $resolvedDeptIds[] = $id;
            } elseif (!$dryRun) {
                $log("  WARN line {$canonical['line']}: failed to resolve department '{$name}'");
            }
        }
        $deptId = $resolvedDeptIds[0] ?? null;

        // Pre-resolve every job code referenced anywhere in the group so the
        // history loop below is a pure write — no more lookups mid-write.
        $jobCodeIdByCode = [];
        foreach ($groupRows as $r) {
            foreach ($r['job_codes'] as $code) {
                $key = strtolower($code);
                if (isset($jobCodeIdByCode[$key])) {
                    continue;
                }
                $jid = $resolveJobCode($code);
                if ($jid !== null && $jid > 0) {
                    $jobCodeIdByCode[$key] = $jid;
                }
            }
        }

        // Locate existing person by badge first, then by employee_number.
        $existing = null;
        if ($canonical['badge_number'] !== null) {
            $findByBadge->execute([':b' => $canonical['badge_number']]);
            $existing = $findByBadge->fetch() ?: null;
        }
        if (
            $existing === null && $canonical['employee_number'] !== null
            && isset($customFieldIds['employee_number'])
            && $customFieldIds['employee_number'] > 0
        ) {
            $findByEmpNo->execute([
                ':fid' => $customFieldIds['employee_number'],
                ':v'   => $canonical['employee_number'],
            ]);
            $existing = $findByEmpNo->fetch() ?: null;
        }

        $isRehire     = $existing && $existing['status'] === 'terminated' && $canonical['status'] === 'active';
        $historyCount = 0;
        foreach ($groupRows as $r) {
            $historyCount += count($r['job_codes']);
        }

        if ($dryRun) {
            $action = $existing ? ($isRehire ? 'rehire' : 'update') : 'insert';
            $log(sprintf(
                '  [dry] %s: badge=%s emp#=%s name=%s %s status=%s rows=%d jc_history=%d depts=[%s]',
                $action,
                $canonical['badge_number'] ?? '-',
                $canonical['employee_number'] ?? '-',
                $canonical['first_name'],
                $canonical['last_name'],
                $canonical['status'],
                count($groupRows),
                $historyCount,
                implode(',', $canonical['departments']) ?: '-'
            ));
            if ($existing) {
                $stats['updated']++;
                if ($isRehire) {
                    $stats['reactivated']++;
                }
                if ($existing['status'] === 'active' && $canonical['status'] === 'terminated') {
                    $stats['terminated']++;
                }
            } else {
                $stats['inserted']++;
            }
            $stats['history_rows']  += count($groupRows);
            $stats['jobcode_links'] += $historyCount;
            continue;
        }

        try {
            if ($existing) {
                $personId = (int) $existing['person_id'];
                $updatePerson->execute([
                    ':badge'  => $canonical['badge_number'],
                    ':first'  => $canonical['first_name'],
                    ':last'   => $canonical['last_name'],
                    ':prox'   => $canonical['prox_card'],
                    ':status' => $canonical['status'],
                    ':dept'   => $deptId,
                    ':pid'    => $personId,
                ]);
                $stats['updated']++;
                if ($isRehire) {
                    $stats['reactivated']++;
                    $log("  rehire: badge={$canonical['badge_number']} {$canonical['first_name']} {$canonical['last_name']} (was terminated)");
                }
                if ($existing['status'] === 'active' && $canonical['status'] === 'terminated') {
                    $stats['terminated']++;
                }
            } else {
                if ($canonical['badge_number'] === null) {
                    $log("  WARN line {$canonical['line']}: cannot insert without badge_number, skipped");
                    $stats['skipped']++;
                    continue;
                }
                $insertPerson->execute([
                    ':badge'  => $canonical['badge_number'],
                    ':first'  => $canonical['first_name'],
                    ':last'   => $canonical['last_name'],
                    ':prox'   => $canonical['prox_card'],
                    ':status' => $canonical['status'],
                    ':dept'   => $deptId,
                ]);
                $personId = (int) $insertPerson->fetchColumn();
                $stats['inserted']++;
            }

            // Custom fields are sourced from the canonical (most-recent) row.
            $customValues = [
                'employee_number' => $canonical['employee_number'],
                'job_title'       => $canonical['job_title'],
                'hire_date'       => $canonical['hire_date'],
                'license_level'   => $canonical['license_level'],
                'term_date'       => $canonical['term_date'],
                'departments'     => empty($canonical['departments'])
                    ? null
                    : implode(', ', $canonical['departments']),
            ];
            foreach ($customValues as $cvKey => $val) {
                if (!isset($customFieldIds[$cvKey]) || $customFieldIds[$cvKey] <= 0) {
                    continue;
                }
                $upsertCustom->execute([
                    ':pid' => $personId,
                    ':fid' => $customFieldIds[$cvKey],
                    ':val' => ($val === null || $val === '') ? null : (string) $val,
                ]);
            }

            // ── History replay ──
            // Every CSV row → one person_job_codes entry per listed job code.
            // start_date = hire_date (or today as a fallback when missing).
            // end_date   = term_date (NULL when the row was active).
            // Rows are written in chronological order so the most recent end_date
            // wins on PK conflict.
            $stats['history_rows'] += count($groupRows);
            foreach ($groupRows as $r) {
                $startDate = $r['hire_date'] ?? date('Y-m-d');
                $endDate   = $r['term_date']; // NULL for still-active history
                foreach ($r['job_codes'] as $code) {
                    $jid = $jobCodeIdByCode[strtolower($code)] ?? null;
                    if ($jid === null) {
                        continue;
                    }
                    $upsertPjc->execute([
                        ':pid'   => $personId,
                        ':jid'   => $jid,
                        ':start' => $startDate,
                        ':end'   => $endDate,
                    ]);
                    $stats['jobcode_links']++;
                }
            }

            // Safety net: if the canonical row is terminated, no assignment
            // should be left open. Close any still-NULL end_date as of the
            // canonical termination date (covers stale rows from prior runs
            // that aren't represented in this CSV's history).
            if ($canonical['status'] === 'terminated') {
                $endAllOpen->execute([
                    ':eff' => $canonical['term_date'] ?? date('Y-m-d'),
                    ':pid' => $personId,
                ]);
            }
        } catch (Throwable $e) {
            $stats['errors']++;
            $log("  ERROR line {$canonical['line']} (badge {$canonical['badge_number']}): " . $e->getMessage());
            throw $e; // bubble up; all-or-nothing per file
        }
    }

    if (!$dryRun) {
        $pdo->commit();
    }
} catch (Throwable $e) {
    if (!$dryRun && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $log('Import FAILED — transaction rolled back.');
    throw $e;
}

if (!$dryRun) {
    $postDeptCount             = (int) $pdo->query("SELECT COUNT(*) FROM departments")->fetchColumn();
    $stats['depts_created']    = $postDeptCount - $preDeptCount;
    $stats['jobcodes_created'] = $jobCodesCreated;
}

$log('');
$log('Summary:');
$log(sprintf('  Badges processed:   %d', count($groups)));
$log(sprintf('  History rows:       %d', $stats['history_rows']));
$log(sprintf('  Inserted:           %d (new badges)', $stats['inserted']));
$log(sprintf('  Updated:            %d (existing badges)', $stats['updated']));
$log(sprintf('  Reactivated:        %d (rehires: terminated → active)', $stats['reactivated']));
$log(sprintf('  Terminated:         %d (active → terminated)', $stats['terminated']));
$log(sprintf('  Skipped:            %d', $stats['skipped']));
$log(sprintf('  Depts created:      %d', $stats['depts_created']));
$log(sprintf('  Job codes created:  %d', $stats['jobcodes_created']));
$log(sprintf('  Job code links:     %d (person_job_codes rows written)', $stats['jobcode_links']));
$log(sprintf('  Errors:             %d', $stats['errors']));
$log('');
$log($dryRun ? 'Dry-run complete. No changes made.' : 'Import complete.');

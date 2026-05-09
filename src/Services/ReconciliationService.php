<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Repositories\ConnectorImportRepository;
use App\Repositories\PersonRepository;
use App\Repositories\JobCodeRepository;
use App\Repositories\ReconciliationResultRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\PersonJobCodeRepository;

final class ReconciliationService
{
    public function __construct(
        private PDO $pdo,
        private ConnectorImportRepository $importRepo,
        private PersonRepository $personRepo,
        private JobCodeRepository $jobCodeRepo,
        private ReconciliationResultRepository $resultRepo,
        private AuditLogRepository $auditLog,
        private PersonJobCodeRepository $personJobCodeRepo,
    ) {}

    /**
     * Reconcile one source system, or all of them when $sourceSystem is null.
     * Results for each source are stored and cleared independently, so running
     * CMP reconciliation never touches Active Directory results.
     */
    public function reconcile(?string $sourceSystem = null): array
    {
        if ($sourceSystem === null) {
            return $this->reconcileAll();
        }

        return $this->reconcileSource($sourceSystem);
    }

    // -------------------------------------------------------------------------
    // Private — core reconciliation logic
    // -------------------------------------------------------------------------

    private function reconcileAll(): array
    {
        $this->auditLog->logAction(
            'system', 'reconciliation_started', null,
            ['source_system' => 'all'], '127.0.0.1'
        );

        // No global wipe here — each reconcileSource() does its own
        // surgical cleanupOrphaned() so manual links and service-account
        // flags on still-present accounts survive untouched.

        $sourceSystems = $this->importRepo->getDistinctSourceSystems();

        if (empty($sourceSystems)) {
            return ['total_processed' => 0, 'matched' => 0, 'ghost' => 0,
                    'missing_access' => 0, 'over_privileged' => 0, 'correct' => 0,
                    'source_systems' => []];
        }

        $aggregate = [
            'total_processed' => 0,
            'matched'         => 0,
            'over_privileged' => 0,
            'missing_access'  => 0,
            'correct'         => 0,
            'ghost'           => 0,
            'source_systems'  => [],
        ];

        foreach ($sourceSystems as $system) {
            $stats = $this->reconcileSource($system);
            $aggregate['source_systems'][$system] = $stats;

            foreach (['total_processed','matched',
                      'over_privileged','missing_access','correct','ghost'] as $key) {
                $aggregate[$key] += ($stats[$key] ?? 0);
            }
        }

        $this->auditLog->logAction(
            'system', 'reconciliation_completed', null,
            ['stats' => $aggregate], '127.0.0.1'
        );

        return $aggregate;
    }

    private function reconcileSource(string $sourceSystem): array
    {
        $this->auditLog->logAction(
            'system', 'reconciliation_started', null,
            ['source_system' => $sourceSystem], '127.0.0.1'
        );

        // Surgical pre-reconcile cleanup: only drop rows for accounts
        // that no longer exist in connector_imports (the connector has
        // already purged them via ConnectorManager) plus stale auto gap
        // rows. Manual links and service-account flags on accounts that
        // still exist are preserved untouched.
        $this->resultRepo->cleanupOrphaned($sourceSystem);

        // What system_id(s) does this connector deliver access to? Used
        // to detect compliance gaps (matrix-entitled but no account).
        $connectorRepo = new \App\Repositories\ConnectorGroupSystemRepository($this->pdo);
        $connectorSystemIds = array_map(
            'intval',
            $connectorRepo->getSystemsForConnector($sourceSystem)
        );

        $imports = $this->importRepo->getImportsForReconciliation($sourceSystem);

        $stats = [
            'total_processed' => 0,
            'matched'         => 0,
            'over_privileged' => 0,
            'missing_access'  => 0,
            'correct'         => 0,
            'ghost'           => 0,
        ];

        // ── Pass 1: every imported account → exactly one row ──
        // Matched account: row carries person_id, import_id, and the
        //                  correct/extra_access/missing_access status.
        // Unmatched account: ghost row (or service_account when applicable).
        $matchedPersonIds = [];
        foreach ($imports as $import) {
            $match = $this->findBestPersonMatch($import, $import['raw_data'] ?? []);

            if (!empty($match['person_id'])) {
                $person = $this->personRepo->findById((int) $match['person_id']);
                if ($person) {
                    $result = $this->reconcileMatchedImport(
                        $person, $import,
                        $match['confidence'], $match['signals'],
                        $sourceSystem
                    );
                    $matchedPersonIds[(int) $match['person_id']] = true;
                    $stats['matched']++;
                    if (in_array('correct',        $result['issues'], true)) $stats['correct']++;
                    if (in_array('missing_access', $result['issues'], true)) $stats['missing_access']++;
                    if (in_array('extra_access',   $result['issues'], true)) $stats['over_privileged']++;
                    $stats['total_processed']++;
                    continue;
                }
            }

            $this->reconcileGhostImport($import, $sourceSystem);
            $stats['ghost']++;
            $stats['total_processed']++;
        }

        // ── Pass 2: compliance gaps (no_import is gone) ──
        // We only emit a "missing_access" row for a person when:
        //   (a) the access matrix entitles them to a system this connector
        //       delivers, AND
        //   (b) no matching import was found for them in this source.
        // People without any matrix-granted access for this source produce
        // no row at all — they don't belong here, so they don't pollute
        // the table.
        if (!empty($connectorSystemIds)) {
            foreach ($this->personRepo->listAll() as $person) {
                if (($person['status'] ?? '') !== 'active') {
                    continue;
                }
                $personId = (int) $person['person_id'];
                if (isset($matchedPersonIds[$personId])) {
                    continue;
                }

                $expectedSystemIds = $this->getAllowedSystemsForPerson($personId);
                $missingHere = array_values(array_intersect(
                    $expectedSystemIds,
                    $connectorSystemIds
                ));
                if (empty($missingHere)) {
                    continue;
                }

                $this->resultRepo->insertResult(
                    null,                                  // no import — pure gap row
                    $personId,
                    0,
                    ['missing_access'],
                    [
                        'match_signals'    => [],
                        'score_breakdown'  => '',
                        'expected_systems' => $this->getSystemNames($expectedSystemIds),
                        'actual_systems'   => [],
                        'imported_groups'  => [],
                        'missing_systems'  => $this->getSystemNames($missingHere),
                    ],
                    $sourceSystem
                );
                $stats['missing_access']++;
                $stats['total_processed']++;
            }
        }

        $this->auditLog->logAction(
            'system', 'reconciliation_completed', null,
            ['source_system' => $sourceSystem, 'stats' => $stats], '127.0.0.1'
        );

        return $stats;
    }

    /**
     * Build and store the row for an import that successfully matched a
     * person. Always has both person_id and import_id; status is correct,
     * extra_access, missing_access (or no_job_code if the person has none).
     */
    private function reconcileMatchedImport(
        array $person,
        array $import,
        int $confidence,
        array $matchSignals,
        string $sourceSystem
    ): array {
        $personId = (int) $person['person_id'];
        $issues   = [];

        $scoreBreakdown = !empty($matchSignals)
            ? implode(' + ', $matchSignals) . ' = ' . $confidence . '%'
            : '';

        $details = [
            'match_signals'   => $matchSignals,
            'score_breakdown' => $scoreBreakdown,
        ];

        $jobCodeIds   = $this->personJobCodeRepo->listActiveJobCodeIds($personId);
        $jobCodeNames = [];
        foreach ($jobCodeIds as $jcId) {
            $jc = $this->jobCodeRepo->findById($jcId);
            if ($jc && !empty($jc['job_code'])) {
                $jobCodeNames[] = strtoupper(trim($jc['job_code']));
            }
        }
        $details['job_codes'] = $jobCodeNames;

        $rawData       = $import['raw_data'] ?? [];
        $actualSystems = $rawData['systems'] ?? [];
        $details['actual_systems']  = $actualSystems;
        $details['imported_groups'] = $rawData['groups'] ?? [];

        if (empty($jobCodeIds)) {
            $issues[]                    = 'no_job_code';
            $details['expected_systems'] = [];
        } else {
            $expectedSystemIds = $this->getAllowedSystemsForPerson($personId);
            $expectedSystems   = $this->getSystemNames($expectedSystemIds);
            $details['expected_systems'] = $expectedSystems;

            $missingSystems = array_diff($expectedSystems, $actualSystems);
            $extraSystems   = array_diff($actualSystems, $expectedSystems);

            if (!empty($missingSystems)) {
                $issues[]                   = 'missing_access';
                $details['missing_systems'] = array_values($missingSystems);
            }
            if (!empty($extraSystems)) {
                $issues[]                 = 'extra_access';
                $details['extra_systems'] = array_values($extraSystems);
            }
            if (empty($missingSystems) && empty($extraSystems)) {
                $issues[] = 'correct';
            }
        }

        $resultId = $this->resultRepo->insertResult(
            $import['import_id'],
            $personId,
            $confidence,
            $issues,
            $details,
            $sourceSystem
        );

        return [
            'result_id' => $resultId,
            'person_id' => $personId,
            'import_id' => $import['import_id'],
            'issues'    => $issues,
        ];
    }

    private function reconcileGhostImport(array $import, string $sourceSystem): array
    {
        $externalId = trim($import['external_id'] ?? '');
        $issues     = $this->isServiceAccount($externalId) ? ['service_account'] : ['ghost'];

        $resultId = $this->resultRepo->insertResult(
            $import['import_id'],
            null,
            0,
            $issues,
            ['match_signals' => []],
            $sourceSystem
        );

        return ['result_id' => $resultId, 'person_id' => null, 'issues' => $issues];
    }

    /**
     * Returns true for external IDs that follow a service/admin account naming convention.
     * These should never be matched to an employee record and are not true ghosts.
     *
     * Patterns (all case-insensitive unless noted):
     *   $          – AD computer/machine accounts (always end with $)
     *   .sa / _sa / -sa – conventional service-account suffixes
     *   svc_ / svc- prefix, or _svc / -svc suffix (e.g. svc_SDS, app_svc)
     *   *service*  – contains the word "service" anywhere (mgtsmservice, ballywindowservice)
     *   system*    – starts with "system"
     *   *system    – ends with "system"
     *   admin*     – starts with "admin" (admin, administrator, adminXxx)
     *   *admin     – ends with "admin"
     *   batch*     – starts with "batch"
     *   *batch     – ends with "batch"
     */
    private function isServiceAccount(string $externalId): bool
    {
        if ($externalId === '') {
            return false;
        }

        // AD computer/machine accounts (case-sensitive: $ is literal)
        if (str_ends_with($externalId, '$')) {
            return true;
        }

        $lower = strtolower($externalId);

        // Traditional .sa / _sa / -sa suffixes
        if (str_ends_with($lower, '.sa') || str_ends_with($lower, '_sa') || str_ends_with($lower, '-sa')) {
            return true;
        }

        // svc prefix with separator, or svc suffix with separator
        if (str_starts_with($lower, 'svc_') || str_starts_with($lower, 'svc-')
            || str_ends_with($lower, '_svc') || str_ends_with($lower, '-svc') || str_ends_with($lower, '.svc')) {
            return true;
        }

        // Any login containing the word "service" (mgtsmservice, ballywindowservice, svc_SDS, etc.)
        if (str_contains($lower, 'service')) {
            return true;
        }

        // system / admin / batch as prefix or suffix
        if (str_starts_with($lower, 'system') || str_ends_with($lower, 'system')) {
            return true;
        }
        if (str_starts_with($lower, 'admin') || str_ends_with($lower, 'admin')) {
            return true;
        }
        if (str_starts_with($lower, 'batch') || str_ends_with($lower, 'batch')) {
            return true;
        }

        return false;
    }

    /**
     * Gather all plausible candidate people for this import from every available
     * source (badge, badge suffix, login-as-badge-suffix, name similarity), then
     * score each candidate with scorePersonMatch() and return the highest-scorer
     * above the minimum acceptance threshold (30 points).
     */
    private function findBestPersonMatch(array $import, array $rawData): array
    {
        $badge      = trim($import['badge_number'] ?? '');
        $fullName   = trim($import['full_name'] ?? '');
        $externalId = trim($import['external_id'] ?? $import['samaccountname'] ?? '');

        // Accumulate unique candidates keyed by person_id
        $candidates = [];
        $add = static function (?array $p) use (&$candidates): void {
            if ($p !== null) {
                $candidates[$p['person_id']] = $p;
            }
        };

        if ($badge !== '') {
            $add($this->personRepo->findByBadge($badge));
            $add($this->personRepo->findByBadgeSuffix($badge));
        }

        // Login as badge suffix: systems that store only the last 4–5 digits as the login
        if ($externalId !== '' && ctype_digit($externalId) && strlen($externalId) >= 4) {
            $add($this->personRepo->findByBadgeSuffix($externalId));
        }

        if ($fullName !== '') {
            foreach ($this->personRepo->findByNameSimilarity($fullName) as $p) {
                $candidates[$p['person_id']] = $p;
            }
        }

        if (empty($candidates)) {
            return ['person_id' => null, 'confidence' => 0, 'signals' => []];
        }

        $bestScore   = 0;
        $bestPerson  = null;
        $bestSignals = [];

        foreach ($candidates as $person) {
            $m = $this->scorePersonMatch($person, $import);
            if ($m['score'] > $bestScore) {
                $bestScore   = $m['score'];
                $bestPerson  = $person;
                $bestSignals = $m['signals'];
            }
        }

        // Minimum 30 points required to accept a match
        if ($bestPerson !== null && $bestScore >= 30) {
            return [
                'person_id'  => $bestPerson['person_id'],
                'confidence' => $bestScore,
                'signals'    => $bestSignals,
            ];
        }

        return ['person_id' => null, 'confidence' => 0, 'signals' => []];
    }

    /**
     * Additive confidence scorer for one (person, import) pair.
     *
     * Badge signals (mutually exclusive — only the strongest applies):
     *   Exact badge match                         → +70
     *   Last 5 of person badge == login           → +60
     *   Last 4 of person badge == login           → +45
     *   Import badge is a 5+ char suffix of badge → +60
     *   Import badge is a 4 char suffix of badge  → +45
     *
     * Name signals (additive):
     *   Full first+last name match (case-insensitive) → +30
     *   Name similarity ≥ 85 %                        → +20
     *   Name similarity 70–84 %                       → +10
     *
     * Username signals (additive, applied after name):
     *   External ID == first-initial + last (e.g. bkichler) → +20
     *   External ID == first.last / first_last / firstlast  → +10
     *
     * Score is capped at 100.  Thresholds: 90=excellent, 70=good, 50=possible,
     * 30=weak, <30=rejected.
     */
    private function scorePersonMatch(array $person, array $import): array
    {
        $score   = 0;
        $signals = [];

        $personBadge = trim($person['badge_number'] ?? '');
        $importBadge = trim($import['badge_number'] ?? '');
        $externalId  = strtolower(trim($import['external_id'] ?? $import['samaccountname'] ?? ''));
        $fullName    = trim($import['full_name'] ?? '');
        $pFirst      = strtolower(trim($person['first_name'] ?? ''));
        $pLast       = strtolower(trim($person['last_name'] ?? ''));

        // ── 1. Badge signals (mutually exclusive) ────────────────────
        if ($personBadge !== '') {
            $pBadgeLC = strtolower($personBadge);

            if ($importBadge !== '' && strtolower($importBadge) === $pBadgeLC) {
                $score += 70;
                $signals[] = 'Badge exact';
            } else {
                $badgeDone = false;

                // Login IS the last N digits of the person's badge
                if (!$badgeDone && $externalId !== '') {
                    $last5 = strlen($pBadgeLC) >= 5 ? substr($pBadgeLC, -5) : null;
                    $last4 = strlen($pBadgeLC) >= 4 ? substr($pBadgeLC, -4) : null;

                    if ($last5 !== null && ctype_digit($last5) && $externalId === $last5) {
                        $score += 60; $signals[] = 'Badge ↔ Login (last 5)'; $badgeDone = true;
                    } elseif ($last4 !== null && ctype_digit($last4) && $externalId === $last4) {
                        $score += 45; $signals[] = 'Badge ↔ Login (last 4)'; $badgeDone = true;
                    }
                }

                // Import badge is a trailing portion of the full badge
                if (!$badgeDone && $importBadge !== '') {
                    $iBadgeLC = strtolower($importBadge);
                    if (strlen($iBadgeLC) >= 5 && str_ends_with($pBadgeLC, $iBadgeLC)) {
                        $score += 60; $signals[] = 'Badge suffix (last 5)';
                    } elseif (strlen($iBadgeLC) >= 4 && str_ends_with($pBadgeLC, $iBadgeLC)) {
                        $score += 45; $signals[] = 'Badge suffix (last 4)';
                    }
                }
            }
        }

        // ── 2. Name signals ──────────────────────────────────────────
        if ($fullName !== '' && $pFirst !== '' && $pLast !== '') {
            $nameLower = strtolower($fullName);

            if ($nameLower === "$pFirst $pLast"
             || $nameLower === "$pLast $pFirst"
             || $nameLower === "$pLast, $pFirst") {
                $score += 30;
                $signals[] = 'Full name';
            } else {
                $personFull = trim($person['first_name'] ?? '') . ' ' . trim($person['last_name'] ?? '');
                $sim        = $this->calculateNameSimilarity($fullName, $personFull);
                if ($sim >= 85) {
                    $score += 20; $signals[] = 'Name ~' . (int)round($sim) . '%';
                } elseif ($sim >= 70) {
                    $score += 10; $signals[] = 'Name ~' . (int)round($sim) . '%';
                }
            }
        }

        // ── 3. Username signals ──────────────────────────────────────
        if ($externalId !== '' && $pFirst !== '' && $pLast !== '') {
            $fiLast = substr($pFirst, 0, 1) . $pLast;   // e.g. "bkichler"
            if ($externalId === $fiLast) {
                $score += 20;
                $signals[] = 'Username f+last';
            } elseif ($externalId === "$pFirst.$pLast"
                   || $externalId === "{$pFirst}_{$pLast}"
                   || $externalId === "$pFirst$pLast") {
                $score += 10;
                $signals[] = 'Username match';
            }
        }

        return ['score' => min(100, $score), 'signals' => $signals];
    }

    // -------------------------------------------------------------------------
    // Person-level status enrichment (used by the display layer)
    // -------------------------------------------------------------------------

    /**
     * Enrich a flat result list with person-level access status.
     *
     * Each row gets four extra keys:
     *   person_issues            – correct | missing_access | extra_access (person-level)
     *   person_actual_systems    – union of actual systems across every import row for that person
     *   person_expected_systems  – fresh from job-code→system mappings (not cached in row details)
     *   person_missing_systems   – expected minus union-actual
     *   person_extra_systems     – union-actual minus expected
     *
     * Ghost rows and no-job-code rows pass through with original issues unchanged.
     * Manually-linked ghost rows get their expected systems looked up live so that
     * linking works correctly even without re-running reconciliation.
     */
    public function enrichResultsWithPersonStatus(array $results): array
    {
        // ── Step 1: collect ALL distinct effective person IDs ─────────────
        // Include no_import rows so we can fetch expected systems for context
        // (e.g. terminated employees with no active login still need expected data).
        $effectivePersonIds = [];
        foreach ($results as $row) {
            $pid = (int)($row['linked_person_id'] ?? $row['person_id'] ?? 0);
            if ($pid > 0) {
                $effectivePersonIds[$pid] = true;
            }
        }

        // ── Step 2: fetch expected systems live for every effective person ─
        // Always query fresh — avoids staleness when the access matrix changes
        // and supports manually-linked ghost rows (which have no cached expected).
        $personExpected = [];
        foreach (array_keys($effectivePersonIds) as $pid) {
            $sysIds               = $this->getAllowedSystemsForPerson($pid);
            $personExpected[$pid] = $this->getSystemNames($sysIds);
        }

        // ── Step 3: union actual systems per person from import rows only ──
        $personActual = [];   // pid → [systemName => true]
        foreach ($results as $row) {
            if (empty($row['import_id'])) {
                continue; // no_import rows contribute nothing to the union
            }
            $pid = (int)($row['linked_person_id'] ?? $row['person_id'] ?? 0);
            if ($pid === 0) {
                continue; // ghost with no person
            }
            $details = json_decode($row['details'] ?? '{}', true);
            foreach ($details['actual_systems'] ?? [] as $sys) {
                $personActual[$pid][$sys] = true;
            }
        }

        // ── Step 4: classify each row with nuanced business rules ─────────
        foreach ($results as &$row) {
            $originalIssues = json_decode($row['issues'] ?? '[]', true);
            $pid            = (int)($row['linked_person_id'] ?? $row['person_id'] ?? 0);
            $hasImport      = !empty($row['import_id']);
            $externalId     = trim($row['external_id'] ?? '');

            // Effective person's current status (from the JOIN in getResults).
            // linked_person_id takes priority over person_id.
            $effectiveStatus = !empty($row['linked_person_id'])
                ? ($row['linked_person_status'] ?? '')
                : ($row['person_status'] ?? '');

            $effectiveName = !empty($row['linked_person_id'])
                ? trim(($row['linked_first_name'] ?? '') . ' ' . ($row['linked_last_name'] ?? ''))
                : trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));

            // ── Rule 0: manually flagged service account (highest priority) ─
            // Administrator explicitly marked this row — overrides all other rules.
            if ((bool)($row['is_service_account'] ?? false)) {
                $row['person_issues']           = ['service_account'];
                $row['status_reason']           = 'Manually marked as service account';
                $row['person_actual_systems']   = [];
                $row['person_expected_systems'] = [];
                $row['person_missing_systems']  = [];
                $row['person_extra_systems']    = [];
                continue;
            }

            // ── Rule A: service account (auto-detected by name pattern) ───
            // Unlinked import whose external_id matches a service/admin account
            // pattern. Not a ghost — these accounts intentionally have no employee
            // record. Stored issues may already say 'service_account' for rows
            // reconciled after this logic was added; we also catch legacy 'ghost' rows.
            if ($hasImport && $pid === 0 && $this->isServiceAccount($externalId)) {
                $row['person_issues']           = ['service_account'];
                $row['status_reason']           = 'Service/administrative account';
                $row['person_actual_systems']   = [];
                $row['person_expected_systems'] = [];
                $row['person_missing_systems']  = [];
                $row['person_extra_systems']    = [];
                continue;
            }

            // ── Rule B: no effective person linked (true ghost) ───────────
            if ($pid === 0) {
                $row['person_issues']           = $originalIssues; // ['ghost']
                $row['status_reason']           = null;
                $row['person_actual_systems']   = [];
                $row['person_expected_systems'] = [];
                $row['person_missing_systems']  = [];
                $row['person_extra_systems']    = [];
                continue;
            }

            // ── Rule C: active login for a terminated employee ────────────
            // Applies only to import rows. A no_import row for a terminated person
            // means they have no login — that is correct, so we leave it alone.
            if ($hasImport && $effectiveStatus === 'terminated') {
                $actual   = array_values(array_keys($personActual[$pid] ?? []));
                $expected = $personExpected[$pid] ?? [];
                $row['person_issues']           = ['ghost'];
                $row['status_reason']           = 'Active login for terminated employee'
                    . ($effectiveName !== '' ? ': ' . $effectiveName : '');
                $row['person_actual_systems']   = $actual;
                $row['person_expected_systems'] = $expected;
                $row['person_missing_systems']  = [];
                $row['person_extra_systems']    = [];
                continue;
            }

            // ── Rule D: manually linked by administrator ──────────────────
            // Admin has affirmed the identity; approximate as correct.
            // Terminated employees with an active import are already reclassified
            // as ghost by Rule C above, so they never reach this branch.
            if ($row['link_status'] === 'manual') {
                $actual   = array_values(array_keys($personActual[$pid] ?? []));
                $expected = $personExpected[$pid] ?? [];
                $row['person_issues']           = ['correct'];
                $row['status_reason']           = null;
                $row['person_actual_systems']   = $actual;
                $row['person_expected_systems'] = $expected;
                $row['person_missing_systems']  = [];
                $row['person_extra_systems']    = [];
                continue;
            }

            // ── Rule E: person has no job codes ───────────────────────────
            if (in_array('no_job_code', $originalIssues)) {
                $row['person_issues']           = $originalIssues;
                $row['status_reason']           = null;
                $row['person_actual_systems']   = array_values(array_keys($personActual[$pid] ?? []));
                $row['person_expected_systems'] = [];
                $row['person_missing_systems']  = [];
                $row['person_extra_systems']    = [];
                continue;
            }

            // ── Rule F: compute person-level compliance ───────────────────
            $actual   = array_values(array_keys($personActual[$pid] ?? []));
            $expected = $personExpected[$pid] ?? [];
            $missing  = array_values(array_diff($expected, $actual));
            $extra    = array_values(array_diff($actual, $expected));

            $row['person_actual_systems']   = $actual;
            $row['person_expected_systems'] = $expected;
            $row['person_missing_systems']  = $missing;
            $row['person_extra_systems']    = $extra;
            $row['status_reason']           = null;

            $compliance = [];
            if (!empty($missing)) $compliance[] = 'missing_access';
            if (!empty($extra))   $compliance[] = 'extra_access';
            if (empty($compliance) && !empty($expected)) $compliance[] = 'correct';

            // no_import rows keep their structural badge + get person-level compliance
            if (in_array('no_import', $originalIssues)) {
                $row['person_issues'] = array_merge(['no_import'], $compliance);
            } else {
                $row['person_issues'] = !empty($compliance) ? $compliance : $originalIssues;
            }
        }
        unset($row);

        return $results;
    }

    private function calculateNameSimilarity(string $name1, string $name2): float
    {
        $n1 = strtolower(trim($name1));
        $n2 = strtolower(trim($name2));

        if ($n1 === $n2) return 100.0;

        similar_text($n1, $n2, $percent);

        $parts1 = explode(' ', $n1);
        $parts2 = explode(' ', $n2);
        $last1  = end($parts1);
        $last2  = end($parts2);

        if ($last1 === $last2 && $last1 !== '') {
            $percent = max($percent, 75.0);
        } else {
            $percent = min($percent, 60.0);
        }

        return min(100.0, $percent);
    }

    private function getAllowedSystemsForPerson(int $personId): array
    {
        $jobCodeIds = $this->personJobCodeRepo->listActiveJobCodeIds($personId);
        $systemIds  = [];

        foreach ($jobCodeIds as $jobCodeId) {
            $systems = $this->jobCodeRepo->getExpectedSystemsForJobCode($jobCodeId);
            foreach ($systems as $sys) {
                if (!empty($sys['system_id'])) {
                    $systemIds[] = (int) $sys['system_id'];
                }
            }
        }

        // array_unique preserves the original (non-sequential) keys; the
        // caller passes this list straight into PDOStatement::execute() as
        // positional params, which trips HY093 on PDO_pgsql when keys
        // skip numbers. Re-index so keys are 0..N-1.
        return array_values(array_unique($systemIds));
    }

    private function getSystemNames(array $systemIds): array
    {
        if (empty($systemIds)) {
            return [];
        }

        $systemIds    = array_values($systemIds); // safety: keep keys 0..N-1
        $placeholders = str_repeat('?,', count($systemIds) - 1) . '?';
        $stmt         = $this->pdo->prepare(
            "SELECT system_name FROM systems WHERE system_id IN ($placeholders)"
        );
        $stmt->execute($systemIds);
        return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'system_name');
    }
}

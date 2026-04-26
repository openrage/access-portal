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

        // Wipe everything first — including any legacy rows with source_system = NULL
        // from before the source-scoped migration. Individual reconcileSource() calls
        // will then clear their own slice again (harmless no-op) before inserting fresh.
        $this->resultRepo->clearOldResults(null);

        $sourceSystems = $this->importRepo->getDistinctSourceSystems();

        if (empty($sourceSystems)) {
            return ['total_processed' => 0, 'matched' => 0, 'no_import' => 0,
                    'ghost' => 0, 'source_systems' => []];
        }

        $aggregate = [
            'total_processed' => 0,
            'matched'         => 0,
            'no_import'       => 0,
            'over_privileged' => 0,
            'missing_access'  => 0,
            'correct'         => 0,
            'ghost'           => 0,
            'source_systems'  => [],
        ];

        foreach ($sourceSystems as $system) {
            $stats = $this->reconcileSource($system);
            $aggregate['source_systems'][$system] = $stats;

            foreach (['total_processed','matched','no_import',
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

        // Clear only this source's previous results; other sources are untouched.
        $this->resultRepo->clearOldResults($sourceSystem);

        $people  = $this->personRepo->listAll();
        $imports = $this->importRepo->getImportsForReconciliation($sourceSystem);

        // Index imports by matched person_id
        $personImports = [];
        foreach ($imports as $import) {
            $match = $this->findBestPersonMatch($import, $import['raw_data'] ?? []);
            if ($match['person_id']) {
                $personImports[$match['person_id']] = $import;
            }
        }

        $stats = [
            'total_processed' => 0,
            'matched'         => 0,
            'no_import'       => 0,
            'over_privileged' => 0,
            'missing_access'  => 0,
            'correct'         => 0,
            'ghost'           => 0,
        ];

        foreach ($people as $person) {
            $result = $this->reconcilePerson(
                $person,
                $personImports[$person['person_id']] ?? null,
                $sourceSystem
            );

            $stats['total_processed']++;

            if ($result['import_id']) {
                $stats['matched']++;
            } else {
                $stats['no_import']++;
            }

            if (in_array('extra_access',   $result['issues'])) $stats['over_privileged']++;
            if (in_array('missing_access', $result['issues'])) $stats['missing_access']++;
            if (in_array('correct',        $result['issues'])) $stats['correct']++;
        }

        // Unmatched imports → ghost
        $matchedImportIds = array_column(array_values($personImports), 'import_id');
        foreach ($imports as $import) {
            if (!in_array($import['import_id'], $matchedImportIds)) {
                $this->reconcileGhostImport($import, $sourceSystem);
                $stats['ghost']++;
            }
        }

        $this->auditLog->logAction(
            'system', 'reconciliation_completed', null,
            ['source_system' => $sourceSystem, 'stats' => $stats], '127.0.0.1'
        );

        return $stats;
    }

    private function reconcilePerson(array $person, ?array $import, string $sourceSystem): array
    {
        $personId = $person['person_id'];
        $issues   = [];
        $details  = [];

        $jobCodeIds  = $this->personJobCodeRepo->listActiveJobCodeIds($personId);
        $jobCodeNames = [];

        foreach ($jobCodeIds as $jcId) {
            $jc = $this->jobCodeRepo->findById($jcId);
            if ($jc && !empty($jc['job_code'])) {
                $jobCodeNames[] = strtoupper(trim($jc['job_code']));
            }
        }

        $details['job_codes'] = $jobCodeNames;

        if (empty($jobCodeIds)) {
            $issues[]                    = 'no_job_code';
            $details['expected_systems'] = [];
        } else {
            $expectedSystemIds = $this->getAllowedSystemsForPerson($personId);
            $expectedSystems   = $this->getSystemNames($expectedSystemIds);
            $details['expected_systems'] = $expectedSystems;

            if (!$import) {
                $issues[]                  = 'no_import';
                $details['actual_systems'] = [];
                $details['imported_groups'] = [];
            } else {
                $rawData       = $import['raw_data'] ?? [];
                $actualSystems = $rawData['systems'] ?? [];
                $details['actual_systems']   = $actualSystems;
                $details['imported_groups']  = $rawData['groups'] ?? [];

                $missingSystems = array_diff($expectedSystems, $actualSystems);
                $extraSystems   = array_diff($actualSystems, $expectedSystems);

                if (!empty($missingSystems)) {
                    $issues[]                   = 'missing_access';
                    $details['missing_systems'] = array_values($missingSystems);
                }
                if (!empty($extraSystems)) {
                    $issues[]                  = 'extra_access';
                    $details['extra_systems']  = array_values($extraSystems);
                }
                if (empty($missingSystems) && empty($extraSystems)) {
                    $issues[] = 'correct';
                }
            }
        }

        $resultId = $this->resultRepo->insertResult(
            $import ? $import['import_id'] : null,
            $personId,
            $import ? 90 : 0,
            $issues,
            $details,
            $sourceSystem
        );

        return [
            'result_id' => $resultId,
            'person_id' => $personId,
            'import_id' => $import ? $import['import_id'] : null,
            'issues'    => $issues,
        ];
    }

    private function reconcileGhostImport(array $import, string $sourceSystem): array
    {
        $resultId = $this->resultRepo->insertResult(
            $import['import_id'],
            null,
            0,
            ['ghost'],
            ['matched_fields' => [], 'access_comparison' => null],
            $sourceSystem
        );

        return ['result_id' => $resultId, 'person_id' => null, 'issues' => ['ghost']];
    }

    private function findBestPersonMatch(array $import, array $rawData): array
    {
        $badge      = $import['badge_number'] ?? null;
        $fullName   = trim($import['full_name'] ?? '');
        $externalId = trim($import['external_id'] ?? $import['samaccountname'] ?? '');

        $confidence    = 0;
        $personId      = null;
        $matchedFields = [];

        // 1. Badge — exact, then suffix fallback for partial-badge systems (e.g. CMP 4-digit logins)
        if ($badge) {
            $person = $this->personRepo->findByBadge($badge);
            if ($person) {
                $confidence    = 98;
                $personId      = $person['person_id'];
                $matchedFields = ['badge'];
            } else {
                $person = $this->personRepo->findByBadgeSuffix($badge);
                if ($person) {
                    $confidence    = 95;
                    $personId      = $person['person_id'];
                    $matchedFields = ['badge_suffix'];
                }
            }
        }

        // 2. External ID pattern (first-initial + last-name)
        if (!$personId && $externalId && $fullName) {
            $people = $this->personRepo->findByNameSimilarity($fullName);
            foreach ($people as $person) {
                $pLast = strtolower(trim($person['last_name'] ?? ''));
                if ($pLast && strtolower($externalId) === substr(strtolower($person['first_name'] ?? ''), 0, 1) . $pLast) {
                    $confidence    = 92;
                    $personId      = $person['person_id'];
                    $matchedFields = ['external_id'];
                    break;
                }
            }
        }

        // 3. Name similarity (threshold 82%)
        if (!$personId && $fullName) {
            $people = $this->personRepo->findByNameSimilarity($fullName);
            foreach ($people as $person) {
                $personFull = trim(($person['first_name'] ?? '') . ' ' . ($person['last_name'] ?? ''));
                $similarity = $this->calculateNameSimilarity($fullName, $personFull);

                if ($similarity >= 82 && $similarity > $confidence) {
                    $confidence    = (int) $similarity;
                    $personId      = $person['person_id'];
                    $matchedFields = ['name'];
                }
            }
        }

        return [
            'person_id'      => $personId,
            'confidence'     => $confidence,
            'matched_fields' => $matchedFields,
        ];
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

        return array_unique($systemIds);
    }

    private function getSystemNames(array $systemIds): array
    {
        if (empty($systemIds)) {
            return [];
        }

        $placeholders = str_repeat('?,', count($systemIds) - 1) . '?';
        $stmt         = $this->pdo->prepare(
            "SELECT system_name FROM systems WHERE system_id IN ($placeholders)"
        );
        $stmt->execute($systemIds);
        return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'system_name');
    }
}

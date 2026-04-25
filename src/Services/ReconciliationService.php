<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Repositories\ConnectorImportRepository;
use App\Repositories\PersonRepository;
use App\Repositories\JobCodeRepository;
use App\Repositories\ReconciliationResultRepository;
use App\Repositories\AuditLogRepository;

final class ReconciliationService
{
    public function __construct(
        private PDO $pdo,
        private ConnectorImportRepository $importRepo,
        private PersonRepository $personRepo,
        private JobCodeRepository $jobCodeRepo,
        private ReconciliationResultRepository $resultRepo,
        private AuditLogRepository $auditLog,
        private \App\Repositories\PersonJobCodeRepository $personJobCodeRepo,    ) {}

    public function reconcileConnector(string $connectorKey): array
    {
        return $this->reconcile($connectorKey);
    }

    public function reconcile(string $sourceSystem = null): array
    {
        $this->auditLog->logAction('system', 'reconciliation_started', null, ['source_system' => $sourceSystem], '127.0.0.1');

        // Clear old results
        $this->resultRepo->clearOldResults();

        // Get all people from master records
        $people = $this->personRepo->listAll();

        // Get imports for the connector
        $imports = $this->importRepo->getImportsForReconciliation($sourceSystem);

        // Create a map of person_id to import for quick lookup
        $personImports = [];
        foreach ($imports as $import) {
            $match = $this->findBestPersonMatch($import, $import['raw_data']);
            if ($match['person_id']) {
                $personImports[$match['person_id']] = $import;
            }
        }

        $stats = [
            'total_processed' => 0,
            'matched' => 0,
            'no_import' => 0,
            'over_privileged' => 0,
            'missing_access' => 0,
            'correct' => 0,
        ];

        foreach ($people as $person) {
            $result = $this->reconcilePerson($person, $personImports[$person['person_id']] ?? null, $sourceSystem);
            $stats['total_processed']++;

            if ($result['import_id']) {
                $stats['matched']++;
            } else {
                $stats['no_import']++;
            }

            if (in_array('extra_access', $result['issues'])) {
                $stats['over_privileged']++;
            }

            if (in_array('missing_access', $result['issues'])) {
                $stats['missing_access']++;
            }

            if (in_array('correct', $result['issues'])) {
                $stats['correct']++;
            }
        }

        // Handle unmatched imports as ghosts
        $matchedImportIds = array_column(array_values($personImports), 'import_id');
        foreach ($imports as $import) {
            if (!in_array($import['import_id'], $matchedImportIds)) {
                $result = $this->reconcileGhostImport($import);
                // Note: ghosts are not counted in total_processed since that's for people
            }
        }

        $this->auditLog->logAction('system', 'reconciliation_completed', null, ['stats' => $stats], '127.0.0.1');

        return $stats;
    }

    /**
     * Reconcile a single person using the Access Control Matrix as the source of truth.
     * 
     * Logic:
     * 1. Get person's Job Code(s) from HR records
     * 2. Lookup expected systems from Access Control Matrix (job_code_system table)
     * 3. Compare against actual systems from imported connector data (via group mappings)
     * 4. Flag issues: missing_access, extra_access, or correct
     */
    private function reconcilePerson(array $person, ?array $import, string $sourceSystem): array
    {
        $personId = $person['person_id'];
        $issues = [];
        $details = [];

        // Step 1: Get person's active Job Codes
        $jobCodeIds = $this->personJobCodeRepo->listActiveJobCodeIds($personId);
        if (empty($jobCodeIds)) {
            $issues[] = 'no_job_code';
            $details['job_codes'] = [];
            $details['expected_systems'] = [];
        } else {
            $jobCodeNames = [];
            foreach ($jobCodeIds as $jcId) {
                $jc = $this->jobCodeRepo->findById($jcId);
                $jobCodeNames[] = $jc['job_code'] ?? 'unknown';
            }
            $details['job_codes'] = $jobCodeNames;

            // Step 2: Lookup expected systems from Access Control Matrix
            $expectedSystemIds = $this->getAllowedSystemsForPerson($personId);
            $expectedSystems = $this->getSystemNames($expectedSystemIds);
            $details['expected_systems'] = $expectedSystems;

            if (!$import) {
                // No import data found for this person
                $issues[] = 'no_import';
                $details['actual_systems'] = [];
                $details['imported_groups'] = [];
            } else {
                // Step 3: Get actual systems from imported connector data
                $rawData = $import['raw_data'];
                $actualSystems = $rawData['systems'] ?? [];
                $details['actual_systems'] = $actualSystems;
                $details['imported_groups'] = $rawData['groups'] ?? [];

                // Step 4: Compare expected vs actual access
                $missingSystems = array_diff($expectedSystems, $actualSystems);
                $extraSystems = array_diff($actualSystems, $expectedSystems);

                if (!empty($missingSystems)) {
                    $issues[] = 'missing_access';
                    $details['missing_systems'] = array_values($missingSystems);
                }

                if (!empty($extraSystems)) {
                    $issues[] = 'extra_access';
                    $details['extra_systems'] = array_values($extraSystems);
                }

                if (empty($missingSystems) && empty($extraSystems)) {
                    $issues[] = 'correct';
                }
            }
        }

        // Store result
        $resultId = $this->resultRepo->insertResult(
            $import ? $import['import_id'] : null,
            $personId,
            $import ? 100 : 0, // Confidence based on whether import exists
            $issues,
            $details
        );

        return [
            'result_id' => $resultId,
            'person_id' => $personId,
            'import_id' => $import ? $import['import_id'] : null,
            'issues' => $issues,
        ];
    }

    private function reconcileGhostImport(array $import): array
    {
        // Handle unmatched imports as ghost accounts
        $issues = ['ghost'];
        $details = [
            'matched_fields' => [],
            'access_comparison' => null,
        ];

        $resultId = $this->resultRepo->insertResult(
            $import['import_id'],
            null, // No person match
            0,
            $issues,
            $details
        );

        return [
            'result_id' => $resultId,
            'person_id' => null,
            'issues' => $issues,
        ];
    }

    private function findBestPersonMatch(array $import, array $rawData): array
    {
        $badge = $import['badge_number'];
        $fullName = $import['full_name'];

        $confidence = 0;
        $personId = null;
        $matchedFields = [];

        // Exact badge match
        if ($badge) {
            $person = $this->personRepo->findByBadge($badge);
            if ($person) {
                $confidence = 95;
                $personId = $person['person_id'];
                $matchedFields[] = 'badge';
            }
        }

        // If no badge match, try name matching
        if (!$personId && $fullName) {
            $people = $this->personRepo->findByNameSimilarity($fullName);
            foreach ($people as $person) {
                $similarity = $this->calculateNameSimilarity($fullName, $person['first_name'] . ' ' . $person['last_name']);
                if ($similarity > 80 && $similarity > $confidence) {
                    $confidence = (int)$similarity;
                    $personId = $person['person_id'];
                    $matchedFields = ['name'];
                }
            }
        }

        // Additional checks: prox card, email if available
        if ($personId) {
            $person = $this->personRepo->findById($personId);
            if ($person['prox_card_number'] && $rawData['physicaldeliveryofficename'] == $person['prox_card_number']) {
                $confidence = min(100, $confidence + 5);
                $matchedFields[] = 'prox_card';
            }
        }

        return [
            'person_id' => $personId,
            'confidence' => $confidence,
            'matched_fields' => $matchedFields,
        ];
    }

    private function calculateNameSimilarity(string $name1, string $name2): float
    {
        $name1 = strtolower(trim($name1));
        $name2 = strtolower(trim($name2));

        if ($name1 === $name2) {
            return 100.0;
        }

        similar_text($name1, $name2, $percent);
        return $percent;
    }

    private function compareAccess(string $connectorKey, array $importedGroups, int $personId): array
    {
        $importedSystemIds = $this->mappingRepo->getSystemIdsForGroups($connectorKey, $importedGroups);
        $importedSystems = $this->getSystemNames($importedSystemIds);

        $allowedSystemIds = $this->getAllowedSystemsForPerson($personId);
        $allowedSystems = $this->getSystemNames($allowedSystemIds);

        $extraAccess = array_diff($importedSystems, $allowedSystems);
        $missingAccess = array_diff($allowedSystems, $importedSystems);

        $issues = [];
        if (!empty($extraAccess)) {
            $issues[] = 'extra_access';
        }
        if (!empty($missingAccess)) {
            $issues[] = 'missing_access';
        }
        if (empty($issues)) {
            $issues[] = 'correct';
        }

        return [
            'allowed_systems' => $allowedSystems,
            'imported_systems' => $importedSystems,
            'extra_access' => array_values($extraAccess),
            'missing_access' => array_values($missingAccess),
            'issues' => $issues,
        ];
    }

    private function getAllowedSystemsForPerson(int $personId): array
    {
        // Get person's job codes
        $jobCodeIds = $this->personJobCodeRepo->listActiveJobCodeIds($personId);
        
        // Get systems for these job codes
        $systemIds = [];
        foreach ($jobCodeIds as $jobCodeId) {
            $systems = $this->jobCodeRepo->getSystemsForJobCode($jobCodeId);
            $systemIds = array_merge($systemIds, array_column($systems, 'system_id'));
        }
        
        return array_unique($systemIds);
    }

    private function getSystemNames(array $systemIds): array
    {
        if (empty($systemIds)) {
            return [];
        }

        $placeholders = str_repeat('?,', count($systemIds) - 1) . '?';
        $stmt = $this->pdo->prepare("SELECT system_name FROM systems WHERE system_id IN ($placeholders)");
        $stmt->execute($systemIds);
        return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'system_name');
    }
}
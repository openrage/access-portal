<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Repositories\DepartmentRepository;
use App\Repositories\PersonJobCodeRepository;
use App\Repositories\PersonRepository;
use App\Repositories\PeopleCustomFieldRepository;

class PersonController extends BaseController
{
    public function index(): Response
    {
        $this->requireHr();

        $pdo        = $this->getPdo();
        $repo       = new PersonRepository($pdo);
        $cfRepo     = new PeopleCustomFieldRepository($pdo);

        $search   = $this->getQuery('search');
        $page     = max(1, (int)$this->getQuery('page'));
        $perPage  = 25;
        $offset   = ($page - 1) * $perPage;

        $rows  = $repo->listActiveWithSearchAndPagination($search, $perPage, $offset);
        $total = $repo->countActiveWithSearch($search);

        // Custom fields marked show_in_list
        $listFields = $cfRepo->listActiveVisibleInList();

        // Attach custom field values to each row
        $personRefNamesById = [];
        if (!empty($listFields) && !empty($rows)) {
            $personIds  = array_column($rows, 'person_id');
            $valueMap   = $cfRepo->getValuesForPersonIds($personIds);
            foreach ($rows as &$row) {
                $row['_custom'] = $valueMap[(int)$row['person_id']] ?? [];
            }
            unset($row);

            // Resolve person-type field values to display names
            $personTypeFieldIds = array_column(
                array_filter($listFields, fn($f) => $f['field_type'] === 'person'),
                'field_id'
            );
            if (!empty($personTypeFieldIds)) {
                $referencedIds = [];
                foreach ($rows as $row) {
                    foreach ($personTypeFieldIds as $fid) {
                        $val = $row['_custom'][(int)$fid] ?? '';
                        if ($val !== '' && is_numeric($val)) {
                            $referencedIds[] = (int)$val;
                        }
                    }
                }
                if (!empty($referencedIds)) {
                    $personRefNamesById = $repo->getNamesByIds(array_unique($referencedIds));
                }
            }
        }

        return $this->render('people/index', [
            'rows'               => $rows,
            'search'             => $search,
            'page'               => $page,
            'totalPages'         => (int)ceil($total / $perPage),
            'total'              => $total,
            'perPage'            => $perPage,
            'offset'             => $offset,
            'listFields'         => $listFields,
            'personRefNamesById' => $personRefNamesById,
        ]);
    }

    public function editForm(): Response
    {
        $this->requireHr();

        $personId = (int)$this->getQuery('person_id');
        if ($personId <= 0) {
            \App\Http\Flash::set('error', 'Invalid person.');
            header("Location: /people");
            exit;
        }

        $pdo      = $this->getPdo();
        $repo     = new PersonRepository($pdo);
        $cfRepo   = new PeopleCustomFieldRepository($pdo);
        $deptRepo = new DepartmentRepository($pdo);
        $pjRepo   = new PersonJobCodeRepository($pdo);

        $person = $repo->findById($personId);
        if (!$person) {
            \App\Http\Flash::set('error', 'Person not found.');
            header("Location: /people");
            exit;
        }

        return $this->render('people/edit', [
            'person'           => $person,
            'fields'           => $cfRepo->getActiveFieldsWithValuesForPerson($personId),
            'departments'      => $deptRepo->listActive(),
            'currentPositions' => $this->resolveJobCodeLabels($pdo, $pjRepo->listActiveJobCodeIds($personId)),
            'activePeople'     => $repo->listActiveForDropdown(),
            'old'              => [],
            'errors'           => [],
        ]);
    }

    public function editSubmit(): Response
    {
        $this->requireHr();
        $this->checkCsrfToken('/people');

        $personId = (int)($_POST['person_id'] ?? 0);
        if ($personId <= 0) {
            \App\Http\Flash::set('error', 'Invalid person.');
            header("Location: /people");
            exit;
        }

        $pdo      = $this->getPdo();
        $repo     = new PersonRepository($pdo);
        $cfRepo   = new PeopleCustomFieldRepository($pdo);
        $deptRepo = new DepartmentRepository($pdo);
        $pjRepo   = new PersonJobCodeRepository($pdo);

        $person = $repo->findById($personId);
        if (!$person) {
            \App\Http\Flash::set('error', 'Person not found.');
            header("Location: /people");
            exit;
        }

        $errors = [];

        // ── Core field validation ────────────────────────────────────────────
        $firstName    = $this->validateRequiredString($errors, 'first_name', 'First Name');
        $lastName     = $this->validateRequiredString($errors, 'last_name',  'Last Name');
        $proxCard     = $this->validateOptionalDigits($errors, 'prox_card_number', 'Prox Card Number', 8);
        $rawDeptId    = (int)($_POST['department_id'] ?? 0);
        $departmentId = $rawDeptId > 0 ? $rawDeptId : null;

        // ── Custom field validation ──────────────────────────────────────────
        $activeFields = $cfRepo->listActive();
        $cfValues     = [];

        foreach ($activeFields as $field) {
            $fid = (int)$field['field_id'];
            $key = 'cf_' . $fid;
            $raw = trim($_POST[$key] ?? '');

            if ($field['is_required'] && $raw === '') {
                $this->addValidationError($errors, $key, $field['field_label'] . ' is required.');
            }

            if ($raw !== '') {
                switch ($field['field_type']) {
                    case 'number':
                        if (!is_numeric($raw)) {
                            $this->addValidationError($errors, $key, $field['field_label'] . ' must be a number.');
                        }
                        break;
                    case 'date':
                        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
                            $this->addValidationError($errors, $key, $field['field_label'] . ' must be a valid date (YYYY-MM-DD).');
                        }
                        break;
                    case 'boolean':
                        if (!in_array($raw, ['1', '0'], true)) {
                            $raw = '0';
                        }
                        break;
                    case 'person':
                        if (!ctype_digit($raw) || (int)$raw <= 0) {
                            $this->addValidationError($errors, $key, $field['field_label'] . ' must be a valid person selection.');
                        }
                        break;
                }
            }

            $cfValues[$fid] = $raw === '' ? null : $raw;
        }

        if (!empty($errors)) {
            return $this->render('people/edit', [
                'person'           => $person,
                'fields'           => $cfRepo->getActiveFieldsWithValuesForPerson($personId),
                'departments'      => $deptRepo->listActive(),
                'currentPositions' => $this->resolveJobCodeLabels($pdo, $pjRepo->listActiveJobCodeIds($personId)),
                'activePeople'     => $repo->listActiveForDropdown(),
                'old'              => $_POST,
                'errors'           => $errors,
            ], 422);
        }

        // ── Persist ──────────────────────────────────────────────────────────
        $repo->updateCoreFields($personId, $firstName, $lastName, $proxCard, $departmentId);

        $cfRepo->setAllValuesForPerson($personId, $cfValues);

        $this->logAction('edit_person', [
            'badge_number'  => $person['badge_number'],
            'first_name'    => $firstName,
            'last_name'     => $lastName,
            'department_id' => $departmentId,
            'prox_card'     => $proxCard,
            'summary'       => "Edited {$firstName} {$lastName} (badge {$person['badge_number']})",
        ]);

        \App\Http\Flash::set('success', "Saved changes for {$firstName} {$lastName}.");
        header("Location: /people");
        exit;
    }

    public function export(): void
    {
        $this->requireHr();

        $pdo    = $this->getPdo();
        $repo   = new PersonRepository($pdo);
        $cfRepo = new PeopleCustomFieldRepository($pdo);

        $search = $this->getQuery('search');
        $rows   = $repo->listActiveWithSearch($search);

        $activeFields = $cfRepo->listActive();

        $headers = ['Badge Number', 'First Name', 'Last Name', 'Department', 'Prox Card', 'Hire Date', 'Positions'];
        foreach ($activeFields as $f) {
            $headers[] = $f['field_label'];
        }

        // Batch-load custom values
        $personIds = array_column($rows, 'person_id');
        $valueMap  = !empty($personIds) ? $cfRepo->getValuesForPersonIds($personIds) : [];

        // Resolve person-type field values to names for export
        $personTypeFieldIds = array_column(
            array_filter($activeFields, fn($f) => $f['field_type'] === 'person'),
            'field_id'
        );
        $exportPersonNamesById = [];
        if (!empty($personTypeFieldIds)) {
            $referencedIds = [];
            foreach ($valueMap as $pValues) {
                foreach ($personTypeFieldIds as $fid) {
                    $val = $pValues[(int)$fid] ?? '';
                    if ($val !== '' && is_numeric($val)) {
                        $referencedIds[] = (int)$val;
                    }
                }
            }
            if (!empty($referencedIds)) {
                $exportPersonNamesById = $repo->getNamesByIds(array_unique($referencedIds));
            }
        }

        $csvRows = [];
        foreach ($rows as $row) {
            $hireDate = '';
            if (!empty($row['hire_date'])) {
                $hireDate = date('Y-m-d', strtotime((string)$row['hire_date']));
            }

            $csvRow = [
                (string)$row['badge_number'],
                (string)$row['first_name'],
                (string)$row['last_name'],
                (string)($row['department_name'] ?? ''),
                (string)($row['prox_card_number'] ?? ''),
                $hireDate,
                (string)($row['positions_display'] ?? ''),
            ];

            $pValues = $valueMap[(int)$row['person_id']] ?? [];
            foreach ($activeFields as $f) {
                $raw = (string)($pValues[(int)$f['field_id']] ?? '');
                if ($f['field_type'] === 'person' && $raw !== '' && isset($exportPersonNamesById[(int)$raw])) {
                    $csvRow[] = $exportPersonNamesById[(int)$raw];
                } else {
                    $csvRow[] = $raw;
                }
            }

            $csvRows[] = $csvRow;
        }

        $this->exportCsv("active-people-" . date('Y-m-d') . ".csv", $headers, $csvRows);
    }

    private function resolveJobCodeLabels(\PDO $pdo, array $jobCodeIds): array
    {
        if (empty($jobCodeIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($jobCodeIds), '?'));
        $stmt = $pdo->prepare(
            "SELECT job_code, COALESCE(description,'') AS description
             FROM job_codes WHERE job_code_id IN ({$placeholders})
             ORDER BY job_code"
        );
        $stmt->execute($jobCodeIds);
        return array_map(
            fn($row) => $row['job_code'] . ($row['description'] ? ' — ' . $row['description'] : ''),
            $stmt->fetchAll()
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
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
        if (!empty($listFields) && !empty($rows)) {
            $personIds  = array_column($rows, 'person_id');
            $valueMap   = $cfRepo->getValuesForPersonIds($personIds);
            foreach ($rows as &$row) {
                $row['_custom'] = $valueMap[(int)$row['person_id']] ?? [];
            }
            unset($row);
        }

        return $this->render('people/index', [
            'rows'        => $rows,
            'search'      => $search,
            'page'        => $page,
            'totalPages'  => (int)ceil($total / $perPage),
            'total'       => $total,
            'perPage'     => $perPage,
            'offset'      => $offset,
            'listFields'  => $listFields,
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

        $pdo    = $this->getPdo();
        $repo   = new PersonRepository($pdo);
        $cfRepo = new PeopleCustomFieldRepository($pdo);

        $person = $repo->findById($personId);
        if (!$person || $person['status'] !== 'active') {
            \App\Http\Flash::set('error', 'Person not found.');
            header("Location: /people");
            exit;
        }

        $fields = $cfRepo->getActiveFieldsWithValuesForPerson($personId);

        return $this->render('people/edit', [
            'person' => $person,
            'fields' => $fields,
            'old'    => [],
            'errors' => [],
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

        $pdo    = $this->getPdo();
        $repo   = new PersonRepository($pdo);
        $cfRepo = new PeopleCustomFieldRepository($pdo);

        $person = $repo->findById($personId);
        if (!$person || $person['status'] !== 'active') {
            \App\Http\Flash::set('error', 'Person not found.');
            header("Location: /people");
            exit;
        }

        $activeFields = $cfRepo->listActive();

        $errors   = [];
        $values   = [];

        foreach ($activeFields as $field) {
            $fid  = (int)$field['field_id'];
            $key  = 'cf_' . $fid;
            $raw  = trim($_POST[$key] ?? '');

            // Validate required
            if ($field['is_required'] && $raw === '') {
                $errors[$key][] = htmlspecialchars($field['field_label']) . ' is required.';
            }

            // Type-specific validation
            if ($raw !== '') {
                switch ($field['field_type']) {
                    case 'number':
                        if (!is_numeric($raw)) {
                            $errors[$key][] = htmlspecialchars($field['field_label']) . ' must be a number.';
                        }
                        break;
                    case 'date':
                        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
                            $errors[$key][] = htmlspecialchars($field['field_label']) . ' must be a valid date (YYYY-MM-DD).';
                        }
                        break;
                    case 'boolean':
                        if (!in_array($raw, ['1', '0'], true)) {
                            $raw = '0';
                        }
                        break;
                }
            }

            $values[$fid] = $raw === '' ? null : $raw;
        }

        if (!empty($errors)) {
            $fields = $cfRepo->getActiveFieldsWithValuesForPerson($personId);
            return $this->render('people/edit', [
                'person' => $person,
                'fields' => $fields,
                'old'    => $_POST,
                'errors' => $errors,
            ], 422);
        }

        $cfRepo->setAllValuesForPerson($personId, $values);

        $this->logAction('update_person_custom_fields', [
            'person_id'    => $personId,
            'badge_number' => $person['badge_number'],
            'first_name'   => $person['first_name'],
            'last_name'    => $person['last_name'],
        ]);

        \App\Http\Flash::set('success', 'Custom fields updated for ' . $person['first_name'] . ' ' . $person['last_name'] . '.');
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

        $headers = ['Badge Number', 'First Name', 'Last Name', 'Prox Card', 'Hire Date', 'Positions'];
        foreach ($activeFields as $f) {
            $headers[] = $f['field_label'];
        }

        // Batch-load custom values
        $personIds = array_column($rows, 'person_id');
        $valueMap  = !empty($personIds) ? $cfRepo->getValuesForPersonIds($personIds) : [];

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
                (string)($row['prox_card_number'] ?? ''),
                $hireDate,
                (string)($row['positions_display'] ?? ''),
            ];

            $pValues = $valueMap[(int)$row['person_id']] ?? [];
            foreach ($activeFields as $f) {
                $csvRow[] = (string)($pValues[(int)$f['field_id']] ?? '');
            }

            $csvRows[] = $csvRow;
        }

        $this->exportCsv("active-people-" . date('Y-m-d') . ".csv", $headers, $csvRows);
    }
}

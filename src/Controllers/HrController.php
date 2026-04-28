<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Security\Session;
use App\Views\View;
use App\Database\Connection;
use App\Repositories\DepartmentRepository;
use App\Repositories\JobCodeRepository;
use App\Repositories\HrRequestRepository;
use App\Repositories\HrRequestPositionRepository;
use App\Repositories\PersonRepository;
use App\Repositories\PersonJobCodeRepository;
use App\Repositories\AuditLogRepository;

class HrController extends BaseController
{

    // ========================
    // HR Requests List
    // ========================
    public function requests(): Response
    {
        $this->requireHr();

        $pdo = $this->getPdo();
        $repo = new HrRequestRepository($pdo);

        $search = $this->getQuery('search');
        $page = max(1, (int)$this->getQuery('page'));
        $perPage = 25;
        $offset = ($page - 1) * $perPage;

        $rows = $repo->listWithSearchAndPagination($search, $perPage, $offset);
        $total = $repo->countWithSearch($search);
        $totalPages = (int)ceil($total / $perPage);

        return $this->render('hr/requests', [
            'rows' => $rows,
            'search' => $search,
            'page' => $page,
            'totalPages' => $totalPages,
            'total' => $total,
            'perPage' => $perPage,
            'offset' => $offset
        ]);
    }

    public function exportRequests(): void
    {
        $this->requireHr();

        $pdo = $this->getPdo();
        $repo = new HrRequestRepository($pdo);

        $search = $this->getQuery('search');

        // Get all matching rows (no pagination for export)
        $rows = $repo->listWithSearch($search);

        $headers = ['ID', 'Type', 'First Name', 'Last Name', 'Positions', 'Badge Number', 'Prox Card', 'Date', 'Status', 'Submitted By', 'Submitted At'];
        $csvRows = [];

        foreach ($rows as $row) {
            $csvRows[] = [
                (string)$row['request_id'],
                (string)$row['request_type'],
                (string)$row['first_name'],
                (string)$row['last_name'],
                (string)($row['positions_display'] ?? ''),
                (string)($row['badge_number'] ?? ''),
                (string)($row['prox_card_number'] ?? ''),
                (string)($row['start_or_effective_date'] ?? ''),
                (string)($row['status'] ?? ''),
                (string)($row['submitted_by'] ?? ''),
                (string)($row['submitted_at'] ?? '')
            ];
        }

        $date = date('Y-m-d');
        $filename = "hr-requests-{$date}.csv";
        $this->exportCsv($filename, $headers, $csvRows);
    }

    // ========================
    // New Hire
    // ========================
    public function newHireForm(): Response
    {
        $this->requireHr();

        $pdo      = $this->getPdo();
        $jcRepo   = new JobCodeRepository($pdo);
        $deptRepo = new DepartmentRepository($pdo);

        return $this->render('hr/new-hire', [
            'jobCodes'       => $jcRepo->listActive(),
            'jobCodesByDept' => $jcRepo->getAllGroupedByDepartment(),
            'departments'    => $deptRepo->listActive(),
            'old'            => ['department_ids' => []],
            'errors'         => [],
        ]);
    }

    public function newHireSubmit(): Response
    {
        $this->requireHr();

        $this->checkCsrfToken('/hr/new-hire');

        $errors     = [];
        $rawDeptIds = array_values(array_filter(
            array_map('intval', (array)($_POST['department_ids'] ?? [])),
            fn($id) => $id > 0
        ));
        $old = [
            'first_name'       => $this->getPost('first_name'),
            'last_name'        => $this->getPost('last_name'),
            'badge_number'     => $this->getPost('badge_number'),
            'prox_card_number' => $this->getPost('prox_card_number'),
            'effective_date'   => $this->getPost('effective_date'),
            'notes'            => trim($_POST['notes'] ?? ''),
            'job_codes'        => $this->getPostArray('job_codes'),
            'department_ids'   => $rawDeptIds,
        ];

        $jobCodeIds    = $this->validateJobCodes($errors);
        $firstName     = $this->validateRequiredString($errors, 'first_name', 'First Name');
        $lastName      = $this->validateRequiredString($errors, 'last_name', 'Last Name');
        $badgeNumber   = $this->validateRequiredDigits($errors, 'badge_number', 'Badge Number', 7);
        $proxCardNumber = $this->validateRequiredDigits($errors, 'prox_card_number', 'Prox Card Number', 8);
        $effectiveDate = $this->validateRequiredDate($errors, 'effective_date', 'Start Date');
        // Save the first selected department to the person record
        $departmentId = !empty($rawDeptIds) ? $rawDeptIds[0] : null;

        if (!empty($errors)) {
            \App\Http\Flash::set('error', 'Please fix the errors below.');

            $pdo      = $this->getPdo();
            $jcRepo   = new JobCodeRepository($pdo);
            $deptRepo = new DepartmentRepository($pdo);

            return $this->render('hr/new-hire', [
                'jobCodes'       => $jcRepo->listActive(),
                'jobCodesByDept' => $jcRepo->getAllGroupedByDepartment(),
                'departments'    => $deptRepo->listActive(),
                'old'            => $old,
                'errors'         => $errors,
            ]);
        }

        $data = [
            "request_type" => "new_hire",
            "first_name" => $firstName,
            "last_name" => $lastName,
            "badge_number" => $badgeNumber,
            "prox_card_number" => $proxCardNumber,
            "effective_date" => $effectiveDate,
            "notes" => $old['notes'],
            "submitted_by" => (Session::user()["username"] ?? "unknown"),
        ];

        $pdo = $this->getPdo();

        $personRepo = new PersonRepository($pdo);
        $pjRepo = new PersonJobCodeRepository($pdo);
        $reqRepo = new HrRequestRepository($pdo);
        $posRepo = new HrRequestPositionRepository($pdo);

        $pdo->beginTransaction();
        try {
            $personId = $personRepo->upsertActive(
                $data["badge_number"],
                $data["first_name"],
                $data["last_name"],
                $data["prox_card_number"]
            );

            if ($departmentId !== null) {
                $personRepo->setDepartment($personId, $departmentId);
            }

            $pjRepo->setActiveJobCodes($personId, $jobCodeIds, $data["effective_date"]);

            $reqId = $reqRepo->create($data, []);
            $posRepo->insertPositions($reqId, $jobCodeIds, "requested");

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $this->logAction('new_hire', [
            'badge_number' => $badgeNumber,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'prox_card_number' => $proxCardNumber,
            'effective_date' => $effectiveDate,
            'notes' => $old['notes'],
        ]);

        $this->sendHrNotification('new_hire', [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'badge_number' => $badgeNumber,
            'prox_card_number' => $proxCardNumber,
            'effective_date' => $effectiveDate,
            'submitted_by' => (Session::user()["username"] ?? "unknown"),
            'job_codes' => $jobCodeIds,
            'notes' => $old['notes'],
        ]);

        \App\Http\Flash::set('success', 'New Hire request submitted successfully.');
        header("Location: /hr/requests");
        exit;
    }

    public function transferForm(): Response
    {
        $u = $this->requireHr();

        $badge = trim($_GET["badge"] ?? "");
        if ($badge === "") {
            return new Response(400, ["Content-Type" => "text/plain; charset=utf-8"], "Badge is required\n");
        }

        $pdo = $this->getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo = new PersonJobCodeRepository($pdo);
        $jcRepo = new JobCodeRepository($pdo);
        $deptRepo = new DepartmentRepository($pdo);

        $person = $personRepo->findByBadge($badge);
        if (!$person) {
            return new Response(404, ["Content-Type" => "text/plain; charset=utf-8"], "Person not found\n");
        }

        $personId = (int)$person["person_id"];
        $currentIds = $pjRepo->listActiveJobCodeIds($personId);

        $jobCodes = $jcRepo->listActive();
        $curDesc = $this->buildJobCodeDescriptions($jobCodes, $currentIds);

        $proxCard = (string)($person["prox_card_number"] ?? "");
        $badge = (string)$person["badge_number"];

        return $this->render('hr/transfer', [
            'person'         => $person,
            'curDesc'        => $curDesc,
            'jobCodes'       => $jobCodes,
            'jobCodesByDept' => $jcRepo->getAllGroupedByDepartment(),
            'departments'    => $deptRepo->listActive(),
            'old'            => [
                'prox_card_number' => $proxCard,
                'badge_number'     => $badge,
                'effective_date'   => '',
                'notes'            => '',
                'job_codes'        => [],
                // Pre-select current department so job codes are pre-filtered
                'department_ids'   => $person['department_id'] ? [(int)$person['department_id']] : [],
            ],
            'errors'   => [],
            'badge'    => $badge,
            'proxCard' => $proxCard,
        ]);
    }

    public function transferSubmit(): Response
    {
        $u = $this->requireHr();

        $badge = trim($_POST["badge_number"] ?? "");
        $this->checkCsrfToken('/hr/transfer?badge=' . urlencode($badge));

        $errors     = [];
        $rawDeptIds = array_values(array_filter(
            array_map('intval', (array)($_POST['department_ids'] ?? [])),
            fn($id) => $id > 0
        ));
        $old = [
            'badge_number'     => $badge,
            'effective_date'   => $this->getPost('effective_date'),
            'prox_card_number' => $this->getPost('prox_card_number'),
            'notes'            => trim($_POST['notes'] ?? ''),
            'job_codes'        => $this->getPostArray('job_codes'),
            'department_ids'   => $rawDeptIds,
        ];

        $badgeNumber    = $this->validateRequiredDigits($errors, 'badge_number', 'Badge Number', 7);
        $effectiveDate  = $this->validateRequiredDate($errors, 'effective_date', 'Effective Date');
        $proxCardNumber = $this->validateRequiredDigits($errors, 'prox_card_number', 'Prox Card Number', 8);
        $newIds         = $this->validateJobCodes($errors);

        $pdo        = $this->getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo     = new PersonJobCodeRepository($pdo);
        $jcRepo     = new JobCodeRepository($pdo);
        $deptRepo   = new DepartmentRepository($pdo);

        $person = $personRepo->findByBadge($badge);
        if (!$person) {
            \App\Http\Flash::set('error', 'Person not found. Please start again.');
            header("Location: /people");
            exit;
        }

        // Save first checked department; if none checked, keep the person's current one
        $departmentId = !empty($rawDeptIds)
            ? $rawDeptIds[0]
            : ($person['department_id'] ? (int)$person['department_id'] : null);

        if (!empty($errors)) {
            \App\Http\Flash::set('error', 'Please fix the errors below.');

            $jobCodes = $jcRepo->listActive();
            $currentIds = $pjRepo->listActiveJobCodeIds((int)$person['person_id']);
            $curDesc = $this->buildJobCodeDescriptions($jobCodes, $currentIds);

            return $this->render('hr/transfer', [
                'person'         => $person,
                'curDesc'        => $curDesc,
                'jobCodes'       => $jobCodes,
                'jobCodesByDept' => $jcRepo->getAllGroupedByDepartment(),
                'departments'    => $deptRepo->listActive(),
                'old'            => $old,    // contains department_ids[]
                'errors'         => $errors,
                'badge'          => (string)$person['badge_number'],
                'proxCard'       => $old['prox_card_number'],
            ], 422);
        }

        $personId = (int)$person['person_id'];
        $currentIds = $pjRepo->listActiveJobCodeIds($personId);
        $add = array_values(array_diff($newIds, $currentIds));
        $remove = array_values(array_diff($currentIds, $newIds));

        $reqRepo = new HrRequestRepository($pdo);
        $posRepo = new HrRequestPositionRepository($pdo);

        $pdo->beginTransaction();
        try {
            $reqId = $reqRepo->create([
                "request_type" => "transfer",
                "first_name" => $person["first_name"],
                "last_name" => $person["last_name"],
                "badge_number" => $badgeNumber,
                "prox_card_number" => $proxCardNumber,
                "effective_date" => $effectiveDate,
                "notes" => $old['notes'],
                "submitted_by" => ($u["username"] ?? "unknown"),
            ], []);

            $posRepo->insertPositions($reqId, $currentIds, "current");
            $posRepo->insertPositions($reqId, $newIds, "requested");
            $posRepo->insertPositions($reqId, $add, "add");
            $posRepo->insertPositions($reqId, $remove, "remove");

            $personRepo->upsertActive($badgeNumber, $person["first_name"], $person["last_name"], $proxCardNumber);
            $personRepo->setDepartment($personId, $departmentId);
            $pjRepo->setActiveJobCodes($personId, $newIds, $effectiveDate);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $this->logAction('transfer', [
            'badge_number' => $badgeNumber,
            'first_name' => $person["first_name"],
            'last_name' => $person["last_name"],
            'prox_card_number' => $proxCardNumber,
            'effective_date' => $effectiveDate,
            'notes' => $old['notes'],
        ]);

        $this->sendHrNotification('transfer', [
            'first_name' => $person["first_name"],
            'last_name' => $person["last_name"],
            'badge_number' => $badgeNumber,
            'prox_card_number' => $proxCardNumber,
            'effective_date' => $effectiveDate,
            'submitted_by' => ($u["username"] ?? "unknown"),
            'old_job_codes' => $currentIds,
            'job_codes' => $newIds,
            'notes' => $old['notes'],
        ]);

        \App\Http\Flash::set('success', 'Transfer request submitted successfully.');
        header("Location: /hr/requests");
        exit;
    }

    public function terminationForm(): Response
    {
        $this->requireHr();

        $badge = trim($_GET["badge"] ?? "");
        if ($badge === "") {
            return new Response(400, ["Content-Type" => "text/plain; charset=utf-8"], "Badge is required\n");
        }

        $pdo = $this->getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo = new PersonJobCodeRepository($pdo);
        $jcRepo = new JobCodeRepository($pdo);

        $person = $personRepo->findByBadge($badge);
        if (!$person) {
            return new Response(404, ["Content-Type" => "text/plain; charset=utf-8"], "Person not found\n");
        }

        $personId = (int)$person["person_id"];
        $currentIds = $pjRepo->listActiveJobCodeIds($personId);

        $jobCodes = $jcRepo->listActive();
        $curDesc = $this->buildJobCodeDescriptions($jobCodes, $currentIds);

        $proxCard = (string)($person["prox_card_number"] ?? "");
        $badge = (string)$person["badge_number"];

        return $this->render('hr/termination', [
            'person' => $person,
            'curDesc' => $curDesc,
            'proxCard' => $proxCard,
            'badge' => $badge,
            'old' => [
                'effective_date' => '',
                'prox_card_number' => $proxCard,
                'notes' => ''
            ],
            'errors' => []
        ]);
    }

    public function terminationSubmit(): Response
    {
        $u = $this->requireHr();

        $badge = trim($_POST["badge_number"] ?? "");
        $this->checkCsrfToken('/hr/termination?badge=' . urlencode($badge));

        $errors = [];
        $old = [
            'badge_number' => $badge,
            'effective_date' => $this->getPost('effective_date'),
            'prox_card_number' => $this->getPost('prox_card_number'),
            'notes' => trim($_POST['notes'] ?? ''),
        ];

        $badgeNumber = $this->validateRequiredDigits($errors, 'badge_number', 'Badge Number', 7);
        $effectiveDate = $this->validateRequiredDate($errors, 'effective_date', 'Termination Date');
        $proxCardNumber = $this->validateOptionalDigits($errors, 'prox_card_number', 'Prox Card Number', 8);

        $pdo = $this->getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo = new PersonJobCodeRepository($pdo);
        $jcRepo = new JobCodeRepository($pdo);

        $person = $personRepo->findByBadge($badge);
        if (!$person) {
            \App\Http\Flash::set('error', 'Person not found. Please start again.');
            header("Location: /people");
            exit;
        }

        if (!empty($errors)) {
            \App\Http\Flash::set('error', 'Please fix the errors below.');

            $jobCodes = $jcRepo->listActive();
            $currentIds = $pjRepo->listActiveJobCodeIds((int)$person['person_id']);
            $curDesc = $this->buildJobCodeDescriptions($jobCodes, $currentIds);

            return $this->render('hr/termination', [
                'person' => $person,
                'curDesc' => $curDesc,
                'proxCard' => $old['prox_card_number'],
                'badge' => (string)$person['badge_number'],
                'old' => $old,
                'errors' => $errors
            ], 422);
        }

        $personId = (int)$person['person_id'];
        $currentIds = $pjRepo->listActiveJobCodeIds($personId);

        $reqRepo = new HrRequestRepository($pdo);
        $posRepo = new HrRequestPositionRepository($pdo);

        $pdo->beginTransaction();
        try {
            $reqId = $reqRepo->create([
                "request_type" => "termination",
                "first_name" => $person["first_name"],
                "last_name" => $person["last_name"],
                "badge_number" => $badgeNumber,
                "prox_card_number" => $proxCardNumber,
                "effective_date" => $effectiveDate,
                "notes" => $old['notes'],
                "submitted_by" => ($u["username"] ?? "unknown"),
            ], []);

            $posRepo->insertPositions($reqId, $currentIds, "current");
            $posRepo->insertPositions($reqId, $currentIds, "remove");

            $personRepo->setTerminated($personId);
            $pjRepo->endAll($personId, $effectiveDate);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $this->logAction('termination', [
            'badge_number' => $badgeNumber,
            'first_name' => $person["first_name"],
            'last_name' => $person["last_name"],
            'prox_card_number' => $proxCardNumber,
            'effective_date' => $effectiveDate,
            'notes' => $old['notes'],
        ]);

        $this->sendHrNotification('termination', [
            'first_name' => $person["first_name"],
            'last_name' => $person["last_name"],
            'badge_number' => $badgeNumber,
            'prox_card_number' => $proxCardNumber,
            'effective_date' => $effectiveDate,
            'submitted_by' => ($u["username"] ?? "unknown"),
            'job_codes' => $currentIds,
            'notes' => $old['notes'],
        ]);

        \App\Http\Flash::set('success', 'Termination request submitted successfully.');
        header("Location: /hr/requests");
        exit;
    }

    // ========================
    // Terminated People List
    // ========================
    public function terminatedPeople(): Response
    {
        $this->requireHr();

        $pdo = $this->getPdo();
        $repo = new PersonRepository($pdo);

        $search = $this->getQuery('search');
        $page = max(1, (int)$this->getQuery('page'));
        $perPage = 25;
        $offset = ($page - 1) * $perPage;

        $rows = $repo->listTerminatedWithSearchAndPagination($search, $perPage, $offset);
        $total = $repo->countTerminatedWithSearch($search);
        $totalPages = (int)ceil($total / $perPage);

        return $this->render('hr/terminated-people', [
            'rows' => $rows,
            'search' => $search,
            'page' => $page,
            'totalPages' => $totalPages,
            'total' => $total,
            'perPage' => $perPage,
            'offset' => $offset
        ]);
    }

    // ========================
    // Rehire
    // ========================
    public function rehireForm(): Response
    {
        $this->requireHr();

        $badge = trim($_GET["badge"] ?? "");
        if ($badge === "") {
            return new Response(400, ["Content-Type" => "text/plain; charset=utf-8"], "Badge is required\n");
        }

        $pdo = $this->getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo = new PersonJobCodeRepository($pdo);
        $jcRepo = new JobCodeRepository($pdo);

        $person = $personRepo->findByBadge($badge);
        if (!$person) {
            return new Response(404, ["Content-Type" => "text/plain; charset=utf-8"], "Person not found\n");
        }

        // Verify person is terminated
        if ($person['status'] !== 'terminated') {
            return new Response(400, ["Content-Type" => "text/plain; charset=utf-8"], "Only terminated employees can be rehired\n");
        }

        $personId = (int)$person["person_id"];
        $currentIds = $pjRepo->listActiveJobCodeIds($personId);

        $jobCodes = $jcRepo->listActive();
        $curDesc = $this->buildJobCodeDescriptions($jobCodes, $currentIds);

        $proxCard = (string)($person["prox_card_number"] ?? "");
        $badge = (string)$person["badge_number"];

        return $this->render('hr/rehire', [
            'person' => $person,
            'curDesc' => $curDesc,
            'jobCodes' => $jobCodes,
            'old' => [
                'prox_card_number' => $proxCard,
                'badge_number' => $badge,
                'effective_date' => '',
                'notes' => '',
                'job_codes' => $currentIds
            ],
            'errors' => [],
            'badge' => $badge,
            'proxCard' => $proxCard,
        ]);
    }

    public function rehireSubmit(): Response
    {
        $u = $this->requireHr();

        $badge = trim($_POST["badge_number"] ?? "");
        $this->checkCsrfToken('/hr/rehire?badge=' . urlencode($badge));

        $errors = [];
        $old = [
            'badge_number' => $badge,
            'first_name' => $this->getPost('first_name'),
            'last_name' => $this->getPost('last_name'),
            'effective_date' => $this->getPost('effective_date'),
            'prox_card_number' => $this->getPost('prox_card_number'),
            'notes' => trim($_POST['notes'] ?? ''),
            'job_codes' => $this->getPostArray('job_codes'),
        ];

        $badgeNumber = $this->validateRequiredDigits($errors, 'badge_number', 'Badge Number', 7);
        $firstName = $this->validateRequiredString($errors, 'first_name', 'First Name');
        $lastName = $this->validateRequiredString($errors, 'last_name', 'Last Name');
        $effectiveDate = $this->validateRequiredDate($errors, 'effective_date', 'Effective Date');
        $proxCardNumber = $this->validateRequiredDigits($errors, 'prox_card_number', 'Prox Card Number', 8);
        $newIds = $this->validateJobCodes($errors);

        $pdo = $this->getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo = new PersonJobCodeRepository($pdo);
        $jcRepo = new JobCodeRepository($pdo);

        $person = $personRepo->findByBadge($badge);
        if (!$person) {
            \App\Http\Flash::set('error', 'Person not found. Please start again.');
            header("Location: /hr/terminated-people");
            exit;
        }

        // Verify person is still terminated
        if ($person['status'] !== 'terminated') {
            \App\Http\Flash::set('error', 'This employee is not terminated. Cannot rehire.');
            header("Location: /hr/terminated-people");
            exit;
        }

        if (!empty($errors)) {
            \App\Http\Flash::set('error', 'Please fix the errors below.');

            $jobCodes = $jcRepo->listActive();
            $currentIds = $pjRepo->listActiveJobCodeIds((int)$person['person_id']);
            $curDesc = $this->buildJobCodeDescriptions($jobCodes, $currentIds);

            return $this->render('hr/rehire', [
                'person' => $person,
                'curDesc' => $curDesc,
                'jobCodes' => $jobCodes,
                'old' => $old,
                'errors' => $errors,
                'badge' => (string)$person['badge_number'],
                'proxCard' => $old['prox_card_number'],
            ], 422);
        }

        $personId = (int)$person['person_id'];

        $reqRepo = new HrRequestRepository($pdo);
        $posRepo = new HrRequestPositionRepository($pdo);

        $pdo->beginTransaction();
        try {
            // Reactivate person with same badge number, update prox card
            $personRepo->upsertActive($badgeNumber, $firstName, $lastName, $proxCardNumber);

            // Set active job codes
            $pjRepo->setActiveJobCodes($personId, $newIds, $effectiveDate);

            // Create rehire HR request
            $reqId = $reqRepo->create([
                "request_type" => "rehire",
                "first_name" => $firstName,
                "last_name" => $lastName,
                "badge_number" => $badgeNumber,
                "prox_card_number" => $proxCardNumber,
                "effective_date" => $effectiveDate,
                "notes" => $old['notes'],
                "submitted_by" => ($u["username"] ?? "unknown"),
            ], []);

            // Log positions
            $posRepo->insertPositions($reqId, $newIds, "requested");

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $this->logAction('rehire', [
            'badge_number' => $badgeNumber,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'prox_card_number' => $proxCardNumber,
            'effective_date' => $effectiveDate,
            'notes' => $old['notes'],
        ]);

        $this->sendHrNotification('rehire', [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'badge_number' => $badgeNumber,
            'prox_card_number' => $proxCardNumber,
            'effective_date' => $effectiveDate,
            'submitted_by' => ($u["username"] ?? "unknown"),
            'job_codes' => $newIds,
            'notes' => $old['notes'],
        ]);

        \App\Http\Flash::set('success', 'Rehire request submitted successfully.');
        header("Location: /hr/requests");
        exit;
    }

    public function auditLog(): Response
    {
        $this->requireHr();

        $pdo = $this->getPdo();
        $auditRepo = new AuditLogRepository($pdo);
        $logs = $auditRepo->getRecent(100);

        return $this->render('hr/audit-log', [
            'logs' => $logs
        ]);
    }

    public function exportAuditLog(): void
    {
        $this->requireHr();

        $pdo = $this->getPdo();
        $auditRepo = new AuditLogRepository($pdo);
        $logs = $auditRepo->getRecent(10000); // Export more for audit log

        $headers = ['Time', 'User', 'Action', 'Badge Number', 'Summary', 'Details (JSON)', 'IP Address'];
        $csvRows = [];

        foreach ($logs as $log) {
            $decoded = json_decode((string)($log['details'] ?? '{}'), true) ?? [];
            $summary = $decoded['summary'] ?? '';
            $csvRows[] = [
                (string)$log['created_at'],
                (string)$log['username'],
                (string)$log['action'],
                (string)($log['badge_number'] ?? ''),
                $summary,
                (string)$log['details'],
                (string)$log['ip_address'],
            ];
        }

        $date = date('Y-m-d');
        $filename = "audit-log-{$date}.csv";
        $this->exportCsv($filename, $headers, $csvRows);
    }
}

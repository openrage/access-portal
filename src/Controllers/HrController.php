<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Security\Session;
use App\Views\View;
use App\Database\Connection;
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
        Session::requireRole("hr");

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
        Session::requireRole("hr");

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
        Session::requireRole("hr");

        $pdo = $this->getPdo();
        $jcRepo = new JobCodeRepository($pdo);
        $jobCodes = $jcRepo->listActive();

        return $this->render('hr/new-hire', [
            'jobCodes' => $jobCodes,
            'old' => [],
            'errors' => []
        ]);
    }

    public function newHireSubmit(): Response
    {
        Session::requireRole("hr");

        $this->checkCsrfToken('/hr/new-hire');

        $errors = [];
        $old = [
            'first_name' => $this->getPost('first_name'),
            'last_name' => $this->getPost('last_name'),
            'badge_number' => $this->getPost('badge_number'),
            'prox_card_number' => $this->getPost('prox_card_number'),
            'effective_date' => $this->getPost('effective_date'),
            'notes' => trim($_POST['notes'] ?? ''),
            'job_codes' => $this->getPostArray('job_codes'),
        ];

        $jobCodeIds = $this->validateJobCodes($errors);
        $firstName = $this->validateRequiredString($errors, 'first_name', 'First Name');
        $lastName = $this->validateRequiredString($errors, 'last_name', 'Last Name');
        $badgeNumber = $this->validateRequiredDigits($errors, 'badge_number', 'Badge Number', 7);
        $proxCardNumber = $this->validateRequiredDigits($errors, 'prox_card_number', 'Prox Card Number', 8);
        $effectiveDate = $this->validateRequiredDate($errors, 'effective_date', 'Start Date');

        if (!empty($errors)) {
            \App\Http\Flash::set('error', 'Please fix the errors below.');

            $pdo = $this->getPdo();
            $jcRepo = new JobCodeRepository($pdo);
            $jobCodes = $jcRepo->listActive();

            return $this->render('hr/new-hire', [
                'jobCodes' => $jobCodes,
                'old' => $old,
                'errors' => $errors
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

        \App\Http\Flash::set('success', 'New Hire request submitted successfully.');
        header("Location: /hr/requests");
        exit;
    }

    public function transferForm(): Response
    {
        $requireHrOrAdmin = function () {
            $u = Session::user();
            $roles = $u["roles"] ?? [];
            if (!$u || !is_array($roles) || (!in_array("hr", $roles, true) && !in_array("admin", $roles, true))) {
                http_response_code(403);
                echo "403 Forbidden\n";
                exit;
            }
            return $u;
        };
        $requireHrOrAdmin();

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
        $descMap = [];
        foreach ($jobCodes as $jc) {
            $descMap[(int)$jc["job_code_id"]] = $jc["description"] ?: "(No description)";
        }

        $curDesc = [];
        foreach ($currentIds as $jid) {
            if (isset($descMap[$jid])) {
                $curDesc[] = $descMap[$jid];
            }
        }

        $proxPrefill = htmlspecialchars((string)($person["prox_card_number"] ?? ""));
        $badgeEsc = htmlspecialchars((string)$person["badge_number"]);

        return $this->render('hr/transfer', [
            'person' => $person,
            'curDesc' => $curDesc,
            'jobCodes' => $jobCodes,
            'old' => [
                'prox_card_number' => $proxPrefill,
                'badge_number' => $badgeEsc,
                'effective_date' => '',
                'notes' => '',
                'job_codes' => []
            ],
            'errors' => [],
            'badgeEsc' => $badgeEsc
        ]);
    }

    public function transferSubmit(): Response
    {
        $requireHrOrAdmin = function () {
            $u = Session::user();
            $roles = $u["roles"] ?? [];
            if (!$u || !is_array($roles) || (!in_array("hr", $roles, true) && !in_array("admin", $roles, true))) {
                http_response_code(403);
                echo "403 Forbidden\n";
                exit;
            }
            return $u;
        };
        $u = $requireHrOrAdmin();

        $badge = trim($_POST["badge_number"] ?? "");
        $this->checkCsrfToken('/hr/transfer?badge=' . urlencode($badge));

        $errors = [];
        $old = [
            'badge_number' => $badge,
            'effective_date' => $this->getPost('effective_date'),
            'prox_card_number' => $this->getPost('prox_card_number'),
            'notes' => trim($_POST['notes'] ?? ''),
            'job_codes' => $this->getPostArray('job_codes'),
        ];

        $badgeNumber = $this->validateRequiredDigits($errors, 'badge_number', 'Badge Number', 7);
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
            header("Location: /people");
            exit;
        }

        if (!empty($errors)) {
            \App\Http\Flash::set('error', 'Please fix the errors below.');

            $jobCodes = $jcRepo->listActive();
            $currentIds = $pjRepo->listActiveJobCodeIds((int)$person['person_id']);
            $descMap = [];
            foreach ($jobCodes as $jc) {
                $descMap[(int)$jc['job_code_id']] = $jc['description'] ?: '(No description)';
            }
            $curDesc = [];
            foreach ($currentIds as $jid) {
                if (isset($descMap[$jid])) {
                    $curDesc[] = $descMap[$jid];
                }
            }

            $badgeEsc = htmlspecialchars((string)$person['badge_number']);

            return $this->render('hr/transfer', [
                'person' => $person,
                'curDesc' => $curDesc,
                'jobCodes' => $jobCodes,
                'old' => $old,
                'errors' => $errors,
                'badgeEsc' => $badgeEsc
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

        \App\Http\Flash::set('success', 'Transfer request submitted successfully.');
        header("Location: /hr/requests");
        exit;
    }

    public function terminationForm(): Response
    {
        $requireHrOrAdmin = function () {
            $u = Session::user();
            $roles = $u["roles"] ?? [];
            if (!$u || !is_array($roles) || (!in_array("hr", $roles, true) && !in_array("admin", $roles, true))) {
                http_response_code(403);
                echo "403 Forbidden\n";
                exit;
            }
            return $u;
        };
        $requireHrOrAdmin();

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
        $descMap = [];
        foreach ($jobCodes as $jc) {
            $descMap[(int)$jc["job_code_id"]] = $jc["description"] ?: "(No description)";
        }

        $curDesc = [];
        foreach ($currentIds as $jid) {
            if (isset($descMap[$jid])) {
                $curDesc[] = $descMap[$jid];
            }
        }

        $proxPrefill = htmlspecialchars((string)($person["prox_card_number"] ?? ""));
        $badgeEsc = htmlspecialchars((string)$person["badge_number"]);

        return $this->render('hr/termination', [
            'person' => $person,
            'curDesc' => $curDesc,
            'proxPrefill' => $proxPrefill,
            'badgeEsc' => $badgeEsc,
            'old' => [
                'effective_date' => '',
                'prox_card_number' => $proxPrefill,
                'notes' => ''
            ],
            'errors' => []
        ]);
    }

    public function terminationSubmit(): Response
    {
        $requireHrOrAdmin = function () {
            $u = Session::user();
            $roles = $u["roles"] ?? [];
            if (!$u || !is_array($roles) || (!in_array("hr", $roles, true) && !in_array("admin", $roles, true))) {
                http_response_code(403);
                echo "403 Forbidden
";
                exit;
            }
            return $u;
        };
        $u = $requireHrOrAdmin();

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
            $descMap = [];
            foreach ($jobCodes as $jc) {
                $descMap[(int)$jc['job_code_id']] = $jc['description'] ?: '(No description)';
            }

            $curDesc = [];
            foreach ($currentIds as $jid) {
                if (isset($descMap[$jid])) {
                    $curDesc[] = $descMap[$jid];
                }
            }

            $proxPrefill = htmlspecialchars((string)($person['prox_card_number'] ?? ''));
            $badgeEsc = htmlspecialchars((string)$person['badge_number']);

            return $this->render('hr/termination', [
                'person' => $person,
                'curDesc' => $curDesc,
                'proxPrefill' => $proxPrefill,
                'badgeEsc' => $badgeEsc,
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

        \App\Http\Flash::set('success', 'Termination request submitted successfully.');
        header("Location: /hr/requests");
        exit;
    }

    // ========================
    // Terminated People List
    // ========================
    public function terminatedPeople(): Response
    {
        $requireHrOrAdmin = function () {
            $u = Session::user();
            $roles = $u["roles"] ?? [];
            if (!$u || !is_array($roles) || (!in_array("hr", $roles, true) && !in_array("admin", $roles, true))) {
                http_response_code(403);
                echo "403 Forbidden\n";
                exit;
            }
            return $u;
        };
        $requireHrOrAdmin();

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
        $requireHrOrAdmin = function () {
            $u = Session::user();
            $roles = $u["roles"] ?? [];
            if (!$u || !is_array($roles) || (!in_array("hr", $roles, true) && !in_array("admin", $roles, true))) {
                http_response_code(403);
                echo "403 Forbidden\n";
                exit;
            }
            return $u;
        };
        $requireHrOrAdmin();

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
        $descMap = [];
        foreach ($jobCodes as $jc) {
            $descMap[(int)$jc["job_code_id"]] = $jc["description"] ?: "(No description)";
        }

        $curDesc = [];
        foreach ($currentIds as $jid) {
            if (isset($descMap[$jid])) {
                $curDesc[] = $descMap[$jid];
            }
        }

        $proxPrefill = htmlspecialchars((string)($person["prox_card_number"] ?? ""));
        $badgeEsc = htmlspecialchars((string)$person["badge_number"]);

        return $this->render('hr/rehire', [
            'person' => $person,
            'curDesc' => $curDesc,
            'jobCodes' => $jobCodes,
            'old' => [
                'prox_card_number' => $proxPrefill,
                'badge_number' => $badgeEsc,
                'effective_date' => '',
                'notes' => '',
                'job_codes' => $currentIds
            ],
            'errors' => [],
            'badgeEsc' => $badgeEsc
        ]);
    }

    public function rehireSubmit(): Response
    {
        $requireHrOrAdmin = function () {
            $u = Session::user();
            $roles = $u["roles"] ?? [];
            if (!$u || !is_array($roles) || (!in_array("hr", $roles, true) && !in_array("admin", $roles, true))) {
                http_response_code(403);
                echo "403 Forbidden\n";
                exit;
            }
            return $u;
        };
        $u = $requireHrOrAdmin();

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
            $descMap = [];
            foreach ($jobCodes as $jc) {
                $descMap[(int)$jc['job_code_id']] = $jc['description'] ?: '(No description)';
            }

            $curDesc = [];
            foreach ($currentIds as $jid) {
                if (isset($descMap[$jid])) {
                    $curDesc[] = $descMap[$jid];
                }
            }

            $badgeEsc = htmlspecialchars((string)$person['badge_number']);

            return $this->render('hr/rehire', [
                'person' => $person,
                'curDesc' => $curDesc,
                'jobCodes' => $jobCodes,
                'old' => $old,
                'errors' => $errors,
                'badgeEsc' => $badgeEsc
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

        \App\Http\Flash::set('success', 'Rehire request submitted successfully.');
        header("Location: /hr/requests");
        exit;
    }

    public function auditLog(): Response
    {
        $requireHrOrAdmin = function () {
            $u = Session::user();
            $roles = $u["roles"] ?? [];
            if (!$u || !is_array($roles) || (!in_array("hr", $roles, true) && !in_array("admin", $roles, true))) {
                http_response_code(403);
                echo "403 Forbidden\n";
                exit;
            }
            return $u;
        };
        $requireHrOrAdmin();

        $pdo = $this->getPdo();
        $auditRepo = new AuditLogRepository($pdo);
        $logs = $auditRepo->getRecent(100);

        return $this->render('hr/audit-log', [
            'logs' => $logs
        ]);
    }

    public function exportAuditLog(): void
    {
        $requireHrOrAdmin = function () {
            $u = Session::user();
            $roles = $u["roles"] ?? [];
            if (!$u || !is_array($roles) || (!in_array("hr", $roles, true) && !in_array("admin", $roles, true))) {
                http_response_code(403);
                echo "403 Forbidden\n";
                exit;
            }
            return $u;
        };
        $requireHrOrAdmin();

        $pdo = $this->getPdo();
        $auditRepo = new AuditLogRepository($pdo);
        $logs = $auditRepo->getRecent(10000); // Export more for audit log

        $headers = ['Time', 'User', 'Action', 'Badge Number', 'Details', 'IP Address'];
        $csvRows = [];

        foreach ($logs as $log) {
            $csvRows[] = [
                (string)$log['created_at'],
                (string)$log['username'],
                (string)$log['action'],
                (string)($log['badge_number'] ?? ''),
                (string)$log['details'],
                (string)$log['ip_address']
            ];
        }

        $date = date('Y-m-d');
        $filename = "audit-log-{$date}.csv";
        $this->exportCsv($filename, $headers, $csvRows);
    }
}

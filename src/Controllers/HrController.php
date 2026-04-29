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
use App\Repositories\HrRequestActionRepository;
use App\Repositories\HrRequestSystemActionRepository;
use App\Repositories\PersonRepository;
use App\Repositories\PersonJobCodeRepository;
use App\Repositories\AuditLogRepository;

class HrController extends BaseController
{
    // ──────────────────────────────────────────────────────────────
    // HR Requests List
    // ──────────────────────────────────────────────────────────────

    public function requests(): Response
    {
        $this->requireHr();

        $pdo  = $this->getPdo();
        $repo = new HrRequestRepository($pdo);

        // Auto-flag any overdue terminations / never-started requests
        $repo->checkAndFlagOverdue();

        $search   = $this->getQuery('search');
        $page     = max(1, (int)$this->getQuery('page'));
        $perPage  = 25;
        $offset   = ($page - 1) * $perPage;

        $rows       = $repo->listWithSearchAndPagination($search, $perPage, $offset);
        $total      = $repo->countWithSearch($search);
        $totalPages = (int)ceil($total / $perPage);

        // Upcoming deadlines banner (within 24 h)
        $upcomingDeadlines = $repo->getUpcomingDeadlines(24);

        return $this->render('hr/requests', [
            'rows'              => $rows,
            'search'            => $search,
            'page'              => $page,
            'totalPages'        => $totalPages,
            'total'             => $total,
            'perPage'           => $perPage,
            'offset'            => $offset,
            'upcomingDeadlines' => $upcomingDeadlines,
        ]);
    }

    public function exportRequests(): void
    {
        $this->requireHr();

        $pdo    = $this->getPdo();
        $repo   = new HrRequestRepository($pdo);
        $search = $this->getQuery('search');
        $rows   = $repo->listWithSearch($search);

        $headers = [
            'ID', 'Type', 'First Name', 'Last Name', 'Positions',
            'Badge #', 'Prox Card', 'Effective Date', 'Status',
            'Submitted By', 'Submitted At', 'IT Due By', 'Compliance Flagged At',
        ];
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
                (string)($row['submitted_at'] ?? ''),
                (string)($row['it_action_due_at'] ?? ''),
                (string)($row['compliance_flagged_at'] ?? ''),
            ];
        }

        $date     = date('Y-m-d');
        $filename = "hr-requests-{$date}.csv";
        $this->exportCsv($filename, $headers, $csvRows);
    }

    // ──────────────────────────────────────────────────────────────
    // Request Detail & IT Action Log
    // ──────────────────────────────────────────────────────────────

    public function requestDetail(): Response
    {
        $u = $this->requireHr();

        $id = (int)$this->getQuery('id');
        if ($id <= 0) {
            return new Response(400, ['Content-Type' => 'text/plain; charset=utf-8'], "Request ID required\n");
        }

        $pdo           = $this->getPdo();
        $repo          = new HrRequestRepository($pdo);
        $actionRepo    = new HrRequestActionRepository($pdo);
        $sysActionRepo = new HrRequestSystemActionRepository($pdo);

        $repo->checkAndFlagOverdue();

        $request = $repo->findById($id);
        if (!$request) {
            return new Response(404, ['Content-Type' => 'text/plain; charset=utf-8'], "Request not found\n");
        }

        $type   = (string)$request['request_type'];
        $status = (string)$request['status'];

        [$kinds, $forceExpected] = HrRequestSystemActionRepository::kindsFor($type, $status);
        $systemProgress  = $sysActionRepo->getProgress($id, $kinds, $forceExpected);
        $systemHistory   = $sysActionRepo->getHistoryForRequest($id);
        $generalActions  = $actionRepo->listForRequest($id);
        $complianceCfg   = require __DIR__ . '/../../config/compliance.php';

        $totalSystems  = count($systemProgress);
        $doneSystems   = count(array_filter($systemProgress, fn($s) => $s['is_complete']));
        $allSystemsDone = $totalSystems > 0 && $doneSystems === $totalSystems;

        return $this->render('hr/request-detail', [
            'request'        => $request,
            'systemProgress' => $systemProgress,
            'systemHistory'  => $systemHistory,
            'generalActions' => $generalActions,
            'complianceCfg'  => $complianceCfg,
            'currentUser'    => $u,
            'totalSystems'   => $totalSystems,
            'doneSystems'    => $doneSystems,
            'allSystemsDone' => $allSystemsDone,
        ]);
    }

    public function logSystemAction(): Response
    {
        $u = $this->requireHr();

        $requestId = (int)$this->getPost('request_id');
        $this->checkCsrfToken('/hr/request?id=' . $requestId);

        if ($requestId <= 0) {
            \App\Http\Flash::set('error', 'Invalid request.');
            header('Location: /hr/requests');
            exit;
        }

        $pdo     = $this->getPdo();
        $repo    = new HrRequestRepository($pdo);
        $request = $repo->findById($requestId);
        if (!$request) {
            \App\Http\Flash::set('error', 'Request not found.');
            header('Location: /hr/requests');
            exit;
        }

        $systemId = (int)$this->getPost('system_id');
        $action   = $this->getPost('action');
        $notes    = $this->getPost('notes');
        $actor    = $u['username'] ?? 'unknown';

        $validActions = ['access_added', 'access_removed', 'no_access_needed', 'other'];
        if (!in_array($action, $validActions, true) || $systemId <= 0) {
            \App\Http\Flash::set('error', 'Invalid action or system.');
            header('Location: /hr/request?id=' . $requestId);
            exit;
        }

        $sysActionRepo = new HrRequestSystemActionRepository($pdo);
        $sysActionRepo->log($requestId, $systemId, $actor, $action, $notes);

        // Auto-advance to in_progress when first system action is logged
        $currentStatus = (string)$request['status'];
        if ($currentStatus === 'submitted') {
            $repo->updateStatus($requestId, 'in_progress');
        }

        // Check if all expected systems are now addressed → log a general action note
        [$kinds, $forceExpected] = HrRequestSystemActionRepository::kindsFor(
            (string)$request['request_type'],
            $currentStatus
        );
        $progress     = $sysActionRepo->getProgress($requestId, $kinds, $forceExpected);
        $total        = count($progress);
        $done         = count(array_filter($progress, fn($s) => $s['is_complete']));
        $allDone      = $total > 0 && $done === $total;

        // Log to general action trail as well (for the event log)
        $actionRepo = new HrRequestActionRepository($pdo);
        $sysName    = '';
        foreach ($progress as $sp) {
            if ((int)$sp['system_id'] === $systemId) {
                $sysName = (string)$sp['system_name'];
                break;
            }
        }
        if ($sysName === '') {
            $sysRow  = (new \App\Repositories\SystemRepository($pdo))->findById($systemId);
            $sysName = (string)($sysRow['system_name'] ?? 'Unknown System');
        }

        $actionLabel = match ($action) {
            'access_added'      => 'Access Added',
            'access_removed'    => 'Access Removed',
            'no_access_needed'  => 'No Access Needed',
            default             => 'Other',
        };
        $logNote = "[{$sysName}] {$actionLabel}" . ($notes !== '' ? " — {$notes}" : '');
        $actionRepo->create($requestId, $actor, 'system_action', $logNote);

        if ($allDone) {
            \App\Http\Flash::set('success', "✓ {$sysName}: {$actionLabel}. All {$total} systems addressed — you can now mark the request complete.");
        } else {
            $remaining = $total - $done;
            \App\Http\Flash::set('success', "{$sysName}: {$actionLabel} logged. {$remaining} system" . ($remaining !== 1 ? 's' : '') . " still pending.");
        }

        $this->logAction('system_action', [
            'badge_number' => $request['badge_number'] ?? '',
            'first_name'   => $request['first_name'] ?? '',
            'last_name'    => $request['last_name'] ?? '',
            'request_id'   => $requestId,
            'system_id'    => $systemId,
            'system_name'  => $sysName,
            'action'       => $action,
        ]);

        header('Location: /hr/request?id=' . $requestId);
        exit;
    }

    public function logBulkSystemAction(): Response
    {
        $u = $this->requireHr();

        $requestId = (int)$this->getPost('request_id');
        $this->checkCsrfToken('/hr/request?id=' . $requestId);

        if ($requestId <= 0) {
            \App\Http\Flash::set('error', 'Invalid request.');
            header('Location: /hr/requests');
            exit;
        }

        $pdo     = $this->getPdo();
        $repo    = new HrRequestRepository($pdo);
        $request = $repo->findById($requestId);
        if (!$request) {
            \App\Http\Flash::set('error', 'Request not found.');
            header('Location: /hr/requests');
            exit;
        }

        $rawIds    = (array)($_POST['system_ids'] ?? []);
        $systemIds = array_values(array_unique(
            array_filter(array_map('intval', $rawIds), fn($id) => $id > 0)
        ));
        $action    = $this->getPost('action');
        $notes     = trim($this->getPost('notes') ?? '');
        $actor     = $u['username'] ?? 'unknown';

        $validActions = ['access_added', 'access_removed', 'no_access_needed', 'other'];
        if (!in_array($action, $validActions, true) || empty($systemIds)) {
            \App\Http\Flash::set('error', 'Invalid action or no systems selected.');
            header('Location: /hr/request?id=' . $requestId);
            exit;
        }

        $sysActionRepo = new HrRequestSystemActionRepository($pdo);
        $actionRepo    = new HrRequestActionRepository($pdo);
        $sysRepo       = new \App\Repositories\SystemRepository($pdo);

        $actionLabel = match ($action) {
            'access_added'     => 'Access Added',
            'access_removed'   => 'Access Removed',
            'no_access_needed' => 'No Access Needed',
            default            => 'Other',
        };

        $currentStatus = (string)$request['status'];
        if ($currentStatus === 'submitted') {
            $repo->updateStatus($requestId, 'in_progress');
        }

        foreach ($systemIds as $systemId) {
            $sysActionRepo->log($requestId, $systemId, $actor, $action, $notes);

            $sysRow  = $sysRepo->findById($systemId);
            $sysName = (string)($sysRow['system_name'] ?? 'System #' . $systemId);

            $logNote = "[{$sysName}] {$actionLabel}" . ($notes !== '' ? " — {$notes}" : '');
            $actionRepo->create($requestId, $actor, 'system_action', $logNote);

            $this->logAction('system_action', [
                'badge_number' => $request['badge_number'] ?? '',
                'first_name'   => $request['first_name'] ?? '',
                'last_name'    => $request['last_name'] ?? '',
                'request_id'   => $requestId,
                'system_id'    => $systemId,
                'system_name'  => $sysName,
                'action'       => $action,
            ]);
        }

        [$kinds, $forceExpected] = HrRequestSystemActionRepository::kindsFor(
            (string)$request['request_type'],
            $currentStatus
        );
        $progress = $sysActionRepo->getProgress($requestId, $kinds, $forceExpected);
        $total    = count($progress);
        $done     = count(array_filter($progress, fn($s) => $s['is_complete']));
        $allDone  = $total > 0 && $done === $total;
        $count    = count($systemIds);

        if ($allDone) {
            \App\Http\Flash::set('success', "✓ {$count} system" . ($count !== 1 ? 's' : '') . " logged: {$actionLabel}. All {$total} systems addressed — you can now mark the request complete.");
        } else {
            $remaining = $total - $done;
            \App\Http\Flash::set('success', "{$count} system" . ($count !== 1 ? 's' : '') . " logged: {$actionLabel}. {$remaining} system" . ($remaining !== 1 ? 's' : '') . " still pending.");
        }

        header('Location: /hr/request?id=' . $requestId);
        exit;
    }

    public function logRequestAction(): Response
    {
        $u = $this->requireHr();

        $id = (int)$this->getPost('request_id');
        $this->checkCsrfToken('/hr/request?id=' . $id);

        if ($id <= 0) {
            \App\Http\Flash::set('error', 'Invalid request ID.');
            header('Location: /hr/requests');
            exit;
        }

        $pdo        = $this->getPdo();
        $repo       = new HrRequestRepository($pdo);
        $actionRepo = new HrRequestActionRepository($pdo);

        $request = $repo->findById($id);
        if (!$request) {
            \App\Http\Flash::set('error', 'Request not found.');
            header('Location: /hr/requests');
            exit;
        }

        $actionType = $this->getPost('action_type');
        $notes      = $this->getPost('notes');
        $actor      = $u['username'] ?? 'unknown';

        $validTypes = [
            'note', 'access_granted', 'access_removed',
            'access_revoked', 'status_change', 'system_note', 'system_action',
        ];
        if (!in_array($actionType, $validTypes, true)) {
            \App\Http\Flash::set('error', 'Invalid action type.');
            header('Location: /hr/request?id=' . $id);
            exit;
        }

        $actionRepo->create($id, $actor, $actionType, $notes);

        // If IT logs access_removed or access_revoked, auto-advance to completed
        if (in_array($actionType, ['access_removed', 'access_revoked'], true)) {
            $currentStatus = (string)$request['status'];
            if (!in_array($currentStatus, ['completed', 'cancelled'], true)) {
                $repo->updateStatus($id, 'completed');
                $this->logAction('request_completed', [
                    'badge_number' => $request['badge_number'] ?? '',
                    'first_name'   => $request['first_name'] ?? '',
                    'last_name'    => $request['last_name'] ?? '',
                    'request_id'   => $id,
                    'action_type'  => $actionType,
                ]);
            }
        }

        // access_granted on new_hire → mark in_progress if still submitted
        if ($actionType === 'access_granted') {
            if ((string)$request['status'] === 'submitted') {
                $repo->updateStatus($id, 'in_progress');
            }
            // Mark completed for new_hire once access is granted
            if (in_array((string)$request['request_type'], ['new_hire', 'rehire'], true)) {
                $repo->updateStatus($id, 'completed');
                $this->logAction('request_completed', [
                    'badge_number' => $request['badge_number'] ?? '',
                    'first_name'   => $request['first_name'] ?? '',
                    'last_name'    => $request['last_name'] ?? '',
                    'request_id'   => $id,
                    'action_type'  => $actionType,
                ]);
            }
        }

        \App\Http\Flash::set('success', 'Action logged successfully.');
        header('Location: /hr/request?id=' . $id);
        exit;
    }

    public function updateRequestStatus(): Response
    {
        $u = $this->requireHr();

        $id = (int)$this->getPost('request_id');
        $this->checkCsrfToken('/hr/request?id=' . $id);

        $pdo    = $this->getPdo();
        $repo   = new HrRequestRepository($pdo);
        $request = $repo->findById($id);

        if (!$request) {
            \App\Http\Flash::set('error', 'Request not found.');
            header('Location: /hr/requests');
            exit;
        }

        $newStatus = $this->getPost('status');
        $allowed   = ['submitted', 'in_progress', 'completed', 'cancelled'];
        if (!in_array($newStatus, $allowed, true)) {
            \App\Http\Flash::set('error', 'Invalid status.');
            header('Location: /hr/request?id=' . $id);
            exit;
        }

        $repo->updateStatus($id, $newStatus);

        // Log the change in the action trail
        $actionRepo = new HrRequestActionRepository($pdo);
        $note = 'Status changed to ' . $newStatus;
        if (($notes = $this->getPost('notes')) !== '') {
            $note .= ': ' . $notes;
        }
        $actionRepo->create($id, $u['username'] ?? 'unknown', 'status_change', $note);

        $this->logAction('request_status_change', [
            'badge_number' => $request['badge_number'] ?? '',
            'first_name'   => $request['first_name'] ?? '',
            'last_name'    => $request['last_name'] ?? '',
            'request_id'   => $id,
            'new_status'   => $newStatus,
        ]);

        \App\Http\Flash::set('success', 'Status updated to ' . ucwords(str_replace('_', ' ', $newStatus)) . '.');
        header('Location: /hr/request?id=' . $id);
        exit;
    }

    public function markNeverStarted(): Response
    {
        $u = $this->requireHr();

        $id = (int)$this->getPost('request_id');
        $this->checkCsrfToken('/hr/request?id=' . $id);

        $pdo     = $this->getPdo();
        $repo    = new HrRequestRepository($pdo);
        $request = $repo->findById($id);

        if (!$request || (string)$request['request_type'] !== 'new_hire') {
            \App\Http\Flash::set('error', 'Only New Hire requests can be marked Never Started.');
            header('Location: /hr/requests');
            exit;
        }

        if (!in_array((string)$request['status'], ['submitted', 'in_progress'], true)) {
            \App\Http\Flash::set('error', 'Request cannot be marked Never Started in its current status.');
            header('Location: /hr/request?id=' . $id);
            exit;
        }

        $complianceCfg = require __DIR__ . '/../../config/compliance.php';
        $windowHours   = (int)($complianceCfg['never_started_window_hours'] ?? 72);
        $dueAt         = (new \DateTimeImmutable())->modify("+{$windowHours} hours")->format('Y-m-d H:i:s');

        $repo->markNeverStarted($id, $dueAt);

        // Log in IT action trail
        $actionRepo = new HrRequestActionRepository($pdo);
        $notes      = trim($this->getPost('notes'));
        $actionRepo->create(
            $id,
            $u['username'] ?? 'unknown',
            'never_started',
            'Marked Never Started by HR. IT must revoke any provisioned access by ' . $dueAt . ($notes !== '' ? '. Note: ' . $notes : '.')
        );

        // Also terminate the person in the people registry so they don't appear as active
        $neverStartedJobCodeIds = [];
        if (!empty($request['badge_number'])) {
            $personRepo = new PersonRepository($pdo);
            $pjRepo     = new PersonJobCodeRepository($pdo);
            $person     = $personRepo->findByBadge((string)$request['badge_number']);
            if ($person) {
                $neverStartedJobCodeIds = $pjRepo->listActiveJobCodeIds((int)$person['person_id']);
                $personRepo->setTerminated((int)$person['person_id']);
            }
        }

        $this->logAction('never_started', [
            'badge_number' => $request['badge_number'] ?? '',
            'first_name'   => $request['first_name'] ?? '',
            'last_name'    => $request['last_name'] ?? '',
            'request_id'   => $id,
            'it_due_by'    => $dueAt,
        ]);

        // Notify IT of the access-removal requirement
        $this->sendHrNotification('never_started', [
            'first_name'       => $request['first_name'],
            'last_name'        => $request['last_name'],
            'badge_number'     => $request['badge_number'] ?? '',
            'prox_card_number' => $request['prox_card_number'] ?? '',
            'effective_date'   => $request['start_or_effective_date'] ?? '',
            'submitted_by'     => $u['username'] ?? 'unknown',
            'job_codes'        => $neverStartedJobCodeIds,
            'notes'            => "NEVER STARTED — IT must revoke any provisioned access by {$dueAt}. " . $notes,
        ]);

        \App\Http\Flash::set('success', 'Request marked Never Started. IT has ' . $windowHours . ' hours to revoke access.');
        header('Location: /hr/request?id=' . $id);
        exit;
    }

    // ──────────────────────────────────────────────────────────────
    // New Hire
    // ──────────────────────────────────────────────────────────────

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

        $jobCodeIds     = $this->validateJobCodes($errors);
        $firstName      = $this->validateRequiredString($errors, 'first_name', 'First Name');
        $lastName       = $this->validateRequiredString($errors, 'last_name', 'Last Name');
        $badgeNumber    = $this->validateRequiredDigits($errors, 'badge_number', 'Badge Number', 7);
        $proxCardNumber = $this->validateRequiredDigits($errors, 'prox_card_number', 'Prox Card Number', 8);
        $effectiveDate  = $this->validateRequiredDate($errors, 'effective_date', 'Start Date');
        $departmentId   = !empty($rawDeptIds) ? $rawDeptIds[0] : null;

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

        $pdo        = $this->getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo     = new PersonJobCodeRepository($pdo);
        $reqRepo    = new HrRequestRepository($pdo);
        $posRepo    = new HrRequestPositionRepository($pdo);

        $pdo->beginTransaction();
        try {
            $personId = $personRepo->upsertActive(
                $badgeNumber, $firstName, $lastName, $proxCardNumber
            );

            if ($departmentId !== null) {
                $personRepo->setDepartment($personId, $departmentId);
            }

            $pjRepo->setActiveJobCodes($personId, $jobCodeIds, $effectiveDate);

            $reqId = $reqRepo->create([
                'request_type'  => 'new_hire',
                'first_name'    => $firstName,
                'last_name'     => $lastName,
                'badge_number'  => $badgeNumber,
                'prox_card_number' => $proxCardNumber,
                'effective_date'   => $effectiveDate,
                'notes'            => $old['notes'],
                'submitted_by'     => Session::user()['username'] ?? 'unknown',
            ], []);

            $posRepo->insertPositions($reqId, $jobCodeIds, 'requested');

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $this->logAction('new_hire', [
            'badge_number'     => $badgeNumber,
            'first_name'       => $firstName,
            'last_name'        => $lastName,
            'prox_card_number' => $proxCardNumber,
            'effective_date'   => $effectiveDate,
            'notes'            => $old['notes'],
        ]);

        $this->sendHrNotification('new_hire', [
            'first_name'       => $firstName,
            'last_name'        => $lastName,
            'badge_number'     => $badgeNumber,
            'prox_card_number' => $proxCardNumber,
            'effective_date'   => $effectiveDate,
            'submitted_by'     => Session::user()['username'] ?? 'unknown',
            'job_codes'        => $jobCodeIds,
            'notes'            => $old['notes'],
        ]);

        \App\Http\Flash::set('success', 'New Hire request submitted successfully.');
        header('Location: /hr/requests');
        exit;
    }

    // ──────────────────────────────────────────────────────────────
    // Transfer
    // ──────────────────────────────────────────────────────────────

    public function transferForm(): Response
    {
        $u = $this->requireHr();

        $badge = trim($_GET['badge'] ?? '');
        if ($badge === '') {
            return new Response(400, ['Content-Type' => 'text/plain; charset=utf-8'], "Badge is required\n");
        }

        $pdo        = $this->getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo     = new PersonJobCodeRepository($pdo);
        $jcRepo     = new JobCodeRepository($pdo);
        $deptRepo   = new DepartmentRepository($pdo);

        $person = $personRepo->findByBadge($badge);
        if (!$person) {
            return new Response(404, ['Content-Type' => 'text/plain; charset=utf-8'], "Person not found\n");
        }

        $personId   = (int)$person['person_id'];
        $currentIds = $pjRepo->listActiveJobCodeIds($personId);
        $jobCodes   = $jcRepo->listActive();
        $curDesc    = $this->buildJobCodeDescriptions($jobCodes, $currentIds);
        $proxCard   = (string)($person['prox_card_number'] ?? '');
        $badge      = (string)$person['badge_number'];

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

        $badge = trim($_POST['badge_number'] ?? '');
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
            header('Location: /people');
            exit;
        }

        $departmentId = !empty($rawDeptIds) ? $rawDeptIds[0]
            : ($person['department_id'] ? (int)$person['department_id'] : null);

        if (!empty($errors)) {
            \App\Http\Flash::set('error', 'Please fix the errors below.');
            $jobCodes   = $jcRepo->listActive();
            $currentIds = $pjRepo->listActiveJobCodeIds((int)$person['person_id']);
            $curDesc    = $this->buildJobCodeDescriptions($jobCodes, $currentIds);

            return $this->render('hr/transfer', [
                'person'         => $person,
                'curDesc'        => $curDesc,
                'jobCodes'       => $jobCodes,
                'jobCodesByDept' => $jcRepo->getAllGroupedByDepartment(),
                'departments'    => $deptRepo->listActive(),
                'old'            => $old,
                'errors'         => $errors,
                'badge'          => (string)$person['badge_number'],
                'proxCard'       => $old['prox_card_number'],
            ], 422);
        }

        $personId   = (int)$person['person_id'];
        $currentIds = $pjRepo->listActiveJobCodeIds($personId);
        $add        = array_values(array_diff($newIds, $currentIds));
        $remove     = array_values(array_diff($currentIds, $newIds));

        $reqRepo = new HrRequestRepository($pdo);
        $posRepo = new HrRequestPositionRepository($pdo);

        $pdo->beginTransaction();
        try {
            $reqId = $reqRepo->create([
                'request_type'     => 'transfer',
                'first_name'       => $person['first_name'],
                'last_name'        => $person['last_name'],
                'badge_number'     => $badgeNumber,
                'prox_card_number' => $proxCardNumber,
                'effective_date'   => $effectiveDate,
                'notes'            => $old['notes'],
                'submitted_by'     => $u['username'] ?? 'unknown',
            ], []);

            $posRepo->insertPositions($reqId, $currentIds, 'current');
            $posRepo->insertPositions($reqId, $newIds, 'requested');
            $posRepo->insertPositions($reqId, $add, 'add');
            $posRepo->insertPositions($reqId, $remove, 'remove');

            $personRepo->upsertActive($badgeNumber, $person['first_name'], $person['last_name'], $proxCardNumber);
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
            'badge_number'     => $badgeNumber,
            'first_name'       => $person['first_name'],
            'last_name'        => $person['last_name'],
            'prox_card_number' => $proxCardNumber,
            'effective_date'   => $effectiveDate,
            'notes'            => $old['notes'],
        ]);

        $this->sendHrNotification('transfer', [
            'first_name'       => $person['first_name'],
            'last_name'        => $person['last_name'],
            'badge_number'     => $badgeNumber,
            'prox_card_number' => $proxCardNumber,
            'effective_date'   => $effectiveDate,
            'submitted_by'     => $u['username'] ?? 'unknown',
            'old_job_codes'    => $currentIds,
            'job_codes'        => $newIds,
            'notes'            => $old['notes'],
        ]);

        \App\Http\Flash::set('success', 'Transfer request submitted successfully.');
        header('Location: /hr/requests');
        exit;
    }

    // ──────────────────────────────────────────────────────────────
    // Termination — compliance clock set on submission
    // ──────────────────────────────────────────────────────────────

    public function terminationForm(): Response
    {
        $this->requireHr();

        $badge = trim($_GET['badge'] ?? '');
        if ($badge === '') {
            return new Response(400, ['Content-Type' => 'text/plain; charset=utf-8'], "Badge is required\n");
        }

        $pdo        = $this->getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo     = new PersonJobCodeRepository($pdo);
        $jcRepo     = new JobCodeRepository($pdo);

        $person = $personRepo->findByBadge($badge);
        if (!$person) {
            return new Response(404, ['Content-Type' => 'text/plain; charset=utf-8'], "Person not found\n");
        }

        $personId   = (int)$person['person_id'];
        $currentIds = $pjRepo->listActiveJobCodeIds($personId);
        $jobCodes   = $jcRepo->listActive();
        $curDesc    = $this->buildJobCodeDescriptions($jobCodes, $currentIds);
        $proxCard   = (string)($person['prox_card_number'] ?? '');
        $badge      = (string)$person['badge_number'];

        $complianceCfg = require __DIR__ . '/../../config/compliance.php';

        return $this->render('hr/termination', [
            'person'         => $person,
            'curDesc'        => $curDesc,
            'proxCard'       => $proxCard,
            'badge'          => $badge,
            'complianceHours' => (int)($complianceCfg['termination_window_hours'] ?? 72),
            'old'            => [
                'effective_date'   => '',
                'prox_card_number' => $proxCard,
                'notes'            => '',
            ],
            'errors' => [],
        ]);
    }

    public function terminationSubmit(): Response
    {
        $u = $this->requireHr();

        $badge = trim($_POST['badge_number'] ?? '');
        $this->checkCsrfToken('/hr/termination?badge=' . urlencode($badge));

        $errors = [];
        $old = [
            'badge_number'     => $badge,
            'effective_date'   => $this->getPost('effective_date'),
            'prox_card_number' => $this->getPost('prox_card_number'),
            'notes'            => trim($_POST['notes'] ?? ''),
        ];

        $badgeNumber    = $this->validateRequiredDigits($errors, 'badge_number', 'Badge Number', 7);
        $effectiveDate  = $this->validateRequiredDate($errors, 'effective_date', 'Termination Date');
        $proxCardNumber = $this->validateOptionalDigits($errors, 'prox_card_number', 'Prox Card Number', 8);

        $pdo        = $this->getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo     = new PersonJobCodeRepository($pdo);
        $jcRepo     = new JobCodeRepository($pdo);

        $person = $personRepo->findByBadge($badge);
        if (!$person) {
            \App\Http\Flash::set('error', 'Person not found. Please start again.');
            header('Location: /people');
            exit;
        }

        if (!empty($errors)) {
            \App\Http\Flash::set('error', 'Please fix the errors below.');
            $jobCodes   = $jcRepo->listActive();
            $currentIds = $pjRepo->listActiveJobCodeIds((int)$person['person_id']);
            $curDesc    = $this->buildJobCodeDescriptions($jobCodes, $currentIds);
            $complianceCfg = require __DIR__ . '/../../config/compliance.php';

            return $this->render('hr/termination', [
                'person'         => $person,
                'curDesc'        => $curDesc,
                'proxCard'       => $old['prox_card_number'],
                'badge'          => (string)$person['badge_number'],
                'complianceHours' => (int)($complianceCfg['termination_window_hours'] ?? 72),
                'old'            => $old,
                'errors'         => $errors,
            ], 422);
        }

        $personId   = (int)$person['person_id'];
        $currentIds = $pjRepo->listActiveJobCodeIds($personId);

        // Compute IT compliance deadline: effective date + window
        $complianceCfg = require __DIR__ . '/../../config/compliance.php';
        $windowHours   = (int)($complianceCfg['termination_window_hours'] ?? 72);
        $dueAt         = (new \DateTimeImmutable($effectiveDate))->modify("+{$windowHours} hours")->format('Y-m-d H:i:s');

        $reqRepo = new HrRequestRepository($pdo);
        $posRepo = new HrRequestPositionRepository($pdo);

        $pdo->beginTransaction();
        try {
            $reqId = $reqRepo->create([
                'request_type'     => 'termination',
                'first_name'       => $person['first_name'],
                'last_name'        => $person['last_name'],
                'badge_number'     => $badgeNumber,
                'prox_card_number' => $proxCardNumber,
                'effective_date'   => $effectiveDate,
                'notes'            => $old['notes'],
                'submitted_by'     => $u['username'] ?? 'unknown',
                'it_action_due_at' => $dueAt,
            ], []);

            $posRepo->insertPositions($reqId, $currentIds, 'current');
            $posRepo->insertPositions($reqId, $currentIds, 'remove');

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
            'badge_number'     => $badgeNumber,
            'first_name'       => $person['first_name'],
            'last_name'        => $person['last_name'],
            'prox_card_number' => $proxCardNumber ?? '',
            'effective_date'   => $effectiveDate,
            'notes'            => $old['notes'],
        ]);

        $this->sendHrNotification('termination', [
            'first_name'       => $person['first_name'],
            'last_name'        => $person['last_name'],
            'badge_number'     => $badgeNumber,
            'prox_card_number' => $proxCardNumber ?? '',
            'effective_date'   => $effectiveDate,
            'submitted_by'     => $u['username'] ?? 'unknown',
            'job_codes'        => $currentIds,
            'notes'            => $old['notes'] . "\n\nIT COMPLIANCE DEADLINE: {$dueAt} ({$windowHours}h window)",
        ]);

        \App\Http\Flash::set('success', 'Termination request submitted. IT must remove access by ' . $dueAt . '.');
        header('Location: /hr/requests');
        exit;
    }

    // ──────────────────────────────────────────────────────────────
    // Terminated People List
    // ──────────────────────────────────────────────────────────────

    public function terminatedPeople(): Response
    {
        $this->requireHr();

        $pdo  = $this->getPdo();
        $repo = new PersonRepository($pdo);

        $search     = $this->getQuery('search');
        $page       = max(1, (int)$this->getQuery('page'));
        $perPage    = 25;
        $offset     = ($page - 1) * $perPage;

        $rows       = $repo->listTerminatedWithSearchAndPagination($search, $perPage, $offset);
        $total      = $repo->countTerminatedWithSearch($search);
        $totalPages = (int)ceil($total / $perPage);

        return $this->render('hr/terminated-people', [
            'rows'       => $rows,
            'search'     => $search,
            'page'       => $page,
            'totalPages' => $totalPages,
            'total'      => $total,
            'perPage'    => $perPage,
            'offset'     => $offset,
        ]);
    }

    // ──────────────────────────────────────────────────────────────
    // Rehire
    // ──────────────────────────────────────────────────────────────

    public function rehireForm(): Response
    {
        $this->requireHr();

        $badge = trim($_GET['badge'] ?? '');
        if ($badge === '') {
            return new Response(400, ['Content-Type' => 'text/plain; charset=utf-8'], "Badge is required\n");
        }

        $pdo        = $this->getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo     = new PersonJobCodeRepository($pdo);
        $jcRepo     = new JobCodeRepository($pdo);

        $person = $personRepo->findByBadge($badge);
        if (!$person) {
            return new Response(404, ['Content-Type' => 'text/plain; charset=utf-8'], "Person not found\n");
        }
        if ($person['status'] !== 'terminated') {
            return new Response(400, ['Content-Type' => 'text/plain; charset=utf-8'], "Only terminated employees can be rehired\n");
        }

        $personId   = (int)$person['person_id'];
        $currentIds = $pjRepo->listActiveJobCodeIds($personId);
        $jobCodes   = $jcRepo->listActive();
        $curDesc    = $this->buildJobCodeDescriptions($jobCodes, $currentIds);
        $proxCard   = (string)($person['prox_card_number'] ?? '');
        $badge      = (string)$person['badge_number'];

        return $this->render('hr/rehire', [
            'person'   => $person,
            'curDesc'  => $curDesc,
            'jobCodes' => $jobCodes,
            'old'      => [
                'prox_card_number' => $proxCard,
                'badge_number'     => $badge,
                'effective_date'   => '',
                'notes'            => '',
                'job_codes'        => $currentIds,
            ],
            'errors'   => [],
            'badge'    => $badge,
            'proxCard' => $proxCard,
        ]);
    }

    public function rehireSubmit(): Response
    {
        $u = $this->requireHr();

        $badge = trim($_POST['badge_number'] ?? '');
        $this->checkCsrfToken('/hr/rehire?badge=' . urlencode($badge));

        $errors = [];
        $old    = [
            'badge_number'     => $badge,
            'first_name'       => $this->getPost('first_name'),
            'last_name'        => $this->getPost('last_name'),
            'effective_date'   => $this->getPost('effective_date'),
            'prox_card_number' => $this->getPost('prox_card_number'),
            'notes'            => trim($_POST['notes'] ?? ''),
            'job_codes'        => $this->getPostArray('job_codes'),
        ];

        $badgeNumber    = $this->validateRequiredDigits($errors, 'badge_number', 'Badge Number', 7);
        $firstName      = $this->validateRequiredString($errors, 'first_name', 'First Name');
        $lastName       = $this->validateRequiredString($errors, 'last_name', 'Last Name');
        $effectiveDate  = $this->validateRequiredDate($errors, 'effective_date', 'Effective Date');
        $proxCardNumber = $this->validateRequiredDigits($errors, 'prox_card_number', 'Prox Card Number', 8);
        $newIds         = $this->validateJobCodes($errors);

        $pdo        = $this->getPdo();
        $personRepo = new PersonRepository($pdo);
        $pjRepo     = new PersonJobCodeRepository($pdo);
        $jcRepo     = new JobCodeRepository($pdo);

        $person = $personRepo->findByBadge($badge);
        if (!$person) {
            \App\Http\Flash::set('error', 'Person not found. Please start again.');
            header('Location: /hr/terminated-people');
            exit;
        }
        if ($person['status'] !== 'terminated') {
            \App\Http\Flash::set('error', 'This employee is not terminated. Cannot rehire.');
            header('Location: /hr/terminated-people');
            exit;
        }

        if (!empty($errors)) {
            \App\Http\Flash::set('error', 'Please fix the errors below.');
            $jobCodes   = $jcRepo->listActive();
            $currentIds = $pjRepo->listActiveJobCodeIds((int)$person['person_id']);
            $curDesc    = $this->buildJobCodeDescriptions($jobCodes, $currentIds);

            return $this->render('hr/rehire', [
                'person'   => $person,
                'curDesc'  => $curDesc,
                'jobCodes' => $jobCodes,
                'old'      => $old,
                'errors'   => $errors,
                'badge'    => (string)$person['badge_number'],
                'proxCard' => $old['prox_card_number'],
            ], 422);
        }

        $personId = (int)$person['person_id'];
        $reqRepo  = new HrRequestRepository($pdo);
        $posRepo  = new HrRequestPositionRepository($pdo);

        $pdo->beginTransaction();
        try {
            $personRepo->upsertActive($badgeNumber, $firstName, $lastName, $proxCardNumber);
            $pjRepo->setActiveJobCodes($personId, $newIds, $effectiveDate);

            $reqId = $reqRepo->create([
                'request_type'     => 'rehire',
                'first_name'       => $firstName,
                'last_name'        => $lastName,
                'badge_number'     => $badgeNumber,
                'prox_card_number' => $proxCardNumber,
                'effective_date'   => $effectiveDate,
                'notes'            => $old['notes'],
                'submitted_by'     => $u['username'] ?? 'unknown',
            ], []);

            $posRepo->insertPositions($reqId, $newIds, 'requested');

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $this->logAction('rehire', [
            'badge_number'     => $badgeNumber,
            'first_name'       => $firstName,
            'last_name'        => $lastName,
            'prox_card_number' => $proxCardNumber,
            'effective_date'   => $effectiveDate,
            'notes'            => $old['notes'],
        ]);

        $this->sendHrNotification('rehire', [
            'first_name'       => $firstName,
            'last_name'        => $lastName,
            'badge_number'     => $badgeNumber,
            'prox_card_number' => $proxCardNumber,
            'effective_date'   => $effectiveDate,
            'submitted_by'     => $u['username'] ?? 'unknown',
            'job_codes'        => $newIds,
            'notes'            => $old['notes'],
        ]);

        \App\Http\Flash::set('success', 'Rehire request submitted successfully.');
        header('Location: /hr/requests');
        exit;
    }

    // ──────────────────────────────────────────────────────────────
    // Audit Log
    // ──────────────────────────────────────────────────────────────

    public function auditLog(): Response
    {
        $this->requireHr();

        $pdo       = $this->getPdo();
        $auditRepo = new AuditLogRepository($pdo);

        $filters = [
            'search'    => $this->getQuery('search'),
            'category'  => $this->getQuery('category'),
            'action'    => $this->getQuery('action'),
            'username'  => $this->getQuery('username'),
            'badge'     => $this->getQuery('badge'),
            'date_from' => $this->getQuery('date_from'),
            'date_to'   => $this->getQuery('date_to'),
        ];
        // Strip empty strings so buildWhere ignores them
        $filters = array_filter($filters, fn($v) => $v !== '');

        $perPage    = 50;
        $page       = max(1, (int)$this->getQuery('page'));
        $offset     = ($page - 1) * $perPage;

        $logs       = $auditRepo->listWithFilters($filters, $perPage, $offset);
        $total      = $auditRepo->countWithFilters($filters);
        $totalPages = (int)ceil($total / $perPage);
        $actions    = $auditRepo->getDistinctActions();

        return $this->render('hr/audit-log', [
            'logs'       => $logs,
            'filters'    => $filters,
            'actions'    => $actions,
            'page'       => $page,
            'perPage'    => $perPage,
            'total'      => $total,
            'totalPages' => $totalPages,
            'offset'     => $offset,
        ]);
    }

    public function exportAuditLog(): void
    {
        $this->requireHr();

        $pdo       = $this->getPdo();
        $auditRepo = new AuditLogRepository($pdo);

        $filters = array_filter([
            'search'    => $this->getQuery('search'),
            'category'  => $this->getQuery('category'),
            'action'    => $this->getQuery('action'),
            'username'  => $this->getQuery('username'),
            'badge'     => $this->getQuery('badge'),
            'date_from' => $this->getQuery('date_from'),
            'date_to'   => $this->getQuery('date_to'),
        ], fn($v) => $v !== '');

        $logs = $auditRepo->listWithFilters($filters, 25000, 0);

        $headers = ['Time', 'User', 'Action', 'Badge Number', 'Summary', 'Details (JSON)', 'IP Address'];
        $csvRows = [];

        foreach ($logs as $log) {
            $csvRows[] = [
                (string)$log['created_at'],
                (string)$log['username'],
                (string)$log['action'],
                (string)($log['badge_number'] ?? ''),
                (string)($log['summary'] ?? ''),
                (string)$log['details'],
                (string)$log['ip_address'],
            ];
        }

        $date     = date('Y-m-d');
        $filename = "audit-log-{$date}.csv";
        $this->exportCsv($filename, $headers, $csvRows);
    }
}

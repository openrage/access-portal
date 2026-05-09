<?php

declare(strict_types=1);

namespace Modules\LeaveManagement;

use App\Controllers\BaseController;
use App\Http\Flash;
use App\Http\Response;
use App\Security\Session;

final class LeaveController extends BaseController
{
    private function repo(): LeaveEventRepository
    {
        return new LeaveEventRepository($this->getPdo());
    }

    private function renderModule(string $name, array $data = [], int $httpStatus = 200): Response
    {
        $path = __DIR__ . '/templates/' . $name . '.php';
        if (!is_file($path)) {
            throw new \RuntimeException("Module template not found: {$path}");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require __DIR__ . '/../../templates/layout/header.php';
        require $path;
        require __DIR__ . '/../../templates/layout/footer.php';
        return new Response($httpStatus, ['Content-Type' => 'text/html; charset=utf-8'], (string) ob_get_clean());
    }

    // =========================================================
    // Index — active LOA events
    // =========================================================

    public function index(): Response
    {
        $this->requireHrOrAdmin();
        $repo = $this->repo();
        // Load every active LOA event — sort/filter happens client-side.
        $rows = $repo->listActive();

        $counts = ['pending' => 0, 'on_leave' => 0];
        foreach ($rows as $r) {
            if (isset($counts[$r['status']])) {
                $counts[$r['status']]++;
            }
        }

        $loaConfig   = require __DIR__ . '/config.php';
        $onlySystems = $loaConfig['it_checklist_systems'] ?? [];

        $suspendIds = array_column(array_filter($rows,
            fn($r) => $r['status'] === 'on_leave' && $r['access_action'] !== 'none'), 'id');

        $pendingIds = array_flip(
            $suspendIds ? $repo->getIdsWithPendingActions($suspendIds, 'suspend', $onlySystems) : []
        );

        foreach ($rows as &$r) {
            $r['it_action_pending'] = isset($pendingIds[(int)$r['id']]);
        }
        unset($r);

        return $this->renderModule('index', compact('rows', 'counts'));
    }

    // =========================================================
    // New LOA event
    // =========================================================

    public function newForm(): Response
    {
        $this->requireHrOrAdmin();

        $badge   = trim($_GET['badge'] ?? '');
        $person  = null;
        $systems = [];

        if ($badge !== '') {
            $repo   = $this->repo();
            $person = $repo->findPersonByBadge($badge);
            if ($person) {
                $systems = $repo->getAccessImpact($badge);
            }
        }

        $old    = $_SESSION['loa_form_old'] ?? [];
        $errors = $_SESSION['loa_form_errors'] ?? [];
        unset($_SESSION['loa_form_old'], $_SESSION['loa_form_errors']);

        return $this->renderModule('new', compact('person', 'systems', 'badge', 'old', 'errors'));
    }

    public function newSubmit(): Response
    {
        $this->requireHrOrAdmin();
        $this->checkCsrfToken('/m/leave-management/new');

        $user    = Session::user();
        $errors  = [];
        $badge   = trim($_POST['badge_number'] ?? '');
        $type    = trim($_POST['leave_type'] ?? '');
        $start   = trim($_POST['leave_start'] ?? '');
        $expRet  = trim($_POST['expected_return'] ?? '');
        $action  = trim($_POST['access_action'] ?? 'suspend');
        $notes   = trim($_POST['notes'] ?? '');

        $validTypes   = ['medical', 'fmla', 'parental', 'military', 'personal', 'other'];
        $validActions = ['suspend', 'revoke', 'none'];

        if ($badge === '') {
            $errors['badge_number'][] = 'Badge number is required.';
        }
        if (!in_array($type, $validTypes, true)) {
            $errors['leave_type'][] = 'Leave type is required.';
        }
        if ($start === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) {
            $errors['leave_start'][] = 'Leave start date is required.';
        }
        if ($expRet !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expRet)) {
            $errors['expected_return'][] = 'Expected return must be a valid date.';
        }
        if (!in_array($action, $validActions, true)) {
            $action = 'suspend';
        }

        $repo   = $this->repo();
        $person = $badge !== '' ? $repo->findPersonByBadge($badge) : null;
        if (!$person && empty($errors['badge_number'])) {
            $errors['badge_number'][] = 'Employee not found with this badge number.';
        }

        if ($errors) {
            $_SESSION['loa_form_old']    = $_POST;
            $_SESSION['loa_form_errors'] = $errors;
            $redir = '/m/leave-management/new' . ($badge !== '' ? '?badge=' . urlencode($badge) : '');
            header("Location: {$redir}");
            exit;
        }

        $employeeName = trim(($person['first_name'] ?? '') . ' ' . ($person['last_name'] ?? ''));
        $systems      = $repo->getAccessImpact($badge);
        $systemNames  = array_column($systems, 'system_name');

        $id = $repo->create([
            'badge_number'     => $badge,
            'employee_name'    => $employeeName,
            'leave_type'       => $type,
            'leave_start'      => $start,
            'expected_return'  => $expRet ?: null,
            'access_action'    => $action,
            'affected_systems' => json_encode($systemNames),
            'notes'            => $notes,
            'submitted_by'     => $user['username'] ?? 'unknown',
        ]);

        $this->logAction('loa_submitted', [
            'badge_number'  => $badge,
            'employee'      => $employeeName,
            'leave_type'    => $type,
            'leave_start'   => $start,
            'access_action' => $action,
            'systems'       => $systemNames,
            'loa_event_id'  => $id,
        ]);

        $loaConfig      = require __DIR__ . '/config.php';
        $onlySystems    = $loaConfig['it_checklist_systems'] ?? [];
        $emailSystems   = empty($onlySystems) ? $systemNames : array_values(array_filter(
            $systemNames,
            fn($n) => in_array(strtolower($n), array_map('strtolower', $onlySystems), true)
        ));

        $this->dispatchEmailEvent('loa_submitted', LeaveEmailContext::buildSubmittedContext([
            'first_name'       => $person['first_name'] ?? '',
            'last_name'        => $person['last_name']  ?? '',
            'badge_number'     => $badge,
            'effective_date'   => $start,
            'submitted_by'     => $user['username'] ?? 'unknown',
            'leave_type'       => $type,
            'leave_start'      => $start,
            'expected_return'  => $expRet,
            'access_action'    => $action,
            'affected_systems' => $emailSystems,
            'notes'            => $notes,
            'employee_name'    => $employeeName,
        ]));

        Flash::set('success', "LOA event submitted for {$employeeName}.");
        header("Location: /m/leave-management/detail?id={$id}");
        exit;
    }

    // =========================================================
    // Detail view
    // =========================================================

    public function detail(): Response
    {
        $this->requireHrOrAdmin();
        $id   = (int) ($_GET['id'] ?? 0);
        $repo = $this->repo();
        $row  = $repo->findById($id);

        if (!$row) {
            Flash::set('error', 'LOA event not found.');
            header('Location: /m/leave-management');
            exit;
        }

        $systems = json_decode($row['affected_systems'] ?? '[]', true) ?: [];

        $itPhase = match($row['status']) {
            'on_leave' => 'suspend',
            'returned' => $row['access_action'] === 'suspend' ? 'restore' : null,
            default    => null,
        };

        $loaConfig      = require __DIR__ . '/config.php';
        $onlySystems    = $loaConfig['it_checklist_systems'] ?? [];

        $systemProgress = ($itPhase !== null && !empty($systems) && $row['access_action'] !== 'none')
            ? $repo->getSystemProgress((int)$row['id'], $itPhase, $onlySystems)
            : [];

        return $this->renderModule('detail', compact('row', 'systems', 'systemProgress', 'itPhase'));
    }

    // =========================================================
    // State transitions
    // =========================================================

    public function startLeave(): Response
    {
        $this->requireHrOrAdmin();
        $this->checkCsrfToken('/m/leave-management');

        $id   = (int) ($_POST['id'] ?? 0);
        $repo = $this->repo();
        $row  = $repo->findById($id);

        if (!$row || $row['status'] !== 'pending') {
            Flash::set('error', 'Leave cannot be started for this event.');
            header("Location: /m/leave-management/detail?id={$id}");
            exit;
        }

        $user = Session::user();
        $repo->updateStatus($id, 'on_leave', ['started_by' => $user['username'] ?? 'unknown']);

        $this->logAction('loa_started', [
            'badge_number'  => $row['badge_number'],
            'employee'      => $row['employee_name'],
            'leave_start'   => $row['leave_start'],
            'access_action' => $row['access_action'],
            'systems'       => json_decode($row['affected_systems'] ?? '[]', true),
            'loa_event_id'  => $id,
        ]);

        $actionMsg = match ($row['access_action']) {
            'suspend' => 'Access has been marked for suspension.',
            'revoke'  => 'Access has been marked for revocation.',
            default   => 'No access change required.',
        };

        Flash::set('success', "{$row['employee_name']} is now on leave. {$actionMsg}");
        header("Location: /m/leave-management/detail?id={$id}");
        exit;
    }

    public function markReturn(): Response
    {
        $this->requireHrOrAdmin();
        $this->checkCsrfToken('/m/leave-management');

        $id           = (int) ($_POST['id'] ?? 0);
        $actualReturn = trim($_POST['actual_return'] ?? '');
        $repo         = $this->repo();
        $row          = $repo->findById($id);

        if (!$row || $row['status'] !== 'on_leave') {
            Flash::set('error', 'Return cannot be recorded for this event.');
            header("Location: /m/leave-management/detail?id={$id}");
            exit;
        }

        if ($actualReturn === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $actualReturn)) {
            $actualReturn = date('Y-m-d');
        }

        $user = Session::user();
        $repo->updateStatus($id, 'returned', [
            'actual_return' => $actualReturn,
            'returned_by'   => $user['username'] ?? 'unknown',
        ]);

        $this->logAction('loa_returned', [
            'badge_number'  => $row['badge_number'],
            'employee'      => $row['employee_name'],
            'actual_return' => $actualReturn,
            'access_action' => $row['access_action'],
            'systems'       => json_decode($row['affected_systems'] ?? '[]', true),
            'loa_event_id'  => $id,
        ]);

        $loaConfig    = require __DIR__ . '/config.php';
        $onlySystems  = $loaConfig['it_checklist_systems'] ?? [];
        $allSystems   = json_decode($row['affected_systems'] ?? '[]', true) ?: [];
        $emailSystems = empty($onlySystems) ? $allSystems : array_values(array_filter(
            $allSystems,
            fn($n) => in_array(strtolower($n), array_map('strtolower', $onlySystems), true)
        ));

        $nameParts = explode(' ', $row['employee_name'], 2);
        $this->dispatchEmailEvent('loa_returned', LeaveEmailContext::buildReturnedContext([
            'first_name'       => $nameParts[0] ?? $row['employee_name'],
            'last_name'        => $nameParts[1] ?? '',
            'badge_number'     => $row['badge_number'],
            'effective_date'   => $actualReturn,
            'submitted_by'     => $user['username'] ?? 'unknown',
            'leave_type'       => $row['leave_type'],
            'actual_return'    => $actualReturn,
            'access_action'    => $row['access_action'],
            'affected_systems' => $emailSystems,
            'employee_name'    => $row['employee_name'],
        ]));

        Flash::set('success', "Return recorded for {$row['employee_name']} on {$actualReturn}. Restore access per governance policy.");
        header("Location: /m/leave-management/detail?id={$id}");
        exit;
    }

    public function cancel(): Response
    {
        $this->requireHrOrAdmin();
        $this->checkCsrfToken('/m/leave-management');

        $id   = (int) ($_POST['id'] ?? 0);
        $repo = $this->repo();
        $row  = $repo->findById($id);

        if (!$row || in_array($row['status'], ['returned', 'cancelled'], true)) {
            Flash::set('error', 'This event cannot be cancelled.');
            header("Location: /m/leave-management/detail?id={$id}");
            exit;
        }

        $repo->updateStatus($id, 'cancelled');

        $this->logAction('loa_cancelled', [
            'badge_number' => $row['badge_number'],
            'employee'     => $row['employee_name'],
            'loa_event_id' => $id,
        ]);

        Flash::set('success', "LOA event cancelled for {$row['employee_name']}.");
        header('Location: /m/leave-management');
        exit;
    }

    // =========================================================
    // IT system action logging
    // =========================================================

    public function logSystemAction(): Response
    {
        $this->requireHrOrAdmin();
        $this->checkCsrfToken('/m/leave-management');

        $id      = (int) ($_POST['loa_id']     ?? 0);
        $sysId   = (int) ($_POST['system_id']  ?? 0);
        $sysName = trim($_POST['system_name']   ?? '');
        $phase   = trim($_POST['phase']         ?? '');
        $action  = trim($_POST['action']        ?? '');
        $notes   = trim($_POST['notes']         ?? '');

        $validPhases  = ['suspend', 'restore'];
        $validActions = ['access_suspended', 'access_restored', 'no_access_needed', 'other'];

        if ($id <= 0 || $sysId <= 0
            || !in_array($phase, $validPhases, true)
            || !in_array($action, $validActions, true)
        ) {
            Flash::set('error', 'Invalid action parameters.');
            header("Location: /m/leave-management/detail?id={$id}");
            exit;
        }

        $repo = $this->repo();
        $row  = $repo->findById($id);
        if (!$row) {
            Flash::set('error', 'LOA event not found.');
            header('Location: /m/leave-management');
            exit;
        }

        $user  = Session::user();
        $actor = $user['username'] ?? 'unknown';

        $repo->logSystemAction($id, $sysId, $sysName, $phase, $action, $actor, $notes);

        $actionLabel = match ($action) {
            'access_suspended'  => 'Access Suspended',
            'access_restored'   => 'Access Restored',
            'no_access_needed'  => 'No Access Needed',
            default             => 'Action Logged',
        };

        $this->logAction('loa_system_action', [
            'badge_number' => $row['badge_number'],
            'employee'     => $row['employee_name'],
            'loa_event_id' => $id,
            'system_id'    => $sysId,
            'system_name'  => $sysName,
            'phase'        => $phase,
            'action'       => $action,
        ]);

        Flash::set('success', "{$sysName}: {$actionLabel} logged.");
        header("Location: /m/leave-management/detail?id={$id}");
        exit;
    }

    public function bulkLogSystemAction(): Response
    {
        $this->requireHrOrAdmin();
        $this->checkCsrfToken('/m/leave-management');

        $id       = (int) ($_POST['loa_id']  ?? 0);
        $phase    = trim($_POST['phase']      ?? '');
        $action   = trim($_POST['action']     ?? '');
        $notes    = trim($_POST['notes']      ?? '');
        $sysIds   = array_map('intval', (array)($_POST['system_ids']   ?? []));
        $sysNames = array_map('trim',   (array)($_POST['system_names'] ?? []));

        $validPhases  = ['suspend', 'restore'];
        $validActions = ['access_suspended', 'access_restored', 'no_access_needed', 'other'];

        if ($id <= 0
            || !in_array($phase, $validPhases, true)
            || !in_array($action, $validActions, true)
            || empty($sysIds)
        ) {
            Flash::set('error', 'Invalid bulk action parameters.');
            header("Location: /m/leave-management/detail?id={$id}");
            exit;
        }

        $repo = $this->repo();
        $row  = $repo->findById($id);
        if (!$row) {
            Flash::set('error', 'LOA event not found.');
            header('Location: /m/leave-management');
            exit;
        }

        $user  = Session::user();
        $actor = $user['username'] ?? 'unknown';

        $logged = 0;
        foreach ($sysIds as $i => $sysId) {
            if ($sysId <= 0) {
                continue;
            }
            $sysName = $sysNames[$i] ?? '';
            $repo->logSystemAction($id, $sysId, $sysName, $phase, $action, $actor, $notes);
            $logged++;
        }

        $actionLabel = match ($action) {
            'access_suspended' => 'Access Suspended',
            'access_restored'  => 'Access Restored',
            'no_access_needed' => 'No Access Needed',
            default            => 'Action Logged',
        };

        $this->logAction('loa_system_action', [
            'badge_number' => $row['badge_number'],
            'employee'     => $row['employee_name'],
            'loa_event_id' => $id,
            'phase'        => $phase,
            'action'       => $action,
            'bulk_count'   => $logged,
            'summary'      => "LOA #{$id}: Bulk {$actionLabel} — {$logged} system(s) for {$row['employee_name']}",
        ]);

        Flash::set('success', "{$actionLabel} logged for {$logged} system" . ($logged !== 1 ? 's' : '') . ".");
        header("Location: /m/leave-management/detail?id={$id}");
        exit;
    }

    // =========================================================
    // History / reporting view
    // =========================================================

    public function history(): Response
    {
        $this->requireHrOrAdmin();

        $search    = trim($_GET['search'] ?? '');
        $status    = trim($_GET['status'] ?? '');
        $leaveType = trim($_GET['leave_type'] ?? '');
        $dateFrom  = trim($_GET['date_from'] ?? '');
        $dateTo    = trim($_GET['date_to'] ?? '');

        $filters = array_filter([
            'search'     => $search,
            'status'     => $status,
            'leave_type' => $leaveType,
            'date_from'  => $dateFrom,
            'date_to'    => $dateTo,
        ]);

        // Pagination removed — load every matching event. The form-based
        // filters above still narrow the dataset server-side; table-utils.js
        // handles per-column sort/filter on the loaded rows.
        $repo  = $this->repo();
        $rows  = $repo->listHistory($filters);
        $total = count($rows);

        // Tag rows that still require IT action
        $loaConfig   = require __DIR__ . '/config.php';
        $onlySystems = $loaConfig['it_checklist_systems'] ?? [];

        $suspendIds = array_column(array_filter($rows,
            fn($r) => $r['status'] === 'on_leave' && $r['access_action'] !== 'none'), 'id');
        $restoreIds = array_column(array_filter($rows,
            fn($r) => $r['status'] === 'returned'  && $r['access_action'] === 'suspend'), 'id');

        $pendingIds = array_flip(array_merge(
            $suspendIds ? $repo->getIdsWithPendingActions($suspendIds, 'suspend', $onlySystems) : [],
            $restoreIds ? $repo->getIdsWithPendingActions($restoreIds, 'restore', $onlySystems) : []
        ));

        foreach ($rows as &$r) {
            $r['it_action_pending'] = isset($pendingIds[(int)$r['id']]);
        }
        unset($r);

        return $this->renderModule('history', compact(
            'rows', 'total',
            'search', 'status', 'leaveType', 'dateFrom', 'dateTo', 'filters'
        ));
    }

    // =========================================================
    // CSV export
    // =========================================================

    public function export(): Response
    {
        $this->requireHrOrAdmin();

        $filters = array_filter([
            'search'     => trim($_GET['search'] ?? ''),
            'status'     => trim($_GET['status'] ?? ''),
            'leave_type' => trim($_GET['leave_type'] ?? ''),
            'date_from'  => trim($_GET['date_from'] ?? ''),
            'date_to'    => trim($_GET['date_to'] ?? ''),
        ]);

        $rows = $this->repo()->listHistory($filters, 5000, 0);

        $this->logAction('loa_export', [
            'exported_count' => count($rows),
            'filters'        => $filters,
        ]);

        $headers = [
            'ID', 'Badge', 'Employee', 'Leave Type', 'Leave Start',
            'Expected Return', 'Actual Return', 'Status', 'Access Action',
            'Affected Systems', 'Notes', 'Submitted By', 'Approved By', 'Created At',
        ];
        $csvRows = [];
        foreach ($rows as $r) {
            $csvRows[] = [
                $r['id'],
                $r['badge_number'],
                $r['employee_name'],
                $r['leave_type'],
                $r['leave_start'] ?? '',
                $r['expected_return'] ?? '',
                $r['actual_return'] ?? '',
                $r['status'],
                $r['access_action'],
                implode('; ', json_decode($r['affected_systems'] ?? '[]', true) ?: []),
                $r['notes'],
                $r['submitted_by'],
                $r['approved_by'] ?? '',
                substr((string) $r['created_at'], 0, 19),
            ];
        }

        $this->exportCsvWithMeta(
            'loa-events-' . date('Y-m-d') . '.csv',
            'Leave of Absence Events',
            $filters,
            $headers,
            $csvRows
        );

        return new Response(200, [], '');
    }
}

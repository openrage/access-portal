<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Repositories\ReportingRepository;
use App\Repositories\ReconciliationResultRepository;
use App\Security\Session;

class ReportingController extends BaseController
{
    private const PAGE_SIZE = 100;

    // =========================================================
    // Dashboard
    // =========================================================

    public function index(): Response
    {
        $this->requireHrOrAdmin();
        $pdo       = $this->getPdo();
        $repo      = new ReportingRepository($pdo);
        $reconRepo = new ReconciliationResultRepository($pdo);

        $reconSummary    = $reconRepo->getSourceSystemSummary();
        $ghostSummary    = $repo->getGhostSummaryBySource();
        $totalGhosts     = array_sum(array_column($ghostSummary, 'ghost_count'));
        $upcomingAnn     = $repo->getUpcomingAnniversaryCounts();
        $activeHeadcount = $repo->getActiveHeadcount();

        // Quick turnover stat — last 12 months
        $dateFrom = date('Y-m-d', strtotime('-12 months'));
        $dateTo   = date('Y-m-d');
        $turnoverSummary   = $repo->getTurnoverSummary($dateFrom, $dateTo);
        $complianceSummary = $repo->getHrComplianceSummary();
        $movSummary        = $repo->getMovementSummary(90);

        return $this->render('reporting/index', [
            'reconSummary'      => $reconSummary,
            'ghostSummary'      => $ghostSummary,
            'totalGhosts'       => $totalGhosts,
            'upcomingAnn'       => $upcomingAnn,
            'activeHeadcount'   => $activeHeadcount,
            'turnoverSummary'   => $turnoverSummary,
            'complianceSummary' => $complianceSummary,
            'movSummary'        => $movSummary,
        ]);
    }

    // =========================================================
    // Turnover Report
    // =========================================================

    public function turnoverReport(): Response
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);

        [$dateFrom, $dateTo, $periodLabel] = $this->resolveTurnoverPeriod();
        $requestType = $this->getQuery('request_type');

        $summary    = $repo->getTurnoverSummary($dateFrom, $dateTo);
        $byDept     = $repo->getTurnoverByDepartment($dateFrom, $dateTo);
        $byMonth    = $repo->getTurnoverByMonth($dateFrom, $dateTo);
        $details    = $repo->getTurnoverDetails($dateFrom, $dateTo, $requestType);

        return $this->render('reporting/turnover', [
            'summary'     => $summary,
            'byDept'      => $byDept,
            'byMonth'     => $byMonth,
            'details'     => $details,
            'dateFrom'    => $dateFrom,
            'dateTo'      => $dateTo,
            'periodLabel' => $periodLabel,
            'period'      => $this->getQuery('period') ?: 'last12',
            'requestType' => $requestType,
        ]);
    }

    public function turnoverExport(): void
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);

        [$dateFrom, $dateTo, $periodLabel] = $this->resolveTurnoverPeriod();
        $requestType = $this->getQuery('request_type');
        $tab         = $this->getQuery('tab') ?: 'details';

        if ($tab === 'dept') {
            $data = $repo->getTurnoverByDepartment($dateFrom, $dateTo);
            $this->logAction('report_export', ['summary' => "Turnover by dept exported ({$periodLabel})", 'row_count' => count($data)]);
            $headers = ['Department', 'New Hires', 'Rehires', 'Total Hires', 'Terminations', 'Transfers', 'Net Change', 'Turnover %'];
            $rows = array_map(fn($r) => [
                $r['department'],
                $r['new_hires'],
                $r['rehires'],
                $r['hires'],
                $r['terminations'],
                $r['transfers'],
                $r['net_change'],
                $r['turnover_pct'] . '%',
            ], $data);
            $params = ['Period' => $periodLabel, 'Date Range' => "{$dateFrom} to {$dateTo}"];
            $this->exportCsvWithMeta(
                "turnover-by-dept-{$dateFrom}-{$dateTo}.csv",
                'Turnover by Department Report',
                $params, $headers, $rows
            );
        } else {
            $data = $repo->getTurnoverDetails($dateFrom, $dateTo, $requestType);
            $this->logAction('report_export', ['summary' => "Turnover details exported ({$periodLabel})", 'row_count' => count($data)]);
            $headers = ['Request ID', 'Type', 'First Name', 'Last Name', 'Badge #', 'Department', 'Title', 'Effective Date', 'Submitted By', 'Submitted At', 'Lead Days (Notice)'];
            $rows = array_map(fn($r) => [
                $r['request_id'],
                $r['request_type'],
                $r['first_name'],
                $r['last_name'],
                $r['badge_number'] ?? '',
                $r['department'] ?? '',
                $r['title'] ?? '',
                $r['start_or_effective_date'],
                $r['submitted_by'],
                $r['submitted_at'],
                $r['lead_days'] ?? '',
            ], $data);
            $params = ['Period' => $periodLabel, 'Date Range' => "{$dateFrom} to {$dateTo}"];
            if ($requestType) $params['Type Filter'] = $requestType;
            $this->exportCsvWithMeta(
                "turnover-{$dateFrom}-{$dateTo}.csv",
                'Turnover Details Report',
                $params, $headers, $rows
            );
        }
    }

    // =========================================================
    // Service Anniversaries Report
    // =========================================================

    public function anniversariesReport(): Response
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);

        $view      = $this->getQuery('view') ?: 'upcoming';
        $deptId    = $this->getQuery('department_id');
        $deptRepo  = new \App\Repositories\DepartmentRepository($pdo);
        $departments = $deptRepo->listActive();

        $filters = [];
        if ($deptId !== '') {
            $filters['department_id'] = $deptId;
        }

        // Apply view-specific filters
        switch ($view) {
            case 'upcoming30':  $filters['upcoming_days'] = 30;  break;
            case 'upcoming60':  $filters['upcoming_days'] = 60;  break;
            case 'upcoming90':  $filters['upcoming_days'] = 90;  break;
            case '5plus':       $filters['min_years'] = 5;       break;
            case '10plus':      $filters['min_years'] = 10;      break;
            case '15plus':      $filters['min_years'] = 15;      break;
            case '20plus':      $filters['min_years'] = 20;      break;
            // 'upcoming' (default) = all people, sorted by next anniversary
        }

        $people = $repo->getAnniversaries($filters);
        $counts = $repo->getUpcomingAnniversaryCounts();

        return $this->render('reporting/anniversaries', [
            'people'      => $people,
            'view'        => $view,
            'deptId'      => $deptId,
            'departments' => $departments,
            'counts'      => $counts,
        ]);
    }

    public function anniversariesExport(): void
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);

        $view   = $this->getQuery('view') ?: 'upcoming';
        $deptId = $this->getQuery('department_id');

        $filters = [];
        if ($deptId !== '') $filters['department_id'] = $deptId;
        switch ($view) {
            case 'upcoming30': $filters['upcoming_days'] = 30; break;
            case 'upcoming60': $filters['upcoming_days'] = 60; break;
            case 'upcoming90': $filters['upcoming_days'] = 90; break;
            case '5plus':      $filters['min_years'] = 5;      break;
            case '10plus':     $filters['min_years'] = 10;     break;
            case '15plus':     $filters['min_years'] = 15;     break;
            case '20plus':     $filters['min_years'] = 20;     break;
        }

        $people = $repo->getAnniversaries($filters);
        $this->logAction('report_export', ['summary' => "Anniversaries report exported (view={$view})", 'row_count' => count($people)]);

        $headers = ['First Name', 'Last Name', 'Badge #', 'Department', 'Hire Date', 'Years of Service', 'Milestone', 'Next Anniversary', 'Days Until Anniversary'];
        $rows = array_map(function (array $p): array {
            $years = (int)$p['years_of_service'];
            $milestones = [];
            foreach ([1, 5, 10, 15, 20, 25, 30] as $m) {
                if ($years >= $m) $milestones[] = "{$m}-Year";
            }
            $milestone = empty($milestones) ? '' : end($milestones);
            return [
                $p['first_name'],
                $p['last_name'],
                $p['badge_number'],
                $p['department_name'] ?? '',
                $p['hire_date'],
                $years,
                $milestone,
                $p['next_anniversary'],
                $p['days_until_anniversary'],
            ];
        }, $people);

        $viewLabels = [
            'upcoming'   => 'All (sorted by next anniversary)',
            'upcoming30' => 'Upcoming within 30 days',
            'upcoming60' => 'Upcoming within 60 days',
            'upcoming90' => 'Upcoming within 90 days',
            '5plus'      => '5+ Years of Service',
            '10plus'     => '10+ Years of Service',
            '15plus'     => '15+ Years of Service',
            '20plus'     => '20+ Years of Service',
        ];
        $params = ['View' => $viewLabels[$view] ?? $view];
        if ($deptId) $params['Department ID'] = $deptId;

        $this->exportCsvWithMeta(
            'anniversaries-' . date('Y-m-d') . '.csv',
            'Service Anniversaries Report',
            $params, $headers, $rows
        );
    }

    // =========================================================
    // HR Activity Report
    // =========================================================

    public function hrActivityReport(): Response
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);

        [$dateFrom, $dateTo, $periodLabel] = $this->resolveHrPeriod();
        $requestType = $this->getQuery('request_type');
        $status      = $this->getQuery('status');

        $summary  = $repo->getHrActivitySummary($dateFrom, $dateTo);
        $byMonth  = $repo->getHrActivityByMonth($dateFrom, $dateTo);
        $pending  = $repo->getPendingRequests();

        return $this->render('reporting/hr-activity', [
            'summary'     => $summary,
            'byMonth'     => $byMonth,
            'pending'     => $pending,
            'dateFrom'    => $dateFrom,
            'dateTo'      => $dateTo,
            'periodLabel' => $periodLabel,
            'period'      => $this->getQuery('period') ?: 'last12',
            'requestType' => $requestType,
            'status'      => $status,
        ]);
    }

    public function hrActivityExport(): void
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);

        [$dateFrom, $dateTo, $periodLabel] = $this->resolveHrPeriod();
        $requestType = $this->getQuery('request_type');
        $status      = $this->getQuery('status');
        $tab         = $this->getQuery('tab') ?: 'details';

        if ($tab === 'pending') {
            $data = $repo->getPendingRequests();
            $this->logAction('report_export', ['summary' => 'Pending HR requests exported', 'row_count' => count($data)]);
            $headers = ['Request ID', 'Type', 'Status', 'First Name', 'Last Name', 'Badge #', 'Department', 'Title', 'Effective Date', 'IT Action Due', 'Submitted By', 'Submitted At', 'Days Open'];
            $rows = array_map(fn($r) => [
                $r['request_id'],
                $r['request_type'], $r['status'], $r['first_name'], $r['last_name'],
                $r['badge_number'] ?? '', $r['department'] ?? '', $r['title'] ?? '',
                $r['start_or_effective_date'] ?? '', $r['it_action_due_at'] ?? '',
                $r['submitted_by'], $r['submitted_at'], $r['days_open'],
            ], $data);
            $this->exportCsvWithMeta(
                'pending-requests-' . date('Y-m-d') . '.csv',
                'Pending HR Requests Report',
                [], $headers, $rows
            );
        } else {
            $data = $repo->getHrActivityDetails($dateFrom, $dateTo, $requestType, $status);
            $this->logAction('report_export', ['summary' => "HR activity exported ({$periodLabel})", 'row_count' => count($data)]);
            $headers = ['Request ID', 'Type', 'Status', 'First Name', 'Last Name', 'Badge #', 'Department', 'Title', 'Effective Date', 'Lead Days (Notice)', 'Submitted By', 'Submitted At'];
            $rows = array_map(fn($r) => [
                $r['request_id'],
                $r['request_type'], $r['status'], $r['first_name'], $r['last_name'],
                $r['badge_number'] ?? '', $r['department'] ?? '', $r['title'] ?? '',
                $r['start_or_effective_date'] ?? '', $r['lead_days'] ?? '',
                $r['submitted_by'], $r['submitted_at'],
            ], $data);
            $params = ['Period' => $periodLabel, 'Date Range' => "{$dateFrom} to {$dateTo}"];
            if ($requestType) $params['Type'] = $requestType;
            if ($status)      $params['Status'] = $status;
            $this->exportCsvWithMeta(
                "hr-activity-{$dateFrom}-{$dateTo}.csv",
                'HR Activity Report',
                $params, $headers, $rows
            );
        }
    }

    // =========================================================
    // Employee Movement Report
    // =========================================================

    public function employeeMovementReport(): Response
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);

        $filters = $this->buildMovementFilters();
        $page    = max(1, (int)($this->getQuery('page') ?: 1));
        $offset  = ($page - 1) * self::PAGE_SIZE;

        $movements  = $repo->getEmployeeMovements($filters, self::PAGE_SIZE, $offset);
        $total      = $repo->countEmployeeMovements($filters);
        $totalPages = (int) ceil($total / self::PAGE_SIZE);
        $movSummary = $repo->getMovementSummary(90);

        return $this->render('reporting/employee-movement', [
            'movements'  => $movements,
            'movSummary' => $movSummary,
            'filters'    => $filters,
            'page'       => $page,
            'totalPages' => $totalPages,
            'total'      => $total,
        ]);
    }

    public function employeeMovementExport(): void
    {
        $this->requireHrOrAdmin();
        $pdo     = $this->getPdo();
        $repo    = new ReportingRepository($pdo);
        $filters = $this->buildMovementFilters();

        $data = $repo->getEmployeeMovements($filters, 10000, 0);
        $this->logAction('report_export', ['summary' => 'Employee movement exported', 'row_count' => count($data)]);

        $headers = ['Request ID', 'Type', 'Status', 'First Name', 'Last Name', 'Badge #', 'Department', 'Title', 'Effective Date', 'Submitted By', 'Submitted At'];
        $rows = array_map(fn($r) => [
            $r['request_id'],
            $r['request_type'], $r['status'], $r['first_name'], $r['last_name'],
            $r['badge_number'] ?? '', $r['department'] ?? '', $r['title'] ?? '',
            $r['start_or_effective_date'] ?? '', $r['submitted_by'], $r['submitted_at'],
        ], $data);

        $params = [];
        if (!empty($filters['request_type'])) $params['Type']       = $filters['request_type'];
        if (!empty($filters['department']))    $params['Department'] = $filters['department'];
        if (!empty($filters['date_from']))     $params['From']       = $filters['date_from'];
        if (!empty($filters['date_to']))       $params['To']         = $filters['date_to'];
        if (!empty($filters['search']))        $params['Search']     = $filters['search'];

        $this->exportCsvWithMeta(
            'employee-movement-' . date('Y-m-d') . '.csv',
            'Employee Movement Report',
            $params, $headers, $rows
        );
    }

    // =========================================================
    // HR Compliance Report
    // =========================================================

    public function hrComplianceReport(): Response
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);

        $tab = $this->getQuery('tab') ?: 'out_of_compliance';

        // Auto-flag any newly overdue requests before rendering
        (new \App\Repositories\HrRequestRepository($pdo))->checkAndFlagOverdue();

        $summary          = $repo->getHrComplianceSummary();
        $noJobCodes       = $tab === 'no_job_codes'       ? $repo->getPeopleWithoutJobCodes()      : [];
        $noProxCard       = $tab === 'no_prox_card'       ? $repo->getPeopleWithoutProxCards()     : [];
        $noDepartment     = $tab === 'no_department'      ? $repo->getPeopleWithoutDepartment()    : [];
        $pendingRequests  = $tab === 'pending'            ? $repo->getPendingRequests()            : [];
        $outOfCompliance  = $tab === 'out_of_compliance'  ? $repo->getOutOfComplianceRequests()   : [];
        $neverStarted     = $tab === 'never_started'      ? $repo->getNeverStartedRequests()      : [];

        return $this->render('reporting/hr-compliance', [
            'summary'         => $summary,
            'noJobCodes'      => $noJobCodes,
            'noProxCard'      => $noProxCard,
            'noDepartment'    => $noDepartment,
            'pendingRequests' => $pendingRequests,
            'outOfCompliance' => $outOfCompliance,
            'neverStarted'    => $neverStarted,
            'tab'             => $tab,
        ]);
    }

    public function hrComplianceExport(): void
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);
        $tab  = $this->getQuery('tab') ?: 'no_job_codes';

        if ($tab === 'no_prox_card') {
            $data = $repo->getPeopleWithoutProxCards();
            $this->logAction('report_export', ['summary' => 'People without prox cards exported', 'row_count' => count($data)]);
            $headers = ['First Name', 'Last Name', 'Badge #', 'Department', 'Status', 'Record Added'];
            $rows = array_map(fn($r) => [
                $r['first_name'], $r['last_name'], $r['badge_number'],
                $r['department_name'] ?? '', $r['status'], $r['created_at'],
            ], $data);
            $this->exportCsvWithMeta('no-prox-card-' . date('Y-m-d') . '.csv', 'HR Compliance: No Prox Card', [], $headers, $rows);
        } elseif ($tab === 'no_department') {
            $data = $repo->getPeopleWithoutDepartment();
            $this->logAction('report_export', ['summary' => 'People without department exported', 'row_count' => count($data)]);
            $headers = ['First Name', 'Last Name', 'Badge #', 'Status', 'Record Added'];
            $rows = array_map(fn($r) => [
                $r['first_name'], $r['last_name'], $r['badge_number'],
                $r['status'], $r['created_at'],
            ], $data);
            $this->exportCsvWithMeta('no-department-' . date('Y-m-d') . '.csv', 'HR Compliance: No Department Assigned', [], $headers, $rows);
        } elseif ($tab === 'pending') {
            $data = $repo->getPendingRequests();
            $this->logAction('report_export', ['summary' => 'Pending requests exported', 'row_count' => count($data)]);
            $headers = ['Request ID', 'Type', 'Status', 'First Name', 'Last Name', 'Badge #', 'Department', 'Title', 'Effective Date', 'IT Action Due', 'Submitted By', 'Submitted At', 'Days Open'];
            $rows = array_map(fn($r) => [
                $r['request_id'],
                $r['request_type'], $r['status'], $r['first_name'], $r['last_name'],
                $r['badge_number'] ?? '', $r['department'] ?? '', $r['title'] ?? '',
                $r['start_or_effective_date'] ?? '', $r['it_action_due_at'] ?? '',
                $r['submitted_by'], $r['submitted_at'], $r['days_open'],
            ], $data);
            $this->exportCsvWithMeta('pending-requests-' . date('Y-m-d') . '.csv', 'HR Compliance: Pending Requests', [], $headers, $rows);
        } elseif ($tab === 'out_of_compliance') {
            $data = $repo->getOutOfComplianceRequests();
            $this->logAction('report_export', ['summary' => 'Out-of-compliance requests exported', 'row_count' => count($data)]);
            $headers = ['Request ID', 'Type', 'Status', 'First Name', 'Last Name', 'Badge #', 'Department', 'Title', 'Effective Date', 'IT Deadline', 'Hours Overdue', 'Flagged At', 'Submitted By', 'Submitted At'];
            $rows = array_map(fn($r) => [
                $r['request_id'], $r['request_type'], $r['status'],
                $r['first_name'], $r['last_name'], $r['badge_number'] ?? '',
                $r['department'] ?? '', $r['title'] ?? '',
                $r['start_or_effective_date'] ?? '', $r['it_action_due_at'] ?? '',
                round((float)$r['hours_overdue'], 1), $r['compliance_flagged_at'] ?? '',
                $r['submitted_by'], $r['submitted_at'],
            ], $data);
            $this->exportCsvWithMeta('out-of-compliance-' . date('Y-m-d') . '.csv', 'HR Compliance: Out-of-Compliance Requests', [], $headers, $rows);
        } elseif ($tab === 'never_started') {
            $data = $repo->getNeverStartedRequests();
            $this->logAction('report_export', ['summary' => 'Never-started requests exported', 'row_count' => count($data)]);
            $headers = ['Request ID', 'Type', 'First Name', 'Last Name', 'Badge #', 'Department', 'Title', 'Start Date', 'IT Deadline', 'Hours Until Deadline', 'Submitted By', 'Submitted At'];
            $rows = array_map(fn($r) => [
                $r['request_id'], $r['request_type'],
                $r['first_name'], $r['last_name'], $r['badge_number'] ?? '',
                $r['department'] ?? '', $r['title'] ?? '',
                $r['start_or_effective_date'] ?? '', $r['it_action_due_at'] ?? '',
                round((float)$r['hours_remaining'], 1),
                $r['submitted_by'], $r['submitted_at'],
            ], $data);
            $this->exportCsvWithMeta('never-started-' . date('Y-m-d') . '.csv', 'HR Compliance: Never-Started Requests', [], $headers, $rows);
        } else {
            $data = $repo->getPeopleWithoutJobCodes();
            $this->logAction('report_export', ['summary' => 'People without job codes exported', 'row_count' => count($data)]);
            $headers = ['First Name', 'Last Name', 'Badge #', 'Department', 'Status', 'Record Added'];
            $rows = array_map(fn($r) => [
                $r['first_name'], $r['last_name'], $r['badge_number'],
                $r['department_name'] ?? '', $r['status'], $r['created_at'],
            ], $data);
            $this->exportCsvWithMeta('no-job-codes-' . date('Y-m-d') . '.csv', 'HR Compliance: No Job Codes Assigned', [], $headers, $rows);
        }
    }

    // =========================================================
    // Reconciliation Report
    // =========================================================

    public function reconciliationReport(): Response
    {
        $this->requireHrOrAdmin();
        $pdo       = $this->getPdo();
        $repo      = new ReportingRepository($pdo);
        $reconRepo = new ReconciliationResultRepository($pdo);

        $filters     = $this->buildReconFilters();
        $issueFilter = $filters['issue'] ?? null;

        // Fetch all rows matching the non-issue filters, then enrich.
        // The issue filter is applied in PHP after enrichment because the raw
        // `issues` JSONB column is never updated when a row is manually linked —
        // only `person_issues` (computed by enrichment) is authoritative.
        $rawResults = $repo->getReconciliationReport($filters);
        $allResults = $this->enrichReconResults($pdo, $rawResults);

        if ($issueFilter !== null) {
            $allResults = array_values(array_filter(
                $allResults,
                fn($r) => in_array($issueFilter, $r['person_issues'] ?? [], true)
            ));
        }

        $total      = count($allResults);
        $page       = max(1, (int)($this->getQuery('page') ?: 1));
        $offset     = ($page - 1) * self::PAGE_SIZE;
        $results    = array_slice($allResults, $offset, self::PAGE_SIZE);
        $totalPages = (int) ceil($total / self::PAGE_SIZE);

        $summary = $reconRepo->getSourceSystemSummary();
        $systems = $repo->getDistinctSourceSystems();

        return $this->render('reporting/reconciliation', [
            'results'    => $results,
            'summary'    => $summary,
            'systems'    => $systems,
            'filters'    => $filters,
            'page'       => $page,
            'totalPages' => $totalPages,
            'total'      => $total,
        ]);
    }

    public function reconciliationExport(): void
    {
        $this->requireHrOrAdmin();
        $pdo     = $this->getPdo();
        $repo    = new ReportingRepository($pdo);
        $filters = $this->buildReconFilters();

        $issueFilter = $filters['issue'] ?? null;
        $rawResults  = $repo->getReconciliationReport($filters);
        $results     = $this->enrichReconResults($pdo, $rawResults);

        if ($issueFilter !== null) {
            $results = array_values(array_filter(
                $results,
                fn($r) => in_array($issueFilter, $r['person_issues'] ?? [], true)
            ));
        }

        $this->logAction('report_export', [
            'summary'   => 'Reconciliation report exported',
            'filters'   => json_encode($filters),
            'row_count' => count($results),
        ]);

        $headers = [
            'Source System', 'Connector ID (External)', 'Connector Name', 'Connector Badge #',
            'Matched Person: First', 'Matched Person: Last', 'Matched Person: Badge #', 'Matched Person: Status',
            'Manually Linked: First', 'Manually Linked: Last', 'Manually Linked: Badge #',
            'Link Status', 'Confidence Score', 'Issues / Flags', 'Service Account',
            'Linked By', 'Linked At', 'Last Scanned (Matched At)',
        ];

        $params = [];
        if (!empty($filters['source_system'])) $params['Source System'] = $filters['source_system'];
        if (!empty($filters['link_status']))   $params['Link Status']   = $filters['link_status'];
        if (!empty($filters['issue']))         $params['Issue Filter']  = $filters['issue'];
        if (!empty($filters['search']))        $params['Search']        = $filters['search'];

        $rows = array_map(function (array $r): array {
            $effectiveIssues = $r['person_issues'] ?? (json_decode($r['issues'] ?? '[]', true) ?? []);
            return [
                $r['source_system'] ?? '',
                $r['external_id'] ?? '',
                $r['connector_name'] ?? '',
                $r['connector_badge'] ?? '',
                $r['first_name'] ?? '',
                $r['last_name'] ?? '',
                $r['person_badge'] ?? '',
                $r['person_status'] ?? '',
                $r['linked_first_name'] ?? '',
                $r['linked_last_name'] ?? '',
                $r['linked_badge'] ?? '',
                $r['link_status'] ?? '',
                $r['confidence_score'] ?? '',
                implode(', ', $effectiveIssues),
                $r['is_service_account'] ? 'Yes' : 'No',
                $r['linked_by'] ?? '',
                $r['linked_at'] ?? '',
                $r['matched_at'] ?? '',
            ];
        }, $results);

        $this->exportCsvWithMeta(
            'reconciliation-report-' . date('Y-m-d') . '.csv',
            'Access Reconciliation Report',
            $params, $headers, $rows
        );
    }

    // =========================================================
    // Ghost Access Report
    // =========================================================

    public function ghostAccessReport(): Response
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);

        $filters = [];
        if ($src    = $this->getQuery('source_system')) $filters['source_system'] = $src;
        if ($search = $this->getQuery('search'))        $filters['search']        = $search;

        $results = $repo->getGhostAccessReport($filters);
        $summary = $repo->getGhostSummaryBySource();
        $systems = $repo->getDistinctSourceSystems();

        return $this->render('reporting/ghost-access', [
            'results' => $results,
            'summary' => $summary,
            'systems' => $systems,
            'filters' => $filters,
        ]);
    }

    public function ghostAccessExport(): void
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);

        $filters = [];
        if ($src    = $this->getQuery('source_system')) $filters['source_system'] = $src;
        if ($search = $this->getQuery('search'))        $filters['search']        = $search;

        $results = $repo->getGhostAccessReport($filters);

        $this->logAction('report_export', [
            'summary'   => 'Ghost access report exported',
            'filters'   => json_encode($filters),
            'row_count' => count($results),
        ]);

        $headers = ['Source System', 'Connector ID (External)', 'Connector Name', 'Connector Badge #', 'Issues / Flags', 'Raw Data: Email', 'Raw Data: Department', 'Last Scanned (Matched At)'];

        $params = [];
        if (!empty($filters['source_system'])) $params['Source System'] = $filters['source_system'];
        if (!empty($filters['search']))        $params['Search']        = $filters['search'];

        $rows = array_map(function (array $r): array {
            $issues  = json_decode($r['issues'] ?? '[]', true) ?? [];
            $rawData = json_decode($r['raw_data'] ?? '{}', true) ?? [];
            return [
                $r['source_system'] ?? '',
                $r['external_id'] ?? '',
                $r['connector_name'] ?? '',
                $r['connector_badge'] ?? '',
                implode(', ', $issues),
                $rawData['email'] ?? $rawData['Email'] ?? $rawData['mail'] ?? '',
                $rawData['department'] ?? $rawData['Department'] ?? $rawData['dept'] ?? '',
                $r['matched_at'] ?? '',
            ];
        }, $results);

        $this->exportCsvWithMeta(
            'ghost-access-report-' . date('Y-m-d') . '.csv',
            'Ghost Access Report',
            $params, $headers, $rows
        );
    }

    // =========================================================
    // Access Matrix Compliance Report
    // =========================================================

    public function accessMatrixReport(): Response
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);

        $jobCodeCoverage      = $repo->getJobCodeCoverage();
        $systemCoverage       = $repo->getSystemCoverage();
        $departmentCompliance = $repo->getDepartmentCompliance();
        $unusedSystems        = array_values(array_filter($systemCoverage, fn($s) => (int)$s['active_job_code_count'] === 0));

        return $this->render('reporting/access-matrix', [
            'jobCodeCoverage'      => $jobCodeCoverage,
            'systemCoverage'       => $systemCoverage,
            'departmentCompliance' => $departmentCompliance,
            'unusedSystems'        => $unusedSystems,
        ]);
    }

    public function accessMatrixExport(): void
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);
        $tab  = $this->getQuery('tab') ?: 'job_codes';

        if ($tab === 'systems') {
            $data = $repo->getSystemCoverage();
            $this->logAction('report_export', ['summary' => 'System coverage exported', 'row_count' => count($data)]);
            $headers = ['System Name', 'Active', 'Total Job Codes Mapped', 'Active Job Codes', 'Has Coverage'];
            $rows = array_map(fn($r) => [
                $r['system_name'],
                $r['active'] ? 'Yes' : 'No',
                $r['job_code_count'],
                $r['active_job_code_count'],
                (int)$r['active_job_code_count'] > 0 ? 'Yes' : 'No',
            ], $data);
            $this->exportCsvWithMeta('system-coverage-' . date('Y-m-d') . '.csv', 'Access Matrix: System Coverage', [], $headers, $rows);
        } elseif ($tab === 'departments') {
            $data = $repo->getDepartmentCompliance();
            $this->logAction('report_export', ['summary' => 'Department compliance exported', 'row_count' => count($data)]);
            $headers = ['Department', 'Active', 'Active People', 'Mapped Job Codes', 'Covered People', 'Coverage %'];
            $rows = array_map(function (array $r): array {
                $activePeople = (int)$r['active_people'];
                $covered      = (int)$r['covered_people'];
                $coveragePct  = $activePeople > 0 ? round($covered / $activePeople * 100, 1) : 0;
                return [
                    $r['department_name'],
                    $r['active'] ? 'Yes' : 'No',
                    $activePeople,
                    $r['mapped_job_codes'],
                    $covered,
                    $coveragePct . '%',
                ];
            }, $data);
            $this->exportCsvWithMeta('department-compliance-' . date('Y-m-d') . '.csv', 'Access Matrix: Department Compliance', [], $headers, $rows);
        } else {
            $data = $repo->getJobCodeCoverage();
            $this->logAction('report_export', ['summary' => 'Job code coverage exported', 'row_count' => count($data)]);
            $headers = ['Job Code', 'Description', 'Active', 'People Assigned', 'System Count', 'Systems'];
            $rows = array_map(function (array $r): array {
                $systems = json_decode($r['systems'] ?? '[]', true) ?? [];
                return [
                    $r['job_code'],
                    $r['description'] ?? '',
                    $r['active'] ? 'Yes' : 'No',
                    $r['person_count'],
                    count($systems),
                    implode(', ', array_column($systems, 'system_name')),
                ];
            }, $data);
            $this->exportCsvWithMeta('job-code-coverage-' . date('Y-m-d') . '.csv', 'Access Matrix: Job Code Coverage', [], $headers, $rows);
        }
    }

    // =========================================================
    // Audit Trail Report
    // =========================================================

    public function auditTrailReport(): Response
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);

        $filters    = $this->buildAuditFilters();
        $page       = max(1, (int)($this->getQuery('page') ?: 1));
        $offset     = ($page - 1) * self::PAGE_SIZE;

        $logs       = $repo->getAuditTrail($filters, self::PAGE_SIZE, $offset);
        $total      = $repo->countAuditTrail($filters);
        $actions    = $repo->getDistinctAuditActions();
        $totalPages = (int) ceil($total / self::PAGE_SIZE);

        return $this->render('reporting/audit-trail', [
            'logs'       => $logs,
            'filters'    => $filters,
            'actions'    => $actions,
            'page'       => $page,
            'totalPages' => $totalPages,
            'total'      => $total,
        ]);
    }

    public function auditTrailExport(): void
    {
        $this->requireHrOrAdmin();
        $pdo     = $this->getPdo();
        $repo    = new ReportingRepository($pdo);
        $filters = $this->buildAuditFilters();

        $logs = $repo->getAuditTrail($filters, 10000, 0);

        $this->logAction('report_export', [
            'summary'   => 'Audit trail exported',
            'filters'   => json_encode($filters),
            'row_count' => count($logs),
        ]);

        $headers = ['Timestamp (UTC)', 'User', 'Action', 'Badge #', 'Summary', 'Details', 'IP Address'];

        $params = [];
        if (!empty($filters['action']))       $params['Action']       = $filters['action'];
        if (!empty($filters['username']))     $params['User']         = $filters['username'];
        if (!empty($filters['badge_number'])) $params['Badge #']      = $filters['badge_number'];
        if (!empty($filters['date_from']))    $params['From']         = $filters['date_from'];
        if (!empty($filters['date_to']))      $params['To']           = $filters['date_to'];

        $rows = array_map(function (array $log): array {
            $decoded = json_decode($log['details'] ?? '{}', true) ?? [];
            $summary = $decoded['summary'] ?? '';
            unset($decoded['summary']);
            $detailStr = empty($decoded) ? '' : implode('; ', array_map(
                fn($k, $v) => is_array($v) ? "{$k}: " . json_encode($v) : "{$k}: {$v}",
                array_keys($decoded), $decoded
            ));
            return [
                $log['created_at'], $log['username'], $log['action'],
                $log['badge_number'] ?? '', $summary, $detailStr,
                $log['ip_address'] ?? '',
            ];
        }, $logs);

        $this->exportCsvWithMeta(
            'audit-trail-' . date('Y-m-d') . '.csv',
            'Audit Trail Report',
            $params, $headers, $rows
        );
    }

    // =========================================================
    // Compliance Dashboard
    // =========================================================

    public function complianceDashboard(): Response
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);

        $filters = [];
        if ($v = $this->getQuery('source_system')) $filters['source_system'] = $v;
        if ($v = $this->getQuery('search'))        $filters['search']        = $v;
        if ($v = $this->getQuery('min_days'))      $filters['min_days']      = (int)$v;

        $ghostSummary = $repo->getGhostComplianceSummary();
        $ghosts       = $repo->getGhostComplianceDetails($filters);
        $metrics      = $repo->getTerminationComplianceMetrics();
        $systems      = $repo->getDistinctSourceSystems();

        return $this->render('reporting/compliance-dashboard', [
            'ghostSummary' => $ghostSummary,
            'ghosts'       => $ghosts,
            'metrics'      => $metrics,
            'systems'      => $systems,
            'filters'      => $filters,
        ]);
    }

    public function complianceDashboardExport(): void
    {
        $this->requireHrOrAdmin();
        $pdo  = $this->getPdo();
        $repo = new ReportingRepository($pdo);

        $filters = [];
        if ($v = $this->getQuery('source_system')) $filters['source_system'] = $v;
        if ($v = $this->getQuery('search'))        $filters['search']        = $v;
        if ($v = $this->getQuery('min_days'))      $filters['min_days']      = (int)$v;

        $ghosts = $repo->getGhostComplianceDetails($filters);

        $this->logAction('report_export', [
            'summary'   => 'Ghost compliance dashboard exported',
            'filters'   => json_encode($filters),
            'row_count' => count($ghosts),
        ]);

        $params = [];
        if (!empty($filters['source_system'])) $params['Source System']  = $filters['source_system'];
        if (!empty($filters['search']))        $params['Search']         = $filters['search'];
        if (!empty($filters['min_days']))      $params['Min Days Overdue'] = $filters['min_days'];

        $headers = [
            'First Name', 'Last Name', 'Badge #',
            'Termination Date', 'Days Overdue', 'Risk Level',
            'Active Systems', 'System Count',
        ];

        $rows = array_map(fn($r) => [
            $r['first_name'],
            $r['last_name'],
            $r['badge_number'],
            $r['termination_date'] ?? '',
            $r['days_overdue'] ?? '',
            strtoupper($r['risk_level']),
            implode(', ', $r['active_systems'] ?? []),
            $r['system_count'],
        ], $ghosts);

        $this->exportCsvWithMeta(
            'ghost-compliance-' . date('Y-m-d') . '.csv',
            'Ghost Access Compliance Dashboard',
            $params, $headers, $rows
        );
    }

    // =========================================================
    // Executive Summary Dashboard
    // =========================================================

    public function executiveSummary(): Response
    {
        $this->requireHrOrAdmin();
        $pdo       = $this->getPdo();
        $repo      = new ReportingRepository($pdo);
        $reconRepo = new ReconciliationResultRepository($pdo);

        $dateFrom = date('Y-m-d', strtotime('-12 months'));
        $dateTo   = date('Y-m-d');

        $activeHeadcount    = $repo->getActiveHeadcount();
        $turnoverSummary    = $repo->getTurnoverSummary($dateFrom, $dateTo);
        $turnoverByMonth    = $repo->getTurnoverByMonth($dateFrom, $dateTo);
        $hrActivitySummary  = $repo->getHrActivitySummary($dateFrom, $dateTo);
        $hrActivityByMonth  = $repo->getHrActivityByMonth($dateFrom, $dateTo);
        $complianceSummary  = $repo->getHrComplianceSummary();
        $ghostSummary       = $repo->getGhostSummaryBySource();
        $ghostMetrics       = $repo->getGhostComplianceSummary();
        $termMetrics        = $repo->getTerminationComplianceMetrics(90);
        $upcomingAnn        = $repo->getUpcomingAnniversaryCounts();
        $movSummary         = $repo->getMovementSummary(90);
        $reconSummary       = $reconRepo->getSourceSystemSummary();
        $totalGhosts        = array_sum(array_column($ghostSummary, 'ghost_count'));

        return $this->render('reporting/executive-summary', [
            'activeHeadcount'    => $activeHeadcount,
            'turnoverSummary'    => $turnoverSummary,
            'turnoverByMonth'    => $turnoverByMonth,
            'hrActivitySummary'  => $hrActivitySummary,
            'hrActivityByMonth'  => $hrActivityByMonth,
            'complianceSummary'  => $complianceSummary,
            'ghostSummary'       => $ghostSummary,
            'ghostMetrics'       => $ghostMetrics,
            'termMetrics'        => $termMetrics,
            'upcomingAnn'        => $upcomingAnn,
            'movSummary'         => $movSummary,
            'reconSummary'       => $reconSummary,
            'totalGhosts'        => $totalGhosts,
            'dateFrom'           => $dateFrom,
            'dateTo'             => $dateTo,
        ]);
    }

    // =========================================================
    // Helpers
    // =========================================================

    /**
     * Resolves [dateFrom, dateTo, label] from period query param.
     * period: last12 | ytd | custom (uses date_from / date_to params)
     */
    private function resolveTurnoverPeriod(): array
    {
        $period = $this->getQuery('period') ?: 'last12';

        if ($period === 'mtd') {
            $dateFrom = date('Y-m-01');
            $dateTo   = date('Y-m-d');
            $label    = 'Month to Date (' . date('F Y') . ')';
        } elseif ($period === 'qtd') {
            $qStart   = (int)ceil((int)date('n') / 3) * 3 - 2;
            $dateFrom = date('Y-') . str_pad((string)$qStart, 2, '0', STR_PAD_LEFT) . '-01';
            $dateTo   = date('Y-m-d');
            $label    = 'Quarter to Date (Q' . (int)ceil(date('n') / 3) . ' ' . date('Y') . ')';
        } elseif ($period === 'ytd') {
            $dateFrom = date('Y-01-01');
            $dateTo   = date('Y-m-d');
            $label    = 'Year to Date (' . date('Y') . ')';
        } elseif ($period === 'custom') {
            $dateFrom = $this->getQuery('date_from') ?: date('Y-m-d', strtotime('-12 months'));
            $dateTo   = $this->getQuery('date_to')   ?: date('Y-m-d');
            $label    = 'Custom: ' . $dateFrom . ' – ' . $dateTo;
        } else {
            $dateFrom = date('Y-m-d', strtotime('-12 months'));
            $dateTo   = date('Y-m-d');
            $label    = 'Last 12 Months';
        }

        return [$dateFrom, $dateTo, $label];
    }

    /**
     * Same period logic as turnover — reused for HR Activity.
     */
    private function resolveHrPeriod(): array
    {
        return $this->resolveTurnoverPeriod();
    }

    private function buildMovementFilters(): array
    {
        $filters = [];
        if ($v = $this->getQuery('request_type')) $filters['request_type'] = $v;
        if ($v = $this->getQuery('department'))   $filters['department']   = $v;
        if ($v = $this->getQuery('date_from'))    $filters['date_from']    = $v;
        if ($v = $this->getQuery('date_to'))      $filters['date_to']      = $v;
        if ($v = $this->getQuery('search'))       $filters['search']       = $v;
        return $filters;
    }

    /**
     * Run ReconciliationService::enrichResultsWithPersonStatus() on a flat result
     * array.  This computes `person_issues` for every row using the same business
     * rules as the admin reconciliation page, so manual links, service accounts,
     * and terminated employees are all classified correctly.
     */
    private function enrichReconResults(\PDO $pdo, array $rawResults): array
    {
        if (empty($rawResults)) {
            return [];
        }

        $reconRepo    = new ReconciliationResultRepository($pdo);
        $reconService = new \App\Services\ReconciliationService(
            $pdo,
            new \App\Repositories\ConnectorImportRepository($pdo),
            new \App\Repositories\PersonRepository($pdo),
            new \App\Repositories\JobCodeRepository($pdo),
            $reconRepo,
            new \App\Repositories\AuditLogRepository($pdo),
            new \App\Repositories\PersonJobCodeRepository($pdo)
        );

        return $reconService->enrichResultsWithPersonStatus($rawResults);
    }

    private function buildReconFilters(): array
    {
        $filters = [];
        if ($v = $this->getQuery('source_system')) $filters['source_system'] = $v;
        if ($v = $this->getQuery('issue'))         $filters['issue']         = $v;
        if ($v = $this->getQuery('link_status'))   $filters['link_status']   = $v;
        if ($v = $this->getQuery('search'))        $filters['search']        = $v;
        return $filters;
    }

    private function buildAuditFilters(): array
    {
        $filters = [];
        if ($v = $this->getQuery('action'))       $filters['action']       = $v;
        if ($v = $this->getQuery('username'))     $filters['username']     = $v;
        if ($v = $this->getQuery('badge_number')) $filters['badge_number'] = $v;
        if ($v = $this->getQuery('date_from'))    $filters['date_from']    = $v;
        if ($v = $this->getQuery('date_to'))      $filters['date_to']      = $v;
        return $filters;
    }
}

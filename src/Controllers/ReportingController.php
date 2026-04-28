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
        $details    = $repo->getTurnoverDetails($dateFrom, $dateTo, $requestType);

        return $this->render('reporting/turnover', [
            'summary'     => $summary,
            'byDept'      => $byDept,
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
            $headers = ['Department', 'Hires', 'Terminations', 'Transfers', 'Net Change'];
            $rows = array_map(fn($r) => [
                $r['department'], $r['hires'], $r['terminations'], $r['transfers'], $r['net_change'],
            ], $data);
            $this->exportCsv("turnover-by-dept-{$dateFrom}-{$dateTo}.csv", $headers, $rows);
        } else {
            $data = $repo->getTurnoverDetails($dateFrom, $dateTo, $requestType);
            $this->logAction('report_export', ['summary' => "Turnover details exported ({$periodLabel})", 'row_count' => count($data)]);
            $headers = ['Type', 'First Name', 'Last Name', 'Badge', 'Department', 'Title', 'Effective Date', 'Submitted By'];
            $rows = array_map(fn($r) => [
                $r['request_type'],
                $r['first_name'],
                $r['last_name'],
                $r['badge_number'] ?? '',
                $r['department'] ?? '',
                $r['title'] ?? '',
                $r['start_or_effective_date'],
                $r['submitted_by'],
            ], $data);
            $this->exportCsv("turnover-{$dateFrom}-{$dateTo}.csv", $headers, $rows);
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

        $headers = ['First Name', 'Last Name', 'Badge', 'Department', 'Hire Date', 'Years of Service', 'Next Anniversary', 'Days Until'];
        $rows = array_map(fn($p) => [
            $p['first_name'],
            $p['last_name'],
            $p['badge_number'],
            $p['department_name'] ?? '',
            $p['hire_date'],
            $p['years_of_service'],
            $p['next_anniversary'],
            $p['days_until_anniversary'],
        ], $people);

        $this->exportCsv('anniversaries-' . date('Y-m-d') . '.csv', $headers, $rows);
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
            $headers = ['Type', 'Status', 'First Name', 'Last Name', 'Badge', 'Department', 'Effective Date', 'Submitted By', 'Submitted At', 'Days Open'];
            $rows = array_map(fn($r) => [
                $r['request_type'], $r['status'], $r['first_name'], $r['last_name'],
                $r['badge_number'] ?? '', $r['department'] ?? '',
                $r['start_or_effective_date'] ?? '', $r['submitted_by'],
                $r['submitted_at'], $r['days_open'],
            ], $data);
            $this->exportCsv('pending-requests-' . date('Y-m-d') . '.csv', $headers, $rows);
        } else {
            $data = $repo->getHrActivityDetails($dateFrom, $dateTo, $requestType, $status);
            $this->logAction('report_export', ['summary' => "HR activity exported ({$periodLabel})", 'row_count' => count($data)]);
            $headers = ['Type', 'Status', 'First Name', 'Last Name', 'Badge', 'Department', 'Title', 'Effective Date', 'Lead Days', 'Submitted By', 'Submitted At'];
            $rows = array_map(fn($r) => [
                $r['request_type'], $r['status'], $r['first_name'], $r['last_name'],
                $r['badge_number'] ?? '', $r['department'] ?? '', $r['title'] ?? '',
                $r['start_or_effective_date'] ?? '', $r['lead_days'] ?? '',
                $r['submitted_by'], $r['submitted_at'],
            ], $data);
            $this->exportCsv("hr-activity-{$dateFrom}-{$dateTo}.csv", $headers, $rows);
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

        $headers = ['Type', 'Status', 'First Name', 'Last Name', 'Badge', 'Department', 'Title', 'Effective Date', 'Submitted By'];
        $rows = array_map(fn($r) => [
            $r['request_type'], $r['status'], $r['first_name'], $r['last_name'],
            $r['badge_number'] ?? '', $r['department'] ?? '', $r['title'] ?? '',
            $r['start_or_effective_date'] ?? '', $r['submitted_by'],
        ], $data);

        $this->exportCsv('employee-movement-' . date('Y-m-d') . '.csv', $headers, $rows);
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
            $headers = ['First Name', 'Last Name', 'Badge', 'Department', 'Added'];
            $rows = array_map(fn($r) => [$r['first_name'], $r['last_name'], $r['badge_number'], $r['department_name'] ?? '', $r['created_at']], $data);
            $this->exportCsv('no-prox-card-' . date('Y-m-d') . '.csv', $headers, $rows);
        } elseif ($tab === 'no_department') {
            $data = $repo->getPeopleWithoutDepartment();
            $this->logAction('report_export', ['summary' => 'People without department exported', 'row_count' => count($data)]);
            $headers = ['First Name', 'Last Name', 'Badge', 'Added'];
            $rows = array_map(fn($r) => [$r['first_name'], $r['last_name'], $r['badge_number'], $r['created_at']], $data);
            $this->exportCsv('no-department-' . date('Y-m-d') . '.csv', $headers, $rows);
        } elseif ($tab === 'pending') {
            $data = $repo->getPendingRequests();
            $this->logAction('report_export', ['summary' => 'Pending requests exported', 'row_count' => count($data)]);
            $headers = ['Type', 'Status', 'First Name', 'Last Name', 'Badge', 'Department', 'Effective Date', 'Submitted By', 'Submitted At', 'Days Open'];
            $rows = array_map(fn($r) => [
                $r['request_type'], $r['status'], $r['first_name'], $r['last_name'],
                $r['badge_number'] ?? '', $r['department'] ?? '',
                $r['start_or_effective_date'] ?? '', $r['submitted_by'],
                $r['submitted_at'], $r['days_open'],
            ], $data);
            $this->exportCsv('pending-requests-' . date('Y-m-d') . '.csv', $headers, $rows);
        } elseif ($tab === 'out_of_compliance') {
            $data = $repo->getOutOfComplianceRequests();
            $this->logAction('report_export', ['summary' => 'Out-of-compliance requests exported', 'row_count' => count($data)]);
            $headers = ['ID', 'Type', 'First Name', 'Last Name', 'Badge', 'Effective Date', 'IT Deadline', 'Hours Overdue', 'Flagged At', 'Submitted By'];
            $rows = array_map(fn($r) => [
                $r['request_id'], $r['request_type'], $r['first_name'], $r['last_name'],
                $r['badge_number'] ?? '', $r['start_or_effective_date'] ?? '',
                $r['it_action_due_at'] ?? '', round((float)$r['hours_overdue'], 1),
                $r['compliance_flagged_at'] ?? '', $r['submitted_by'],
            ], $data);
            $this->exportCsv('out-of-compliance-' . date('Y-m-d') . '.csv', $headers, $rows);
        } elseif ($tab === 'never_started') {
            $data = $repo->getNeverStartedRequests();
            $this->logAction('report_export', ['summary' => 'Never-started requests exported', 'row_count' => count($data)]);
            $headers = ['ID', 'First Name', 'Last Name', 'Badge', 'Start Date', 'IT Deadline', 'Hours Remaining', 'Submitted By'];
            $rows = array_map(fn($r) => [
                $r['request_id'], $r['first_name'], $r['last_name'],
                $r['badge_number'] ?? '', $r['start_or_effective_date'] ?? '',
                $r['it_action_due_at'] ?? '', round((float)$r['hours_remaining'], 1),
                $r['submitted_by'],
            ], $data);
            $this->exportCsv('never-started-' . date('Y-m-d') . '.csv', $headers, $rows);
        } else {
            $data = $repo->getPeopleWithoutJobCodes();
            $this->logAction('report_export', ['summary' => 'People without job codes exported', 'row_count' => count($data)]);
            $headers = ['First Name', 'Last Name', 'Badge', 'Department', 'Added'];
            $rows = array_map(fn($r) => [$r['first_name'], $r['last_name'], $r['badge_number'], $r['department_name'] ?? '', $r['created_at']], $data);
            $this->exportCsv('no-job-codes-' . date('Y-m-d') . '.csv', $headers, $rows);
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
            'Source System', 'Connector ID', 'Connector Name', 'Connector Badge',
            'Person First', 'Person Last', 'Person Badge', 'Person Status',
            'Linked First', 'Linked Last', 'Linked Badge',
            'Link Status', 'Confidence', 'Status (Effective)', 'Service Account', 'Matched At',
        ];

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
                $r['matched_at'] ?? '',
            ];
        }, $results);

        $this->exportCsv('reconciliation-report-' . date('Y-m-d') . '.csv', $headers, $rows);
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

        $headers = ['Source System', 'Connector ID', 'Connector Name', 'Connector Badge', 'Issues', 'Matched At'];
        $rows = array_map(function (array $r): array {
            $issues = json_decode($r['issues'] ?? '[]', true) ?? [];
            return [
                $r['source_system'] ?? '',
                $r['external_id'] ?? '',
                $r['connector_name'] ?? '',
                $r['connector_badge'] ?? '',
                implode(', ', $issues),
                $r['matched_at'] ?? '',
            ];
        }, $results);

        $this->exportCsv('ghost-access-report-' . date('Y-m-d') . '.csv', $headers, $rows);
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
            $headers = ['System Name', 'Active', 'Total Job Codes', 'Active Job Codes'];
            $rows = array_map(fn($r) => [
                $r['system_name'], $r['active'] ? 'Yes' : 'No',
                $r['job_code_count'], $r['active_job_code_count'],
            ], $data);
            $this->exportCsv('system-coverage-' . date('Y-m-d') . '.csv', $headers, $rows);
        } elseif ($tab === 'departments') {
            $data = $repo->getDepartmentCompliance();
            $this->logAction('report_export', ['summary' => 'Department compliance exported', 'row_count' => count($data)]);
            $headers = ['Department', 'Active', 'Active People', 'Mapped Job Codes', 'Covered People'];
            $rows = array_map(fn($r) => [
                $r['department_name'], $r['active'] ? 'Yes' : 'No',
                $r['active_people'], $r['mapped_job_codes'], $r['covered_people'],
            ], $data);
            $this->exportCsv('department-compliance-' . date('Y-m-d') . '.csv', $headers, $rows);
        } else {
            $data = $repo->getJobCodeCoverage();
            $this->logAction('report_export', ['summary' => 'Job code coverage exported', 'row_count' => count($data)]);
            $headers = ['Job Code', 'Description', 'Active', 'People Assigned', 'Systems'];
            $rows = array_map(function (array $r): array {
                $systems  = json_decode($r['systems'] ?? '[]', true) ?? [];
                return [
                    $r['job_code'], $r['description'] ?? '',
                    $r['active'] ? 'Yes' : 'No', $r['person_count'],
                    implode(', ', array_column($systems, 'system_name')),
                ];
            }, $data);
            $this->exportCsv('job-code-coverage-' . date('Y-m-d') . '.csv', $headers, $rows);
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

        $headers = ['Time', 'User', 'Action', 'Badge Number', 'Summary', 'IP Address'];
        $rows = array_map(function (array $log): array {
            $decoded = json_decode($log['details'] ?? '{}', true) ?? [];
            return [
                $log['created_at'], $log['username'], $log['action'],
                $log['badge_number'] ?? '', $decoded['summary'] ?? '',
                $log['ip_address'] ?? '',
            ];
        }, $logs);

        $this->exportCsv('audit-trail-' . date('Y-m-d') . '.csv', $headers, $rows);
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

        if ($period === 'ytd') {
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

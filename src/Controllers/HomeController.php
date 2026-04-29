<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Security\Session;
use App\Views\View;
use App\Repositories\PersonRepository;
use App\Repositories\HrRequestRepository;
use App\Repositories\ReconciliationResultRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\DepartmentRepository;
use App\Connectors\ConnectorManager;
use App\Repositories\AlertRepository;
use PDO;

class HomeController extends BaseController
{
    public function index(): Response
    {
        $u     = $this->requireLogin();
        $roles = $u['roles'] ?? [];
        $isAdmin = in_array('admin', $roles, true);
        $isHr    = in_array('hr', $roles, true) || $isAdmin;

        $pdo = $this->getPdo();

        $personRepo  = new PersonRepository($pdo);
        $requestRepo = new HrRequestRepository($pdo);

        // ── Shared stats (all users) ──────────────────────────────────────
        $activePeopleCount = $personRepo->countActive();
        $terminatedCount   = (int) $pdo->query(
            "SELECT COUNT(*) FROM people WHERE status = 'terminated'"
        )->fetchColumn();

        // ── HR data ───────────────────────────────────────────────────────
        $recentRequests      = [];
        $requestTypeCounts   = ['new_hire' => 0, 'transfer' => 0, 'termination' => 0, 'rehire' => 0];
        $departmentBreakdown = [];

        if ($isHr) {
            $recentRequests = $requestRepo->listRecent(8);

            $stmt = $pdo->query("
                SELECT request_type::text AS request_type, COUNT(*) AS cnt
                FROM hr_requests
                WHERE submitted_at >= NOW() - INTERVAL '30 days'
                GROUP BY request_type
            ");
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $requestTypeCounts[$row['request_type']] = (int) $row['cnt'];
            }

            // People per active department, plus unassigned bucket
            $stmt = $pdo->query("
                SELECT d.department_name, COUNT(p.person_id) AS people_count
                FROM departments d
                LEFT JOIN people p ON p.department_id = d.department_id AND p.status = 'active'
                WHERE d.active = TRUE
                GROUP BY d.department_id, d.department_name
                ORDER BY people_count DESC, d.department_name
            ");
            $departmentBreakdown = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $unassigned = (int) $pdo->query("
                SELECT COUNT(*) FROM people WHERE status = 'active' AND department_id IS NULL
            ")->fetchColumn();

            if ($unassigned > 0) {
                $departmentBreakdown[] = ['department_name' => '(Unassigned)', 'people_count' => $unassigned];
            }
        }

        // ── Admin data ────────────────────────────────────────────────────
        $reconSummary = [];
        $connectors   = [];
        $recentAudit  = [];
        $adminCounts  = [];
        $unreadAlerts = 0;

        if ($isAdmin) {
            $reconRepo       = new ReconciliationResultRepository($pdo);
            $auditRepo       = new AuditLogRepository($pdo);
            $manager         = new ConnectorManager($pdo);

            $reconSummary = $reconRepo->getSourceSystemSummary();
            $connectors   = array_values($manager->getAllConnectorDefinitions());
            $recentAudit  = $auditRepo->getRecent(8);
            $unreadAlerts = (new AlertRepository($pdo))->countUnacknowledged();

            $totalCorrect = 0;
            $totalGhost   = 0;
            $totalIssues  = 0;
            $totalSvc     = 0;
            $totalRecon   = 0;

            foreach ($reconSummary as $row) {
                $totalCorrect += (int) $row['correct'];
                $totalGhost   += (int) $row['ghost'];
                $totalIssues  += (int) $row['access_issues'];
                $totalSvc     += (int) $row['service_accounts'];
                $totalRecon   += (int) $row['total'];
            }

            $adminCounts = [
                'systems'       => (int) $pdo->query("SELECT COUNT(*) FROM systems WHERE active = TRUE")->fetchColumn(),
                'job_codes'     => (int) $pdo->query("SELECT COUNT(*) FROM job_codes WHERE active = TRUE")->fetchColumn(),
                'departments'   => (int) $pdo->query("SELECT COUNT(*) FROM departments WHERE active = TRUE")->fetchColumn(),
                'custom_fields' => (int) $pdo->query("SELECT COUNT(*) FROM people_custom_fields WHERE active = TRUE")->fetchColumn(),
                'recon_total'   => $totalRecon,
                'recon_correct' => $totalCorrect,
                'recon_ghost'   => $totalGhost,
                'recon_issues'  => $totalIssues,
                'recon_svc'     => $totalSvc,
            ];
        }

        $html = View::render('home/index', [
            'user'                => $u,
            'roles'               => $roles,
            'isAdmin'             => $isAdmin,
            'isHr'                => $isHr,
            'activePeopleCount'   => $activePeopleCount,
            'terminatedCount'     => $terminatedCount,
            'recentRequests'      => $recentRequests,
            'requestTypeCounts'   => $requestTypeCounts,
            'departmentBreakdown' => $departmentBreakdown,
            'reconSummary'        => $reconSummary,
            'connectors'          => $connectors,
            'recentAudit'         => $recentAudit,
            'adminCounts'         => $adminCounts,
            'unreadAlerts'        => $unreadAlerts,
        ]);

        return new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html);
    }

    public function me(): Response
    {
        $u = $this->requireLogin();
        return new Response(
            200,
            ['Content-Type' => 'application/json; charset=utf-8'],
            json_encode($u, JSON_PRETTY_PRINT) . "\n"
        );
    }

    public function admin(): Response
    {
        $this->requireAdmin();
        header('Location: /admin/access-matrix');
        exit;
    }
}

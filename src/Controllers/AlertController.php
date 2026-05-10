<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Repositories\AlertRepository;
use App\Repositories\AuditLogRepository;
use App\Security\Session;
use App\Services\AlertService;

class AlertController extends BaseController
{
    private const PAGE_SIZE = 50;

    // ─────────────────────────────────────────────────────────────
    // GET /admin/alerts
    // ─────────────────────────────────────────────────────────────

    public function index(): Response
    {
        $this->requireAdmin();
        $pdo  = $this->getPdo();
        $repo = new AlertRepository($pdo);

        $filters    = $this->buildFilters();
        $page       = max(1, (int)($this->getQuery('page') ?: 1));
        $offset     = ($page - 1) * self::PAGE_SIZE;
        $alerts     = $repo->listWithFilters($filters, self::PAGE_SIZE, $offset);
        $total      = $repo->countWithFilters($filters);
        $totalPages = (int) ceil($total / self::PAGE_SIZE);
        $unread     = $repo->countUnacknowledged();
        $types      = $repo->getDistinctTypes();
        $alertCfg   = require __DIR__ . '/../../config/alerts.php';

        return $this->render('admin/alerts', [
            'alerts'     => $alerts,
            'filters'    => $filters,
            'page'       => $page,
            'totalPages' => $totalPages,
            'total'      => $total,
            'unread'     => $unread,
            'types'      => $types,
            'alertCfg'   => $alertCfg,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // POST /admin/alerts/acknowledge  (AJAX / JSON)
    // ─────────────────────────────────────────────────────────────

    public function acknowledge(): Response
    {
        $this->requireAdmin();
        if ($err = $this->checkCsrfTokenForAjax()) {
            return $err;
        }

        $alertId  = (int) $this->getPost('alert_id');
        $user     = Session::user();
        $username = $user['username'] ?? 'unknown';

        if ($alertId <= 0) {
            return new Response(400, ['Content-Type' => 'application/json'],
                json_encode(['ok' => false, 'error' => 'Invalid alert ID']));
        }

        $pdo  = $this->getPdo();
        $repo = new AlertRepository($pdo);
        $ok   = $repo->acknowledge($alertId, $username);

        if ($ok) {
            $this->logAction('alert_acknowledged', [
                'summary'  => "Alert #{$alertId} acknowledged",
                'alert_id' => $alertId,
            ]);
        }

        return new Response(200, ['Content-Type' => 'application/json'],
            json_encode(['ok' => $ok, 'csrf_token' => Session::csrfToken()]));
    }

    // ─────────────────────────────────────────────────────────────
    // POST /admin/alerts/acknowledge-all
    // ─────────────────────────────────────────────────────────────

    public function acknowledgeAll(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/alerts');

        $user     = Session::user();
        $username = $user['username'] ?? 'unknown';
        $pdo      = $this->getPdo();
        $repo     = new AlertRepository($pdo);
        $count    = $repo->acknowledgeAll($username);

        $this->logAction('alert_acknowledge_all', [
            'summary' => "Acknowledged all unread alerts ({$count} total)",
            'count'   => $count,
        ]);

        \App\Http\Flash::set('success', "Acknowledged {$count} alert(s).");
        header('Location: /admin/alerts');
        exit;
    }

    // ─────────────────────────────────────────────────────────────
    // POST /admin/alerts/run
    // ─────────────────────────────────────────────────────────────

    public function run(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/alerts');

        $user     = Session::user();
        $username = $user['username'] ?? 'system';
        $pdo      = $this->getPdo();

        $service  = new AlertService($pdo, new AlertRepository($pdo), new AuditLogRepository($pdo));
        $generated = $service->detect($username);
        $count     = count($generated);

        $this->logAction('alert_run_manual', [
            'summary'          => "Manual alert detection: {$count} new alert(s) generated",
            'alerts_generated' => $count,
        ]);

        $msg = $count > 0
            ? "Detection complete: {$count} new alert(s) generated."
            : "Detection complete: no new alerts (conditions not met or dedup suppressed).";
        \App\Http\Flash::set($count > 0 ? 'success' : 'info', $msg);
        header('Location: /admin/alerts');
        exit;
    }

    // ─────────────────────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────────────────────

    private function buildFilters(): array
    {
        $filters = [];
        $acked   = $this->getQuery('is_acknowledged');
        if ($acked === '0') {
            $filters['is_acknowledged'] = false;
        } elseif ($acked === '1') {
            $filters['is_acknowledged'] = true;
        }
        if ($v = $this->getQuery('alert_type')) $filters['alert_type'] = $v;
        if ($v = $this->getQuery('severity'))   $filters['severity']   = $v;
        if ($v = $this->getQuery('date_from'))  $filters['date_from']  = $v;
        if ($v = $this->getQuery('date_to'))    $filters['date_to']    = $v;
        return $filters;
    }
}

<?php

declare(strict_types=1);

namespace Modules\LeaveManagement;

use App\Core\Module;
use App\Core\ModuleRegistry;
use App\Database\Connection;

/**
 * Leave Management Module
 *
 * Frames leave-of-absence as an access-governance event:
 *   On LOA    → access is SUSPENDED (not removed) — entitlements preserved
 *   On return → access RESTORED to prior state
 *
 * Intentionally out of scope: leave balance, accruals, scheduling, payroll.
 * In scope: who is on leave, what access is affected, full audit trail.
 */
final class LeaveManagementModule extends Module
{
    public function init(): void
    {
        require_once __DIR__ . '/LeaveEventRepository.php';
        try {
            $cfg = require __DIR__ . '/../../config/database.php';
            $pdo = Connection::pdo($cfg);
            $pdo->exec((string) file_get_contents(__DIR__ . '/install.sql'));
        } catch (\Throwable $e) {
            error_log('LeaveManagement schema init failed: ' . $e->getMessage());
        }
    }

    public function register(ModuleRegistry $registry): void
    {
        require_once __DIR__ . '/LeaveEventRepository.php';
        require_once __DIR__ . '/LeaveController.php';

        // Routes
        $registry->addRoute('GET',  '/m/leave-management',         [LeaveController::class, 'index'],      'hr');
        $registry->addRoute('GET',  '/m/leave-management/new',      [LeaveController::class, 'newForm'],    'hr');
        $registry->addRoute('POST', '/m/leave-management/new',      [LeaveController::class, 'newSubmit'],  'hr');
        $registry->addRoute('GET',  '/m/leave-management/detail',   [LeaveController::class, 'detail'],     'hr');
        $registry->addRoute('POST', '/m/leave-management/start',          [LeaveController::class, 'startLeave'],     'hr');
        $registry->addRoute('POST', '/m/leave-management/log-system-action',  [LeaveController::class, 'logSystemAction'],     'hr');
        $registry->addRoute('POST', '/m/leave-management/bulk-log-system-action', [LeaveController::class, 'bulkLogSystemAction'], 'hr');
        $registry->addRoute('POST', '/m/leave-management/return',   [LeaveController::class, 'markReturn'], 'hr');
        $registry->addRoute('POST', '/m/leave-management/cancel',   [LeaveController::class, 'cancel'],     'hr');
        $registry->addRoute('GET',  '/m/leave-management/history',  [LeaveController::class, 'history'],    'hr');
        $registry->addRoute('GET',  '/m/leave-management/export',   [LeaveController::class, 'export'],     'hr');

        // HR dropdown menu item
        $registry->addMenuItem('hr', [
            'label' => 'Leave of Absence',
            'url'   => '/m/leave-management',
            'icon'  => '&#9201;',
        ]);

        // Dashboard widget
        $registry->addWidget('leave-loa-overview', function (): string {
            try {
                $cfg         = require __DIR__ . '/../../config/database.php';
                $loaCfg      = require __DIR__ . '/config.php';
                $pdo         = Connection::pdo($cfg);
                $repo        = new LeaveEventRepository($pdo);
                $onLeave     = $repo->countByStatus(['on_leave']);
                $pending     = $repo->countByStatus(['pending']);
                $onlySystems = $loaCfg['it_checklist_systems'] ?? [];

                $itPending = $repo->countPendingItActions('suspend', $onlySystems)
                           + $repo->countPendingItActions('restore', $onlySystems);
            } catch (\Throwable) {
                $onLeave = $pending = '—';
                $itPending = 0;
            }

            $activeTotal = is_int($onLeave) && is_int($pending)
                ? $onLeave + $pending
                : '—';

            $itBadge = $itPending > 0
                ? '<div style="margin-top:8px;padding:5px 10px;background:#fff5eb;border:1px solid #fbd38d;border-left:3px solid #dd6b20;border-radius:5px;font-size:0.79rem;font-weight:700;color:#c05621">'
                  . '&#9201; ' . $itPending . ' event' . ($itPending !== 1 ? 's' : '') . ' with pending IT actions'
                  . '</div>'
                : '';

            return '<div style="font-size:0.86rem;font-weight:600;color:#2d3748;margin-bottom:8px">&#9201; Leave of Absence</div>'
                . '<div style="display:flex;gap:20px;margin-bottom:10px">'
                . '<div style="text-align:center">'
                .   '<div style="font-size:1.8rem;font-weight:700;color:#c05621">' . $onLeave . '</div>'
                .   '<div style="font-size:0.75rem;color:#718096;line-height:1.2">On Leave</div>'
                . '</div>'
                . '<div style="text-align:center">'
                .   '<div style="font-size:1.8rem;font-weight:700;color:#d69e2e">' . $activeTotal . '</div>'
                .   '<div style="font-size:0.75rem;color:#718096;line-height:1.2">Total Active</div>'
                . '</div>'
                . '</div>'
                . $itBadge
                . '<a href="/m/leave-management" style="font-size:0.82rem;color:#3182ce;text-decoration:none;' . ($itPending > 0 ? 'margin-top:8px;display:inline-block' : '') . '">Manage Leave Events &rsaquo;</a>';
        }, 'home', 'hr');

        // Report card
        $registry->addReportType('leave-history', [
            'label'       => 'Leave History',
            'url'         => '/m/leave-management/history',
            'description' => 'Full audit trail of LOA governance events — access suspensions, approvals, and returns.',
            'icon'        => '&#9201;',
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Modules\LeaveManagement;

use App\Core\Module;
use App\Core\ModuleRegistry;
use App\Http\Response;
use App\Security\Session;

/**
 * Leave Management Module — Example
 *
 * Frames "leave of absence" as an access-governance event:
 *   On LOA  → access should be SUSPENDED (not removed)
 *   On return → access RESTORED to prior state
 *
 * This is intentionally a stub.  It demonstrates how to:
 *   - register a route
 *   - add a menu item to the HR dropdown
 *   - add a dashboard widget
 *   - add a card to /reports
 *
 * Module data lives ONLY in the module — no core schemas are touched.
 */
final class LeaveManagementModule extends Module
{
    public function register(ModuleRegistry $registry): void
    {
        // Routes — must live under /m/leave-management/
        $registry->addRoute('GET', '/m/leave-management',          [self::class, 'index'], 'hr');
        $registry->addRoute('GET', '/m/leave-management/policies', [self::class, 'policies'], 'hr');

        // HR menu item
        $registry->addMenuItem('hr', [
            'label' => 'Leave of Absence',
            'url'   => '/m/leave-management',
            'icon'  => '&#9201;',
        ]);

        // Dashboard widget — visible to HR + admin
        $registry->addWidget('leave-loa-overview', function (): string {
            return '<div style="font-size:0.86rem;font-weight:600;color:#2d3748;margin-bottom:6px">Leave of Absence (Module)</div>'
                 . '<div style="font-size:0.82rem;color:#718096;margin-bottom:10px">Tracks LOA events as access-suspension triggers.</div>'
                 . '<a href="/m/leave-management" style="font-size:0.82rem;color:#3182ce;text-decoration:none">Open Leave Management &rsaquo;</a>';
        }, 'home', 'hr');

        // Add a card to /reports
        $registry->addReportType('leave-history', [
            'label'       => 'Leave History',
            'url'         => '/m/leave-management',
            'description' => 'Historical LOA events used to drive access suspension/restore.',
            'icon'        => '&#9201;',
        ]);
    }

    // =========================================================
    // Controller methods (invoked by the router)
    // =========================================================

    public static function index(): Response
    {
        if (!Session::hasRole('hr') && !Session::hasRole('admin')) {
            return self::denied();
        }

        $html = self::renderTemplate('index', [
            'pageTitle' => 'Leave of Absence',
            'rows'      => [],
        ]);
        return new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html);
    }

    public static function policies(): Response
    {
        if (!Session::hasRole('hr') && !Session::hasRole('admin')) {
            return self::denied();
        }
        $html = self::renderTemplate('index', [
            'pageTitle' => 'Leave Policies',
            'rows'      => [],
        ]);
        return new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html);
    }

    private static function denied(): Response
    {
        return new Response(403, ['Content-Type' => 'text/html; charset=utf-8'],
            '<h1>403 Forbidden</h1><p>HR role required.</p>');
    }

    private static function renderTemplate(string $name, array $data): string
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
        return (string) ob_get_clean();
    }
}

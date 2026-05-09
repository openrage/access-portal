<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Http\Router;
use App\Http\Response;
use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\HomeController;
use App\Controllers\HrController;
use App\Controllers\PersonController;
use App\Controllers\ReportingController;
use App\Controllers\AlertController;
use App\Controllers\UserManagementController;
use App\Controllers\EmailNotificationsController;

// Start Session
$sessionCfg = require __DIR__ . '/../config/session.php';
\App\Security\Session::start($sessionCfg);

// Global exception handler - show detailed errors during development
set_exception_handler(function (Throwable $e): void {
    http_response_code(500);
    header("Content-Type: text/plain; charset=utf-8");
    echo "500 Server Error\n\n";
    echo "Error: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . " on line " . $e->getLine() . "\n\n";
    echo "Stack trace:\n" . $e->getTraceAsString();
});

// Simple fail helper
$fail = function (int $code, string $msg): Response {
    return new Response($code, ["Content-Type" => "text/plain; charset=utf-8"], $msg . "\n");
};

$getPdo = function () {
    $db = require __DIR__ . '/../config/database.php';
    return \App\Database\Connection::pdo($db);
};

// Router
$router = new Router();

// ========================
// Auth Routes
// ========================
$router->get("/login", [AuthController::class, 'showLogin']);
$router->post("/login", [AuthController::class, 'login']);
$router->get("/logout", [AuthController::class, 'logout']);

// ========================
// Home Routes
// ========================
$router->get("/", [HomeController::class, 'index']);
$router->get("/me", [HomeController::class, 'me']);
$router->get("/admin", [HomeController::class, 'admin']);

// ========================
// Admin Routes
// ========================
$router->get("/admin/access-matrix",            [AdminController::class, 'accessMatrix']);
$router->get("/admin/access-matrix/full",       [AdminController::class, 'accessMatrixFull']);
$router->post("/admin/access-matrix/save",      [AdminController::class, 'saveAccessMatrixJobCode']);
$router->get("/admin/edit-access-matrix",       [AdminController::class, 'editAccessMatrix']);
$router->post("/admin/update-access-matrix",    [AdminController::class, 'updateAccessMatrix']);

// Systems
$router->get("/admin/systems", [AdminController::class, 'systems']);
$router->get("/admin/new-system", [AdminController::class, 'newSystemForm']);
$router->post("/admin/create-system", [AdminController::class, 'createSystem']);
$router->get("/admin/edit-system", [AdminController::class, 'editSystemForm']);
$router->post("/admin/update-system", [AdminController::class, 'updateSystem']);
$router->post("/admin/delete-system", [AdminController::class, 'deleteSystem']);

// Connectors
$router->get("/admin/connectors", [AdminController::class, 'connectors']);
$router->get("/admin/connector-imports", [AdminController::class, 'connectorImports']);
$router->get("/admin/edit-connector", [AdminController::class, 'editConnectorForm']);
$router->post("/admin/save-connector-config", [AdminController::class, 'saveConnectorConfig']);
$router->post("/admin/run-connector", [AdminController::class, 'runConnector']);

// Job Codes
$router->get("/admin/job-codes", [AdminController::class, 'jobCodes']);
$router->get("/admin/new-job-code", [AdminController::class, 'newJobCodeForm']);
$router->post("/admin/create-job-code", [AdminController::class, 'createJobCode']);
$router->get("/admin/edit-job-code", [AdminController::class, 'editJobCodeForm']);
$router->post("/admin/update-job-code", [AdminController::class, 'updateJobCode']);
$router->post("/admin/delete-job-code", [AdminController::class, 'deleteJobCode']);

// Departments
$router->get("/admin/departments", [AdminController::class, 'departments']);
$router->get("/admin/new-department", [AdminController::class, 'newDepartmentForm']);
$router->post("/admin/create-department", [AdminController::class, 'createDepartment']);
$router->get("/admin/edit-department", [AdminController::class, 'editDepartmentForm']);
$router->post("/admin/update-department", [AdminController::class, 'updateDepartment']);
$router->post("/admin/delete-department", [AdminController::class, 'deleteDepartment']);

// Reconciliation
$router->get("/admin/reconciliation", [AdminController::class, 'reconciliation']);
$router->post("/admin/run-reconciliation", [AdminController::class, 'runReconciliation']);
$router->post("/admin/reconciliation/link", [AdminController::class, 'reconciliationLink']);
$router->post("/admin/reconciliation/mark-correct", [AdminController::class, 'reconciliationMarkCorrect']);
$router->post("/admin/reconciliation/bulk-link", [AdminController::class, 'reconciliationBulkLink']);
$router->post("/admin/reconciliation/unlink", [AdminController::class, 'reconciliationUnlink']);
$router->post("/admin/reconciliation/set-service-account", [AdminController::class, 'reconciliationSetServiceAccount']);
$router->post("/admin/reconciliation/clear-all", [AdminController::class, 'reconciliationClearAll']);
$router->get("/admin/people/search", [AdminController::class, 'peopleSearch']);

// Connector Mappings
$router->get("/admin/connector-mappings", [AdminController::class, 'connectorMappings']);
$router->post("/admin/add-connector-mapping", [AdminController::class, 'addConnectorMapping']);
$router->post("/admin/remove-connector-mapping", [AdminController::class, 'removeConnectorMapping']);

// Custom Fields
$router->get("/admin/custom-fields", [AdminController::class, 'customFields']);
$router->get("/admin/new-custom-field", [AdminController::class, 'newCustomFieldForm']);
$router->post("/admin/create-custom-field", [AdminController::class, 'createCustomField']);
$router->get("/admin/edit-custom-field", [AdminController::class, 'editCustomFieldForm']);
$router->post("/admin/update-custom-field", [AdminController::class, 'updateCustomField']);
$router->post("/admin/delete-custom-field", [AdminController::class, 'deleteCustomField']);

// Alerts
$router->get("/admin/alerts",                      [AlertController::class, 'index']);
$router->post("/admin/alerts/acknowledge",         [AlertController::class, 'acknowledge']);
$router->post("/admin/alerts/acknowledge-all",     [AlertController::class, 'acknowledgeAll']);
$router->post("/admin/alerts/run",                 [AlertController::class, 'run']);

// User & Role Management
$router->get("/admin/users",         [UserManagementController::class, 'users']);
$router->get("/admin/users/new",     [UserManagementController::class, 'newUserForm']);
$router->post("/admin/users/create", [UserManagementController::class, 'createUser']);
$router->get("/admin/users/edit",    [UserManagementController::class, 'editUserForm']);
$router->post("/admin/users/update", [UserManagementController::class, 'updateUser']);
$router->post("/admin/users/delete", [UserManagementController::class, 'deleteUser']);

// Email Notifications
$router->get("/admin/email-notifications",                       [EmailNotificationsController::class, 'index']);
$router->get("/admin/email-notifications/edit",                  [EmailNotificationsController::class, 'editForm']);
$router->post("/admin/email-notifications/toggle",               [EmailNotificationsController::class, 'toggleEvent']);
$router->post("/admin/email-notifications/groups/add",           [EmailNotificationsController::class, 'addGroup']);
$router->post("/admin/email-notifications/groups/update",        [EmailNotificationsController::class, 'updateGroup']);
$router->post("/admin/email-notifications/groups/toggle",        [EmailNotificationsController::class, 'toggleGroup']);
$router->post("/admin/email-notifications/groups/delete",        [EmailNotificationsController::class, 'deleteGroup']);
$router->post("/admin/email-notifications/recipients/add",       [EmailNotificationsController::class, 'addRecipient']);
$router->post("/admin/email-notifications/recipients/delete",    [EmailNotificationsController::class, 'deleteRecipient']);
$router->post("/admin/email-notifications/recipients/toggle",    [EmailNotificationsController::class, 'toggleRecipient']);

// AD Group Sync
$router->get("/admin/ad-sync",                       [UserManagementController::class, 'adSync']);
$router->post("/admin/ad-sync/add-mapping",          [UserManagementController::class, 'addAdMapping']);
$router->post("/admin/ad-sync/toggle-mapping",       [UserManagementController::class, 'toggleAdMapping']);
$router->post("/admin/ad-sync/delete-mapping",       [UserManagementController::class, 'deleteAdMapping']);
$router->post("/admin/ad-sync/import-from-config",   [UserManagementController::class, 'importFromConfig']);
$router->post("/admin/ad-sync/run",                  [UserManagementController::class, 'runAdSync']);

// ========================
// People Routes
// ========================
$router->get("/people", [PersonController::class, 'index']);
$router->get("/people/export", [PersonController::class, 'export']);
$router->get("/people/edit", [PersonController::class, 'editForm']);
$router->post("/people/edit", [PersonController::class, 'editSubmit']);

// ========================
// HR Routes
// ========================
$router->get("/hr/requests",          [HrController::class, 'requests']);
$router->get("/hr/requests/export",   [HrController::class, 'exportRequests']);

// Request detail & IT workflow
$router->get("/hr/request",                [HrController::class, 'requestDetail']);
$router->post("/hr/request/action",        [HrController::class, 'logRequestAction']);
$router->post("/hr/request/status",        [HrController::class, 'updateRequestStatus']);
$router->post("/hr/request/never-started",  [HrController::class, 'markNeverStarted']);
$router->post("/hr/request/system-action",      [HrController::class, 'logSystemAction']);
$router->post("/hr/request/bulk-system-action", [HrController::class, 'logBulkSystemAction']);

$router->get("/hr/new-hire",  [HrController::class, 'newHireForm']);
$router->post("/hr/new-hire", [HrController::class, 'newHireSubmit']);

$router->get("/hr/transfer",  [HrController::class, 'transferForm']);
$router->post("/hr/transfer", [HrController::class, 'transferSubmit']);

$router->get("/hr/termination",  [HrController::class, 'terminationForm']);
$router->post("/hr/termination", [HrController::class, 'terminationSubmit']);

$router->get("/hr/terminated-people", [HrController::class, 'terminatedPeople']);

$router->get("/hr/rehire",  [HrController::class, 'rehireForm']);
$router->post("/hr/rehire", [HrController::class, 'rehireSubmit']);

$router->get("/hr/audit-log",        [HrController::class, 'auditLog']);
$router->get("/hr/audit-log/export", [HrController::class, 'exportAuditLog']);

// ========================
// Reporting Routes
// ========================
$router->get("/reports",                          [ReportingController::class, 'index']);
$router->get("/reports/executive",                [ReportingController::class, 'executiveSummary']);
$router->get("/reports/turnover",                 [ReportingController::class, 'turnoverReport']);
$router->get("/reports/turnover/export",          [ReportingController::class, 'turnoverExport']);
$router->get("/reports/anniversaries",            [ReportingController::class, 'anniversariesReport']);
$router->get("/reports/anniversaries/export",     [ReportingController::class, 'anniversariesExport']);
$router->get("/reports/hr-activity",              [ReportingController::class, 'hrActivityReport']);
$router->get("/reports/hr-activity/export",       [ReportingController::class, 'hrActivityExport']);
$router->get("/reports/employee-movement",        [ReportingController::class, 'employeeMovementReport']);
$router->get("/reports/employee-movement/export", [ReportingController::class, 'employeeMovementExport']);
$router->get("/reports/hr-compliance",            [ReportingController::class, 'hrComplianceReport']);
$router->get("/reports/hr-compliance/export",     [ReportingController::class, 'hrComplianceExport']);
$router->get("/reports/reconciliation",           [ReportingController::class, 'reconciliationReport']);
$router->get("/reports/reconciliation/export",    [ReportingController::class, 'reconciliationExport']);
$router->get("/reports/ghost-access",             [ReportingController::class, 'ghostAccessReport']);
$router->get("/reports/ghost-access/export",      [ReportingController::class, 'ghostAccessExport']);
$router->get("/reports/access-matrix",            [ReportingController::class, 'accessMatrixReport']);
$router->get("/reports/access-matrix/export",     [ReportingController::class, 'accessMatrixExport']);
$router->get("/reports/audit-trail",              [ReportingController::class, 'auditTrailReport']);
$router->get("/reports/audit-trail/export",       [ReportingController::class, 'auditTrailExport']);
$router->get("/reports/compliance",               [ReportingController::class, 'complianceDashboard']);
$router->get("/reports/compliance/export",        [ReportingController::class, 'complianceDashboardExport']);

// Health checks
$router->get("/health", fn() => new Response(200, ["Content-Type" => "text/plain; charset=utf-8"], "OK\n"));
$router->get("/dbcheck", function () use ($getPdo) {
    $pdo = $getPdo();
    $now = $pdo->query("select now()")->fetchColumn();
    return new Response(200, ["Content-Type" => "text/plain; charset=utf-8"], "DB OK: {$now}\n");
});

// ========================
// Module Engine
// ========================
// Discover modules under /modules and register their routes/menu items/widgets.
// Modules cannot override core routes — module routes must live under /m/{key}/.
\App\Core\ModuleEngine::boot();
\App\Core\ModuleEngine::applyRoutes($router);

// Dispatch the request
$response = $router->dispatch(
    $_SERVER["REQUEST_METHOD"] ?? "GET",
    $_SERVER["REQUEST_URI"] ?? "/"
);

$response->send();

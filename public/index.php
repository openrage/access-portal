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
$router->get("/admin/access-matrix", [AdminController::class, 'accessMatrix']);
$router->get("/admin/edit-access-matrix", [AdminController::class, 'editAccessMatrix']);
$router->post("/admin/update-access-matrix", [AdminController::class, 'updateAccessMatrix']);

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
$router->post("/admin/reconciliation/bulk-link", [AdminController::class, 'reconciliationBulkLink']);
$router->post("/admin/reconciliation/unlink", [AdminController::class, 'reconciliationUnlink']);
$router->post("/admin/reconciliation/set-service-account", [AdminController::class, 'reconciliationSetServiceAccount']);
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
$router->get("/hr/requests", [HrController::class, 'requests']);
$router->get("/hr/requests/export", [HrController::class, 'exportRequests']);
$router->get("/hr/new-hire", [HrController::class, 'newHireForm']);
$router->post("/hr/new-hire", [HrController::class, 'newHireSubmit']);

$router->get("/hr/transfer", [HrController::class, 'transferForm']);
$router->post("/hr/transfer", [HrController::class, 'transferSubmit']);

$router->get("/hr/termination", [HrController::class, 'terminationForm']);
$router->post("/hr/termination", [HrController::class, 'terminationSubmit']);

$router->get("/hr/terminated-people", [HrController::class, 'terminatedPeople']);

$router->get("/hr/rehire", [HrController::class, 'rehireForm']);
$router->post("/hr/rehire", [HrController::class, 'rehireSubmit']);

$router->get("/hr/audit-log", [HrController::class, 'auditLog']);
$router->get("/hr/audit-log/export", [HrController::class, 'exportAuditLog']);

// Health checks
$router->get("/health", fn() => new Response(200, ["Content-Type" => "text/plain; charset=utf-8"], "OK\n"));
$router->get("/dbcheck", function () use ($getPdo) {
    $pdo = $getPdo();
    $now = $pdo->query("select now()")->fetchColumn();
    return new Response(200, ["Content-Type" => "text/plain; charset=utf-8"], "DB OK: {$now}\n");
});

// Dispatch the request
$response = $router->dispatch(
    $_SERVER["REQUEST_METHOD"] ?? "GET",
    $_SERVER["REQUEST_URI"] ?? "/"
);

$response->send();

<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Repositories\DepartmentRepository;
use App\Repositories\JobCodeRepository;
use App\Repositories\SystemRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\ConnectorConfigRepository;
use App\Repositories\ConnectorRunRepository;
use App\Repositories\ReconciliationResultRepository;
use App\Services\ReconciliationService;
use App\Security\Session;
use App\Connectors\ConnectorManager;

class AdminController extends BaseController
{
    public function accessMatrix(): Response
    {
        $this->requireAdmin();

        $pdo = $this->getPdo();
        $jobCodeRepo = new JobCodeRepository($pdo);
        $systemRepo = new SystemRepository($pdo);

        $jobCodes = $jobCodeRepo->listActive();
        $systems = $systemRepo->listActive();
        $mappings = $jobCodeRepo->getAllJobCodeSystemMappings();

        // Rebuild matrix fresh
        $matrix = [];
        foreach ($mappings as $mapping) {
            $matrix[$mapping['job_code_id']][$mapping['system_id']] = true;
        }

        return $this->render('admin/access-matrix', [
            'jobCodes' => $jobCodes,
            'systems' => $systems,
            'matrix' => $matrix,
        ]);
    }

    public function editAccessMatrix(): Response
    {
        $this->requireAdmin();

        $pdo = $this->getPdo();
        $jobCodeRepo = new JobCodeRepository($pdo);
        $systemRepo = new SystemRepository($pdo);

        $jobCodes = $jobCodeRepo->listActive();
        $systems = $systemRepo->listActive();
        $mappings = $jobCodeRepo->getAllJobCodeSystemMappings();

        // Rebuild matrix fresh
        $matrix = [];
        foreach ($mappings as $mapping) {
            $matrix[$mapping['job_code_id']][$mapping['system_id']] = true;
        }

        return $this->render('admin/edit-access-matrix', [
            'jobCodes' => $jobCodes,
            'systems' => $systems,
            'matrix' => $matrix,
        ]);
    }

    public function updateAccessMatrix(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/update-access-matrix');

        $pdo = $this->getPdo();
        $jobCodeRepo = new JobCodeRepository($pdo);
        $auditRepo = new AuditLogRepository($pdo);

        $user = Session::user();
        $username = $user['username'] ?? 'unknown';

        $updates = [];

        // Process all submitted job_ arrays
        foreach ($_POST as $key => $value) {
            if (str_starts_with($key, 'job_') && is_array($value)) {
                $jobCodeId = (int) substr($key, 4);
                $systemIds = array_map('intval', $value);
                $updates[$jobCodeId] = $systemIds;
            }
        }

        try {
            $allJobCodes = $jobCodeRepo->listAll();

            foreach ($allJobCodes as $jc) {
                $jobCodeId = (int)$jc['job_code_id'];
                $jobCodeRepo->setSystemsForJobCode($jobCodeId, $updates[$jobCodeId] ?? []);
            }

            $auditRepo->logAction(
                $username,
                'update_access_matrix',
                null,
                ['updates' => $updates, 'job_code_count' => count($updates)],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            \App\Http\Flash::set('success', 'Access matrix updated successfully.');
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to update access matrix: ' . $e->getMessage());
        }

        header("Location: /admin/access-matrix");
        exit;
    }

    // ====================
    // Systems Management
    // ====================

    public function systems(): Response
    {
        $this->requireAdmin();

        $pdo = $this->getPdo();
        $systemRepo = new SystemRepository($pdo);

        $systems = $systemRepo->listAllWithLinkCount();

        return $this->render('admin/systems', ['systems' => $systems]);
    }

    public function newSystemForm(): Response
    {
        $this->requireAdmin();
        return $this->render('admin/new-system', ['old' => [], 'errors' => []]);
    }

    public function createSystem(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/systems');

        $systemName = trim($_POST['system_name'] ?? '');
        $description = trim($_POST['description'] ?? '');

        $errors = [];
        if (empty($systemName)) {
            $errors['system_name'] = ['System name is required'];
        }

        if (!empty($errors)) {
            return $this->render('admin/new-system', [
                'old' => $_POST,
                'errors' => $errors
            ]);
        }

        $pdo = $this->getPdo();
        $systemRepo = new SystemRepository($pdo);
        $auditRepo = new AuditLogRepository($pdo);

        try {
            $systemId = $systemRepo->create($systemName, $description);

            $user = Session::user();
            $auditRepo->logAction(
                $user['username'] ?? 'unknown',
                'create_system',
                null,
                ['system_id' => $systemId, 'system_name' => $systemName],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            \App\Http\Flash::set('success', 'System created successfully.');
            header("Location: /admin/systems");
            exit;
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to create system: ' . $e->getMessage());
            return $this->render('admin/new-system', [
                'old' => $_POST,
                'errors' => []
            ]);
        }
    }

    public function editSystemForm(): Response
    {
        $this->requireAdmin();

        $systemId = (int)($_GET['system_id'] ?? 0);
        if ($systemId <= 0) {
            \App\Http\Flash::set('error', 'Invalid system ID.');
            header("Location: /admin/systems");
            exit;
        }

        $pdo = $this->getPdo();
        $systemRepo = new SystemRepository($pdo);

        $system = $systemRepo->findById($systemId);
        if (!$system) {
            \App\Http\Flash::set('error', 'System not found.');
            header("Location: /admin/systems");
            exit;
        }

        return $this->render('admin/edit-system', [
            'system' => $system,
            'old' => [],
            'errors' => []
        ]);
    }

    public function updateSystem(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/systems');

        $systemId = (int)($_POST['system_id'] ?? 0);
        if ($systemId <= 0) {
            \App\Http\Flash::set('error', 'Invalid system ID.');
            header("Location: /admin/systems");
            exit;
        }

        $systemName = trim($_POST['system_name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $active = ($_POST['active'] ?? '0') === '1';

        $errors = [];
        if (empty($systemName)) {
            $errors['system_name'] = ['System name is required'];
        }

        if (!empty($errors)) {
            $pdo = $this->getPdo();
            $systemRepo = new SystemRepository($pdo);
            $system = $systemRepo->findById($systemId);
            return $this->render('admin/edit-system', [
                'system' => $system,
                'old' => $_POST,
                'errors' => $errors
            ]);
        }

        $pdo = $this->getPdo();
        $systemRepo = new SystemRepository($pdo);
        $auditRepo = new AuditLogRepository($pdo);

        try {
            $systemRepo->update($systemId, $systemName, $description, $active);

            $user = Session::user();
            $auditRepo->logAction(
                $user['username'] ?? 'unknown',
                'update_system',
                null,
                ['system_id' => $systemId, 'system_name' => $systemName, 'active' => $active],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            \App\Http\Flash::set('success', 'System updated successfully.');
            header("Location: /admin/systems");
            exit;
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to update system: ' . $e->getMessage());
            $system = $systemRepo->findById($systemId);
            return $this->render('admin/edit-system', [
                'system' => $system,
                'old' => $_POST,
                'errors' => []
            ]);
        }
    }

    public function deleteSystem(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/systems');

        $systemId = (int)($_POST['system_id'] ?? 0);
        if ($systemId <= 0) {
            \App\Http\Flash::set('error', 'Invalid system ID.');
            header("Location: /admin/systems");
            exit;
        }

        $pdo = $this->getPdo();
        $systemRepo = new SystemRepository($pdo);
        $auditRepo = new AuditLogRepository($pdo);

        $system = $systemRepo->findById($systemId);
        if (!$system) {
            \App\Http\Flash::set('error', 'System not found.');
            header("Location: /admin/systems");
            exit;
        }

        try {
            $systemRepo->delete($systemId);

            $user = Session::user();
            $auditRepo->logAction(
                $user['username'] ?? 'unknown',
                'delete_system',
                null,
                ['system_id' => $systemId, 'system_name' => $system['system_name']],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            \App\Http\Flash::set('success', 'System deleted successfully.');
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to delete system: ' . $e->getMessage());
        }

        header("Location: /admin/systems");
        exit;
    }

    // ====================
    // Connector Management
    // ====================

    public function connectors(): Response
    {
        $this->requireAdmin();

        $pdo = $this->getPdo();
        $manager = new ConnectorManager($pdo);

        $connectors = $manager->getAllConnectorDefinitions();

        return $this->render('admin/connectors', ['connectors' => $connectors]);
    }

    public function editConnectorForm(): Response
    {
        $this->requireAdmin();
        $connectorKey = trim($_GET['connector'] ?? '');

        if ($connectorKey === '') {
            \App\Http\Flash::set('error', 'Connector not specified.');
            header("Location: /admin/connectors");
            exit;
        }

        $pdo = $this->getPdo();
        $manager = new ConnectorManager($pdo);
        $connector = $manager->getConnectorDefinition($connectorKey);

        if (!$connector) {
            \App\Http\Flash::set('error', 'Connector not found.');
            header("Location: /admin/connectors");
            exit;
        }

        $systemRepo = new \App\Repositories\SystemRepository($pdo);
        $systems = $systemRepo->listActive();

        return $this->render('admin/edit-connector', [
            'connector' => $connector,
            'schema' => $connector['schema'],
            'config' => $connector['config'],
            'systems' => $systems,                 // ← Pass to template
            'errors' => [],
        ]);
    }

    public function saveConnectorConfig(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/connectors');

        $connectorKey = trim($_POST['connector_key'] ?? '');
        $pdo = $this->getPdo();
        $manager = new ConnectorManager($pdo);
        $connector = $manager->getConnectorDefinition($connectorKey);

        if (!$connector) {
            \App\Http\Flash::set('error', 'Connector not found.');
            header("Location: /admin/connectors");
            exit;
        }

        $errors = [];
        $config = [];

        foreach ($connector['schema'] as $field => $meta) {
            $value = trim((string)($_POST[$field] ?? ''));

            if ($meta['type'] === 'password' && $value === '' && isset($connector['config'][$field]) && $connector['config'][$field] !== '') {
                $value = $connector['config'][$field];
            }

            if (!empty($meta['required']) && $value === '') {
                $errors[$field][] = sprintf('%s is required.', $meta['label'] ?? ucfirst($field));
            }

            $config[$field] = $value;
        }

        $active = ($_POST['active'] ?? '0') === '1';

        if (!empty($errors)) {
            $systemRepo = new \App\Repositories\SystemRepository($pdo);
            $systems = $systemRepo->listActive();

            return $this->render('admin/edit-connector', [
                'connector' => $connector,
                'schema' => $connector['schema'],
                'config' => $config,
                'systems' => $systems,
                'errors' => $errors,
            ]);
        }

        try {
            $manager->saveConnectorConfig($connectorKey, $config, $active);
            \App\Http\Flash::set('success', 'Connector configuration saved successfully.');
        } catch (\Throwable $e) {
            \App\Http\Flash::set('error', 'Failed to save connector configuration: ' . $e->getMessage());
        }

        header("Location: /admin/connectors");
        exit;
    }

    public function runConnector(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/connectors');

        $connectorKey = trim($_POST['connector_key'] ?? '');
        $pdo = $this->getPdo();
        $manager = new ConnectorManager($pdo);
        $connector = $manager->getConnectorDefinition($connectorKey);

        if (!$connector) {
            \App\Http\Flash::set('error', 'Connector not found.');
            header("Location: /admin/connectors");
            exit;
        }

        try {
            $user = Session::user();
            $username = $user['username'] ?? 'system';
            $result = $manager->runConnector($connectorKey, [], $username);
            $message = sprintf('Connector executed: %s', $result['status']);

            if (($result['result']['success'] ?? false) === true) {
                \App\Http\Flash::set('success', $message . ' ' . ($result['result']['message'] ?? ''));

                // Run reconciliation after successful import
                try {
                    $service = new ReconciliationService(
                        $pdo,
                        new \App\Repositories\ConnectorImportRepository($pdo),
                        new \App\Repositories\PersonRepository($pdo),
                        new \App\Repositories\JobCodeRepository($pdo),
                        new \App\Repositories\ReconciliationResultRepository($pdo),
                        new \App\Repositories\AuditLogRepository($pdo),
                        new \App\Repositories\PersonJobCodeRepository($pdo)
                    );
                    $stats = $service->reconcile($connectorKey);
                    \App\Http\Flash::set('success', 'Reconciliation completed automatically. Processed: ' . $stats['total_processed']);
                } catch (\Exception $e) {
                    \App\Http\Flash::set('error', 'Connector succeeded but reconciliation failed: ' . $e->getMessage());
                }
            } else {
                \App\Http\Flash::set('error', $message . ' ' . ($result['result']['message'] ?? 'Connector returned failure.'));
            }
        } catch (\Throwable $e) {
            \App\Http\Flash::set('error', 'Connector execution failed: ' . $e->getMessage());
        }

        header("Location: /admin/connectors");
        exit;
    }

    public function connectorImports(): Response
    {
        $this->requireAdmin();

        $connectorKey = trim($_GET['connector'] ?? '');
        $pdo = $this->getPdo();
        $manager = new ConnectorManager($pdo);
        $definition = $manager->getConnectorDefinition($connectorKey);

        if (!$definition) {
            \App\Http\Flash::set('error', 'Connector not found.');
            header("Location: /admin/connectors");
            exit;
        }

        $imports = $manager->getConnectorImports($connectorKey, 200);

        return $this->render('admin/connector-imports', [
            'connector' => $definition,
            'imports' => $imports,
        ]);
    }

    // ====================
    // Job Codes Management
    // ====================

    public function jobCodes(): Response
    {
        $this->requireAdmin();

        $pdo = $this->getPdo();
        $jobCodeRepo = new JobCodeRepository($pdo);

        $jobCodes = $jobCodeRepo->listAll();

        return $this->render('admin/job-codes', ['jobCodes' => $jobCodes]);
    }

    public function newJobCodeForm(): Response
    {
        $this->requireAdmin();
        return $this->render('admin/new-job-code', ['old' => [], 'errors' => []]);
    }

    public function createJobCode(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/job-codes');

        $jobCode = trim($_POST['job_code'] ?? '');
        $description = trim($_POST['description'] ?? '');

        $errors = [];
        if (empty($jobCode)) {
            $errors['job_code'] = ['Job code is required'];
        }

        if (!empty($errors)) {
            return $this->render('admin/new-job-code', [
                'old' => $_POST,
                'errors' => $errors
            ]);
        }

        $pdo = $this->getPdo();
        $jobCodeRepo = new JobCodeRepository($pdo);
        $auditRepo = new AuditLogRepository($pdo);

        try {
            $jobCodeId = $jobCodeRepo->create($jobCode, $description);

            $user = Session::user();
            $auditRepo->logAction(
                $user['username'] ?? 'unknown',
                'create_job_code',
                null,
                ['job_code_id' => $jobCodeId, 'job_code' => $jobCode],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            \App\Http\Flash::set('success', 'Job code created successfully.');
            header("Location: /admin/job-codes");
            exit;
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to create job code: ' . $e->getMessage());
            return $this->render('admin/new-job-code', [
                'old' => $_POST,
                'errors' => []
            ]);
        }
    }

    public function editJobCodeForm(): Response
    {
        $this->requireAdmin();

        $jobCodeId = (int)($_GET['job_code_id'] ?? 0);
        if ($jobCodeId <= 0) {
            \App\Http\Flash::set('error', 'Invalid job code ID.');
            header("Location: /admin/job-codes");
            exit;
        }

        $pdo = $this->getPdo();
        $jobCodeRepo = new JobCodeRepository($pdo);

        $jobCode = $jobCodeRepo->findById($jobCodeId);
        if (!$jobCode) {
            \App\Http\Flash::set('error', 'Job code not found.');
            header("Location: /admin/job-codes");
            exit;
        }

        return $this->render('admin/edit-job-code', [
            'jobCode' => $jobCode,
            'old' => [],
            'errors' => []
        ]);
    }

    public function updateJobCode(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/job-codes');

        $jobCodeId = (int)($_POST['job_code_id'] ?? 0);
        if ($jobCodeId <= 0) {
            \App\Http\Flash::set('error', 'Invalid job code ID.');
            header("Location: /admin/job-codes");
            exit;
        }

        $jobCode = trim($_POST['job_code'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $active = ($_POST['active'] ?? '0') === '1';

        $errors = [];
        if (empty($jobCode)) {
            $errors['job_code'] = ['Job code is required'];
        }

        if (!empty($errors)) {
            $pdo = $this->getPdo();
            $jobCodeRepo = new JobCodeRepository($pdo);
            $jobCodeData = $jobCodeRepo->findById($jobCodeId);
            return $this->render('admin/edit-job-code', [
                'jobCode' => $jobCodeData,
                'old' => $_POST,
                'errors' => $errors
            ]);
        }

        $pdo = $this->getPdo();
        $jobCodeRepo = new JobCodeRepository($pdo);
        $auditRepo = new AuditLogRepository($pdo);

        try {
            $jobCodeRepo->update($jobCodeId, $jobCode, $description, $active);

            $user = Session::user();
            $auditRepo->logAction(
                $user['username'] ?? 'unknown',
                'update_job_code',
                null,
                ['job_code_id' => $jobCodeId, 'job_code' => $jobCode, 'active' => $active],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            \App\Http\Flash::set('success', 'Job code updated successfully.');
            header("Location: /admin/job-codes");
            exit;
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to update job code: ' . $e->getMessage());
            $jobCodeData = $jobCodeRepo->findById($jobCodeId);
            return $this->render('admin/edit-job-code', [
                'jobCode' => $jobCodeData,
                'old' => $_POST,
                'errors' => []
            ]);
        }
    }

    public function deleteJobCode(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/job-codes');

        $jobCodeId = (int)($_POST['job_code_id'] ?? 0);
        if ($jobCodeId <= 0) {
            \App\Http\Flash::set('error', 'Invalid job code ID.');
            header("Location: /admin/job-codes");
            exit;
        }

        $pdo = $this->getPdo();
        $jobCodeRepo = new JobCodeRepository($pdo);
        $auditRepo = new AuditLogRepository($pdo);

        $jobCode = $jobCodeRepo->findById($jobCodeId);
        if (!$jobCode) {
            \App\Http\Flash::set('error', 'Job code not found.');
            header("Location: /admin/job-codes");
            exit;
        }

        try {
            $jobCodeRepo->delete($jobCodeId);

            $user = Session::user();
            $auditRepo->logAction(
                $user['username'] ?? 'unknown',
                'delete_job_code',
                null,
                ['job_code_id' => $jobCodeId, 'job_code' => $jobCode['job_code']],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            \App\Http\Flash::set('success', 'Job code deleted successfully.');
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to delete job code: ' . $e->getMessage());
        }

        header("Location: /admin/job-codes");
        exit;
    }

    // ====================
    // Departments Management
    // ====================

    public function departments(): Response
    {
        $this->requireAdmin();

        $pdo  = $this->getPdo();
        $repo = new DepartmentRepository($pdo);

        return $this->render('admin/departments', ['departments' => $repo->listAll()]);
    }

    public function newDepartmentForm(): Response
    {
        $this->requireAdmin();
        return $this->render('admin/new-department', ['old' => [], 'errors' => []]);
    }

    public function createDepartment(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/departments');

        $departmentName = trim($_POST['department_name'] ?? '');
        $description    = trim($_POST['description'] ?? '');

        $errors = [];
        if (empty($departmentName)) {
            $errors['department_name'] = ['Department name is required'];
        }

        if (!empty($errors)) {
            return $this->render('admin/new-department', [
                'old'    => $_POST,
                'errors' => $errors,
            ]);
        }

        $pdo       = $this->getPdo();
        $repo      = new DepartmentRepository($pdo);
        $auditRepo = new AuditLogRepository($pdo);

        try {
            $departmentId = $repo->create($departmentName, $description);

            $user = Session::user();
            $auditRepo->logAction(
                $user['username'] ?? 'unknown',
                'create_department',
                null,
                ['department_id' => $departmentId, 'department_name' => $departmentName],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            \App\Http\Flash::set('success', 'Department created successfully.');
            header("Location: /admin/departments");
            exit;
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to create department: ' . $e->getMessage());
            return $this->render('admin/new-department', [
                'old'    => $_POST,
                'errors' => [],
            ]);
        }
    }

    public function editDepartmentForm(): Response
    {
        $this->requireAdmin();

        $departmentId = (int)($_GET['department_id'] ?? 0);
        if ($departmentId <= 0) {
            \App\Http\Flash::set('error', 'Invalid department ID.');
            header("Location: /admin/departments");
            exit;
        }

        $pdo     = $this->getPdo();
        $repo    = new DepartmentRepository($pdo);
        $jcRepo  = new JobCodeRepository($pdo);

        $department = $repo->findById($departmentId);
        if (!$department) {
            \App\Http\Flash::set('error', 'Department not found.');
            header("Location: /admin/departments");
            exit;
        }

        return $this->render('admin/edit-department', [
            'department'         => $department,
            'allJobCodes'        => $jcRepo->listAll(),
            'assignedJobCodeIds' => $repo->getJobCodeIds($departmentId),
            'old'                => [],
            'errors'             => [],
        ]);
    }

    public function updateDepartment(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/departments');

        $departmentId = (int)($_POST['department_id'] ?? 0);
        if ($departmentId <= 0) {
            \App\Http\Flash::set('error', 'Invalid department ID.');
            header("Location: /admin/departments");
            exit;
        }

        $departmentName = trim($_POST['department_name'] ?? '');
        $description    = trim($_POST['description'] ?? '');
        $active         = ($_POST['active'] ?? '0') === '1';
        $jobCodeIds     = array_values(array_map('intval', (array)($_POST['job_code_ids'] ?? [])));
        $jobCodeIds     = array_filter($jobCodeIds, fn($id) => $id > 0);

        $errors = [];
        if (empty($departmentName)) {
            $errors['department_name'] = ['Department name is required'];
        }

        if (!empty($errors)) {
            $pdo    = $this->getPdo();
            $repo   = new DepartmentRepository($pdo);
            $jcRepo = new JobCodeRepository($pdo);
            return $this->render('admin/edit-department', [
                'department'         => $repo->findById($departmentId),
                'allJobCodes'        => $jcRepo->listAll(),
                'assignedJobCodeIds' => array_values($jobCodeIds),
                'old'                => $_POST,
                'errors'             => $errors,
            ]);
        }

        $pdo       = $this->getPdo();
        $repo      = new DepartmentRepository($pdo);
        $jcRepo    = new JobCodeRepository($pdo);
        $auditRepo = new AuditLogRepository($pdo);

        try {
            $repo->update($departmentId, $departmentName, $description, $active);
            $repo->setJobCodes($departmentId, array_values($jobCodeIds));

            $user = Session::user();
            $auditRepo->logAction(
                $user['username'] ?? 'unknown',
                'update_department',
                null,
                [
                    'department_id'   => $departmentId,
                    'department_name' => $departmentName,
                    'active'          => $active,
                    'job_code_ids'    => array_values($jobCodeIds),
                ],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            \App\Http\Flash::set('success', 'Department updated successfully.');
            header("Location: /admin/departments");
            exit;
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to update department: ' . $e->getMessage());
            return $this->render('admin/edit-department', [
                'department'         => $repo->findById($departmentId),
                'allJobCodes'        => $jcRepo->listAll(),
                'assignedJobCodeIds' => array_values($jobCodeIds),
                'old'                => $_POST,
                'errors'             => [],
            ]);
        }
    }

    public function deleteDepartment(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/departments');

        $departmentId = (int)($_POST['department_id'] ?? 0);
        if ($departmentId <= 0) {
            \App\Http\Flash::set('error', 'Invalid department ID.');
            header("Location: /admin/departments");
            exit;
        }

        $pdo       = $this->getPdo();
        $repo      = new DepartmentRepository($pdo);
        $auditRepo = new AuditLogRepository($pdo);

        $department = $repo->findById($departmentId);
        if (!$department) {
            \App\Http\Flash::set('error', 'Department not found.');
            header("Location: /admin/departments");
            exit;
        }

        try {
            $repo->delete($departmentId);

            $user = Session::user();
            $auditRepo->logAction(
                $user['username'] ?? 'unknown',
                'delete_department',
                null,
                ['department_id' => $departmentId, 'department_name' => $department['department_name']],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            \App\Http\Flash::set('success', 'Department deleted successfully.');
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to delete department: ' . $e->getMessage());
        }

        header("Location: /admin/departments");
        exit;
    }

    public function reconciliation(): Response
    {
        $this->requireAdmin();

        $pdo        = $this->getPdo();
        $resultRepo = new ReconciliationResultRepository($pdo);

        $filters = [];
        if (isset($_GET['confidence_min']) && $_GET['confidence_min'] !== '') {
            $filters['confidence_min'] = (int)$_GET['confidence_min'];
        }
        if (isset($_GET['issues']) && $_GET['issues'] !== '') {
            $filters['issues'] = $_GET['issues'];
        }
        if (isset($_GET['source_system']) && $_GET['source_system'] !== '') {
            $filters['source_system'] = $_GET['source_system'];
        }
        if (isset($_GET['search']) && $_GET['search'] !== '') {
            $filters['search'] = $_GET['search'];
        }

        // The 'issues' filter must be applied AFTER enrichment because the DB issues
        // column stores the reconciliation-engine status (e.g. 'ghost') and is never
        // updated when a row is manually linked.  The enriched person_issues reflects
        // the real computed status and is the authoritative value for filtering.
        $issuesFilter = $filters['issues'] ?? null;
        $repoFilters  = array_diff_key($filters, ['issues' => null]);

        $rawResults = $resultRepo->getResults($repoFilters);

        // Enrich every row with person-level access status (unions actual systems
        // across all linked sources and compares against the current access matrix).
        $reconService = new ReconciliationService(
            $pdo,
            new \App\Repositories\ConnectorImportRepository($pdo),
            new \App\Repositories\PersonRepository($pdo),
            new \App\Repositories\JobCodeRepository($pdo),
            $resultRepo,
            new \App\Repositories\AuditLogRepository($pdo),
            new \App\Repositories\PersonJobCodeRepository($pdo)
        );
        $results = $reconService->enrichResultsWithPersonStatus($rawResults);

        if ($issuesFilter !== null) {
            $results = array_values(array_filter(
                $results,
                static function (array $r) use ($issuesFilter): bool {
                    $personIssues = $r['person_issues']
                        ?? json_decode($r['issues'] ?? '[]', true);
                    return in_array($issuesFilter, $personIssues, true);
                }
            ));
        }

        $summary       = $resultRepo->getSourceSystemSummary();
        $sourceSystems = array_column($summary, 'source_system');

        $manager    = new \App\Connectors\ConnectorManager($pdo);
        $connectors = $manager->getAllConnectorDefinitions();

        return $this->render('admin/reconciliation', [
            'results'       => $results,
            'filters'       => $filters,
            'sourceSystems' => $sourceSystems,
            'summary'       => $summary,
            'connectors'    => $connectors,
        ]);
    }

    public function runReconciliation(): Response
    {
        $this->requireAdmin();

        $pdo = $this->getPdo();
        $service = new ReconciliationService(
            $pdo,
            new \App\Repositories\ConnectorImportRepository($pdo),
            new \App\Repositories\PersonRepository($pdo),
            new \App\Repositories\JobCodeRepository($pdo),
            new \App\Repositories\ReconciliationResultRepository($pdo),
            new \App\Repositories\AuditLogRepository($pdo),
            new \App\Repositories\PersonJobCodeRepository($pdo)
        );

        try {
            $sourceSystem = (isset($_POST['source_system']) && $_POST['source_system'] !== '')
                ? $_POST['source_system']
                : null;
            $stats = $service->reconcile($sourceSystem);

            $message = 'Reconciliation completed. Processed: ' . ($stats['total_processed'] ?? 0);
            if (isset($stats['matched'])) {
                $message .= ', Matched: ' . $stats['matched'];
            }
            \App\Http\Flash::set('success', $message);
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Reconciliation failed: ' . $e->getMessage());
        }

        header("Location: /admin/reconciliation");
        exit;
    }

    /**
     * GET /admin/people/search?q=…
     * Returns JSON array of people for the "Link to Person" modal.
     */
    public function peopleSearch(): Response
    {
        $this->requireAdmin();

        $q    = trim($_GET['q'] ?? '');
        $pdo  = $this->getPdo();
        $repo = new \App\Repositories\PersonRepository($pdo);

        $people = $repo->searchForLinking($q, 25);

        return new Response(200, ['Content-Type' => 'application/json'], json_encode($people));
    }

    /**
     * POST /admin/reconciliation/link
     * Links a single reconciliation result to a chosen person.
     */
    public function reconciliationLink(): Response
    {
        $this->requireAdmin();
        if ($err = $this->checkCsrfTokenForAjax()) return $err;

        $resultId = (int)($_POST['result_id'] ?? 0);
        $personId = (int)($_POST['person_id'] ?? 0);

        if ($resultId <= 0 || $personId <= 0) {
            return new Response(400, ['Content-Type' => 'application/json'],
                json_encode(['ok' => false, 'error' => 'result_id and person_id are required']));
        }

        try {
            $pdo        = $this->getPdo();
            $resultRepo = new ReconciliationResultRepository($pdo);
            $auditRepo  = new AuditLogRepository($pdo);
            $user       = Session::user();
            $username   = $user['username'] ?? 'unknown';

            $result = $resultRepo->findById($resultId);
            if ($result === null) {
                return new Response(404, ['Content-Type' => 'application/json'],
                    json_encode(['ok' => false, 'error' => 'Result not found']));
            }

            $personRepo = new \App\Repositories\PersonRepository($pdo);
            $person     = $personRepo->findById($personId);
            if ($person === null) {
                return new Response(404, ['Content-Type' => 'application/json'],
                    json_encode(['ok' => false, 'error' => 'Person not found']));
            }

            $resultRepo->linkToPerson($resultId, $personId, $username);

            $source  = self::formatSourceSystem($result['source_system'] ?? null);
            $extId   = $result['external_id'] ?? "ID:{$resultId}";
            $summary = "{$extId} ({$source}) manually linked to {$person['first_name']} {$person['last_name']} by {$username}";

            $auditRepo->logAction(
                $username,
                'reconciliation_link_manual',
                $person['badge_number'],
                [
                    'summary'      => $summary,
                    'result_id'    => $resultId,
                    'person_id'    => $personId,
                    'person_name'  => $person['first_name'] . ' ' . $person['last_name'],
                    'external_id'  => $result['external_id'] ?? null,
                    'source'       => $result['source_system'] ?? null,
                ],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            return new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'ok'          => true,
                'person_name' => $person['first_name'] . ' ' . $person['last_name'],
                'badge'       => $person['badge_number'],
                'status'      => $person['status'],
                'csrf_token'  => Session::csrfToken(),
            ]));
        } catch (\Throwable $e) {
            return new Response(500, ['Content-Type' => 'application/json'],
                json_encode(['ok' => false, 'error' => 'Unexpected error: ' . $e->getMessage()]));
        }
    }

    /**
     * POST /admin/reconciliation/bulk-link
     * Links multiple reconciliation results to the same person.
     */
    public function reconciliationBulkLink(): Response
    {
        $this->requireAdmin();
        if ($err = $this->checkCsrfTokenForAjax()) return $err;

        $raw      = $_POST['result_ids'] ?? '';
        $personId = (int)($_POST['person_id'] ?? 0);

        $resultIds = array_values(array_filter(
            array_map('intval', is_array($raw) ? $raw : explode(',', $raw)),
            fn($id) => $id > 0
        ));

        if (empty($resultIds) || $personId <= 0) {
            return new Response(400, ['Content-Type' => 'application/json'],
                json_encode(['ok' => false, 'error' => 'result_ids and person_id are required']));
        }

        try {
            $pdo        = $this->getPdo();
            $resultRepo = new ReconciliationResultRepository($pdo);
            $auditRepo  = new AuditLogRepository($pdo);
            $user       = Session::user();
            $username   = $user['username'] ?? 'unknown';

            $personRepo = new \App\Repositories\PersonRepository($pdo);
            $person     = $personRepo->findById($personId);
            if ($person === null) {
                return new Response(404, ['Content-Type' => 'application/json'],
                    json_encode(['ok' => false, 'error' => 'Person not found']));
            }

            $preResults = $resultRepo->findByIds($resultIds);
            $count      = $resultRepo->bulkLinkToPerson($resultIds, $personId, $username);

            $sources    = array_unique(array_filter(array_column($preResults, 'source_system')));
            $sourceStr  = count($sources) === 1
                ? self::formatSourceSystem(reset($sources))
                : (count($sources) > 1 ? 'multiple systems' : 'Unknown');
            $accountsStr = self::accountsLabel($preResults);
            $summary = "{$accountsStr} ({$sourceStr}) bulk linked to {$person['first_name']} {$person['last_name']} by {$username}";

            $auditRepo->logAction(
                $username,
                'reconciliation_bulk_link_manual',
                $person['badge_number'],
                [
                    'summary'     => $summary,
                    'result_ids'  => $resultIds,
                    'person_id'   => $personId,
                    'person_name' => $person['first_name'] . ' ' . $person['last_name'],
                    'count'       => $count,
                ],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            return new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'ok'          => true,
                'linked'      => $count,
                'person_name' => $person['first_name'] . ' ' . $person['last_name'],
                'badge'       => $person['badge_number'],
                'status'      => $person['status'],
                'csrf_token'  => Session::csrfToken(),
            ]));
        } catch (\Throwable $e) {
            return new Response(500, ['Content-Type' => 'application/json'],
                json_encode(['ok' => false, 'error' => 'Unexpected error: ' . $e->getMessage()]));
        }
    }

    /**
     * POST /admin/reconciliation/unlink
     * Removes manual link(s) from one or more reconciliation results.
     * Accepts result_id (single) or result_ids[] (bulk).
     */
    public function reconciliationUnlink(): Response
    {
        $this->requireAdmin();
        if ($err = $this->checkCsrfTokenForAjax()) return $err;

        // Accept both single result_id and result_ids[] for bulk
        $raw = $_POST['result_ids'] ?? ($_POST['result_id'] ?? '');
        $resultIds = array_values(array_filter(
            array_map('intval', is_array($raw) ? $raw : explode(',', (string)$raw)),
            fn($id) => $id > 0
        ));

        if (empty($resultIds)) {
            return new Response(400, ['Content-Type' => 'application/json'],
                json_encode(['ok' => false, 'error' => 'No valid result IDs provided']));
        }

        try {
            $pdo        = $this->getPdo();
            $resultRepo = new ReconciliationResultRepository($pdo);
            $auditRepo  = new AuditLogRepository($pdo);
            $user       = Session::user();
            $username   = $user['username'] ?? 'unknown';

            $preResults  = $resultRepo->findByIds($resultIds);
            $count       = $resultRepo->bulkUnlinkResults($resultIds, $username);

            $accountsStr = self::accountsLabel($preResults);
            $linkedNames = array_unique(array_filter(array_map(
                fn($r) => trim(($r['linked_first_name'] ?? '') . ' ' . ($r['linked_last_name'] ?? '')),
                $preResults
            )));
            $fromStr = count($linkedNames) === 1 ? ' from ' . reset($linkedNames) : '';
            $summary = "{$accountsStr} unlinked{$fromStr} by {$username}";

            $auditRepo->logAction(
                $username,
                'reconciliation_unlink_manual',
                null,
                ['summary' => $summary, 'result_ids' => $resultIds, 'unlinked' => $count],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            return new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'ok'         => true,
                'unlinked'   => $count,
                'csrf_token' => Session::csrfToken(),
            ]));
        } catch (\Throwable $e) {
            return new Response(500, ['Content-Type' => 'application/json'],
                json_encode(['ok' => false, 'error' => 'Unexpected error: ' . $e->getMessage()]));
        }
    }

    /**
     * POST /admin/reconciliation/set-service-account
     * Mark or unmark one or more reconciliation results as service accounts.
     * Accepts result_ids[] and is_service_account (1|0).
     */
    public function reconciliationSetServiceAccount(): Response
    {
        $this->requireAdmin();
        if ($err = $this->checkCsrfTokenForAjax()) return $err;

        $raw  = $_POST['result_ids'] ?? '';
        $flag = ($_POST['is_service_account'] ?? '0') === '1';

        $resultIds = array_values(array_filter(
            array_map('intval', is_array($raw) ? $raw : explode(',', (string)$raw)),
            fn($id) => $id > 0
        ));

        if (empty($resultIds)) {
            return new Response(400, ['Content-Type' => 'application/json'],
                json_encode(['ok' => false, 'error' => 'No valid result IDs provided']));
        }

        try {
            $pdo        = $this->getPdo();
            $resultRepo = new ReconciliationResultRepository($pdo);
            $auditRepo  = new AuditLogRepository($pdo);
            $user       = Session::user();
            $username   = $user['username'] ?? 'unknown';

            $preResults  = $resultRepo->findByIds($resultIds);
            $count       = $resultRepo->setServiceAccountFlag($resultIds, $flag, $username);

            $accountsStr = self::accountsLabel($preResults);
            $verb        = $flag ? 'marked as service account' : 'unmarked as service account';
            $summary     = "{$accountsStr} {$verb} by {$username}";

            $auditRepo->logAction(
                $username,
                $flag ? 'reconciliation_mark_service_account' : 'reconciliation_unmark_service_account',
                null,
                ['summary' => $summary, 'result_ids' => $resultIds, 'count' => $count],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            return new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'ok'         => true,
                'count'      => $count,
                'csrf_token' => Session::csrfToken(),
            ]));
        } catch (\Throwable $e) {
            return new Response(500, ['Content-Type' => 'application/json'],
                json_encode(['ok' => false, 'error' => 'Unexpected error: ' . $e->getMessage()]));
        }
    }

    private static function formatSourceSystem(?string $source): string
    {
        if ($source === null || $source === '') {
            return 'Unknown';
        }
        return match(strtolower($source)) {
            'active_directory', 'ad' => 'Active Directory',
            default => ucwords(str_replace(['_', '-'], ' ', $source)),
        };
    }

    private static function accountsLabel(array $results, int $inline = 5): string
    {
        $ids = array_values(array_filter(array_column($results, 'external_id')));
        if (count($ids) === 0) {
            return count($results) . ' account(s)';
        }
        if (count($ids) <= $inline) {
            return implode(', ', $ids);
        }
        return count($ids) . ' accounts';
    }

    public function connectorMappings(): Response
    {
        $this->requireAdmin();

        $pdo = $this->getPdo();
        $mappingRepo = new \App\Repositories\ConnectorGroupSystemRepository($pdo);
        $systemRepo  = new SystemRepository($pdo);
        $manager     = new \App\Connectors\ConnectorManager($pdo);

        $mappings   = $mappingRepo->getAllMappings();
        $systems    = $systemRepo->listAll();
        $connectors = $manager->getAllConnectorDefinitions();

        return $this->render('admin/connector-mappings', [
            'mappings'   => $mappings,
            'systems'    => $systems,
            'connectors' => $connectors,
        ]);
    }

    public function addConnectorMapping(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/connector-mappings');

        $connectorKey = trim($_POST['connector_key'] ?? '');
        $systemId = (int)($_POST['system_id'] ?? 0);

        if (empty($connectorKey) || $systemId <= 0) {
            \App\Http\Flash::set('error', 'Connector and System are required.');
            header("Location: /admin/connector-mappings");
            exit;
        }

        $pdo = $this->getPdo();
        $mappingRepo = new \App\Repositories\ConnectorGroupSystemRepository($pdo);
        $auditRepo = new AuditLogRepository($pdo);

        try {
            $mappingRepo->addConnectorSystemMapping($connectorKey, $systemId);

            $user = Session::user();
            $sysRow = (new \App\Repositories\SystemRepository($pdo))->findById($systemId);
            $auditRepo->logAction(
                $user['username'] ?? 'system',
                'connector_mapping_added',
                null,
                [
                    'connector_key' => $connectorKey,
                    'system_id'     => $systemId,
                    'system_name'   => $sysRow['system_name'] ?? null,
                ],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            \App\Http\Flash::set('success', 'Connector mapped to system successfully.');
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to add mapping: ' . $e->getMessage());
        }

        header("Location: /admin/connector-mappings");
        exit;
    }

    public function removeConnectorMapping(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/connector-mappings');

        $connectorKey = trim($_POST['connector_key'] ?? '');
        $systemId = (int)($_POST['system_id'] ?? 0);

        if (empty($connectorKey) || $systemId <= 0) {
            \App\Http\Flash::set('error', 'Invalid mapping.');
            header("Location: /admin/connector-mappings");
            exit;
        }

        $pdo = $this->getPdo();
        $mappingRepo = new \App\Repositories\ConnectorGroupSystemRepository($pdo);
        $auditRepo = new AuditLogRepository($pdo);

        try {
            $mappingRepo->removeConnectorSystemMapping($connectorKey, $systemId);

            $user = Session::user();
            $sysRow = (new \App\Repositories\SystemRepository($pdo))->findById($systemId);
            $auditRepo->logAction(
                $user['username'] ?? 'system',
                'connector_mapping_removed',
                null,
                [
                    'connector_key' => $connectorKey,
                    'system_id'     => $systemId,
                    'system_name'   => $sysRow['system_name'] ?? null,
                ],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            \App\Http\Flash::set('success', 'Mapping removed successfully.');
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to remove mapping: ' . $e->getMessage());
        }

        header("Location: /admin/connector-mappings");
        exit;
    }

    // ==========================
    // Custom Fields Management
    // ==========================

    public function customFields(): Response
    {
        $this->requireAdmin();

        $pdo = $this->getPdo();
        $repo = new \App\Repositories\PeopleCustomFieldRepository($pdo);

        return $this->render('admin/custom-fields', [
            'fields' => $repo->listAll(),
        ]);
    }

    public function newCustomFieldForm(): Response
    {
        $this->requireAdmin();
        return $this->render('admin/new-custom-field', ['old' => [], 'errors' => []]);
    }

    public function createCustomField(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/custom-fields');

        $errors = [];
        $old    = $_POST;

        $label     = trim($_POST['field_label'] ?? '');
        $type      = trim($_POST['field_type'] ?? '');
        $required  = ($_POST['is_required'] ?? '0') === '1';
        $showList  = ($_POST['show_in_list'] ?? '0') === '1';
        $sortOrder = (int)($_POST['sort_order'] ?? 0);
        $rawOptions = trim($_POST['field_options'] ?? '');

        $validTypes = ['text', 'number', 'date', 'select', 'boolean', 'person'];

        if ($label === '') {
            $errors['field_label'][] = 'Label is required.';
        }
        if (!in_array($type, $validTypes, true)) {
            $errors['field_type'][] = 'Please choose a valid field type.';
        }

        $fieldName = $this->labelToFieldName($label);

        $fieldOptions = null;
        if ($type === 'select') {
            $options = array_values(array_filter(array_map('trim', explode("\n", $rawOptions))));
            if (empty($options)) {
                $errors['field_options'][] = 'At least one option is required for a dropdown field.';
            } else {
                $fieldOptions = json_encode($options);
            }
        }

        if (empty($errors)) {
            $pdo  = $this->getPdo();
            $repo = new \App\Repositories\PeopleCustomFieldRepository($pdo);

            if ($repo->fieldNameExists($fieldName)) {
                $errors['field_label'][] = 'A field with that label (or a very similar one) already exists.';
            }
        }

        if (!empty($errors)) {
            return $this->render('admin/new-custom-field', ['old' => $old, 'errors' => $errors]);
        }

        $pdo  = $this->getPdo();
        $repo = new \App\Repositories\PeopleCustomFieldRepository($pdo);

        try {
            $id = $repo->create($label, $fieldName, $type, $fieldOptions, $required, $showList, $sortOrder);

            $this->logAction('create_custom_field', [
                'field_id'    => $id,
                'field_label' => $label,
                'field_type'  => $type,
            ]);

            \App\Http\Flash::set('success', "Custom field \"{$label}\" created.");
            header("Location: /admin/custom-fields");
            exit;
        } catch (\Throwable $e) {
            \App\Http\Flash::set('error', 'Failed to create field: ' . $e->getMessage());
            return $this->render('admin/new-custom-field', ['old' => $old, 'errors' => []]);
        }
    }

    public function editCustomFieldForm(): Response
    {
        $this->requireAdmin();

        $id = (int)($_GET['field_id'] ?? 0);
        if ($id <= 0) {
            \App\Http\Flash::set('error', 'Invalid field ID.');
            header("Location: /admin/custom-fields");
            exit;
        }

        $pdo  = $this->getPdo();
        $repo = new \App\Repositories\PeopleCustomFieldRepository($pdo);
        $field = $repo->findById($id);

        if (!$field) {
            \App\Http\Flash::set('error', 'Field not found.');
            header("Location: /admin/custom-fields");
            exit;
        }

        return $this->render('admin/edit-custom-field', [
            'field'  => $field,
            'old'    => [],
            'errors' => [],
        ]);
    }

    public function updateCustomField(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/custom-fields');

        $id = (int)($_POST['field_id'] ?? 0);
        if ($id <= 0) {
            \App\Http\Flash::set('error', 'Invalid field ID.');
            header("Location: /admin/custom-fields");
            exit;
        }

        $errors = [];
        $old    = $_POST;

        $label      = trim($_POST['field_label'] ?? '');
        $type       = trim($_POST['field_type'] ?? '');
        $required   = ($_POST['is_required'] ?? '0') === '1';
        $showList   = ($_POST['show_in_list'] ?? '0') === '1';
        $sortOrder  = (int)($_POST['sort_order'] ?? 0);
        $active     = ($_POST['active'] ?? '0') === '1';
        $rawOptions = trim($_POST['field_options'] ?? '');

        $validTypes = ['text', 'number', 'date', 'select', 'boolean', 'person'];

        if ($label === '') {
            $errors['field_label'][] = 'Label is required.';
        }
        if (!in_array($type, $validTypes, true)) {
            $errors['field_type'][] = 'Please choose a valid field type.';
        }

        $fieldName = $this->labelToFieldName($label);

        $fieldOptions = null;
        if ($type === 'select') {
            $options = array_values(array_filter(array_map('trim', explode("\n", $rawOptions))));
            if (empty($options)) {
                $errors['field_options'][] = 'At least one option is required for a dropdown field.';
            } else {
                $fieldOptions = json_encode($options);
            }
        }

        if (empty($errors)) {
            $pdo  = $this->getPdo();
            $repo = new \App\Repositories\PeopleCustomFieldRepository($pdo);

            if ($repo->fieldNameExists($fieldName, $id)) {
                $errors['field_label'][] = 'Another field with that label already exists.';
            }
        }

        if (!empty($errors)) {
            $pdo  = $this->getPdo();
            $repo = new \App\Repositories\PeopleCustomFieldRepository($pdo);
            return $this->render('admin/edit-custom-field', [
                'field'  => $repo->findById($id),
                'old'    => $old,
                'errors' => $errors,
            ]);
        }

        $pdo  = $this->getPdo();
        $repo = new \App\Repositories\PeopleCustomFieldRepository($pdo);

        try {
            $repo->update($id, $label, $fieldName, $type, $fieldOptions, $required, $showList, $sortOrder, $active);

            $this->logAction('update_custom_field', [
                'field_id'    => $id,
                'field_label' => $label,
                'field_type'  => $type,
                'active'      => $active,
            ]);

            \App\Http\Flash::set('success', "Custom field \"{$label}\" updated.");
            header("Location: /admin/custom-fields");
            exit;
        } catch (\Throwable $e) {
            \App\Http\Flash::set('error', 'Failed to update field: ' . $e->getMessage());
            return $this->render('admin/edit-custom-field', [
                'field'  => $repo->findById($id),
                'old'    => $old,
                'errors' => [],
            ]);
        }
    }

    public function deleteCustomField(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/custom-fields');

        $id = (int)($_POST['field_id'] ?? 0);
        if ($id <= 0) {
            \App\Http\Flash::set('error', 'Invalid field ID.');
            header("Location: /admin/custom-fields");
            exit;
        }

        $pdo  = $this->getPdo();
        $repo = new \App\Repositories\PeopleCustomFieldRepository($pdo);
        $field = $repo->findById($id);

        if (!$field) {
            \App\Http\Flash::set('error', 'Field not found.');
            header("Location: /admin/custom-fields");
            exit;
        }

        try {
            $repo->delete($id);

            $this->logAction('delete_custom_field', [
                'field_id'    => $id,
                'field_label' => $field['field_label'],
            ]);

            \App\Http\Flash::set('success', "Custom field \"{$field['field_label']}\" deleted.");
        } catch (\Throwable $e) {
            \App\Http\Flash::set('error', 'Failed to delete field: ' . $e->getMessage());
        }

        header("Location: /admin/custom-fields");
        exit;
    }

    private function labelToFieldName(string $label): string
    {
        $name = strtolower(trim($label));
        $name = preg_replace('/[^a-z0-9\s_]/', '', $name);
        $name = preg_replace('/[\s]+/', '_', $name);
        $name = trim($name, '_');
        return $name ?: 'field';
    }
}

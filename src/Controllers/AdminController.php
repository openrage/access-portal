<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Repositories\DepartmentRepository;
use App\Repositories\JobCodeRepository;
use App\Repositories\SystemRepository;
use App\Repositories\ReconciliationResultRepository;
use App\Services\ReconciliationService;
use App\Security\Session;
use App\Connectors\ConnectorManager;

class AdminController extends BaseController
{
    /**
     * Per-job-code access matrix editor.
     *
     * UX flow:
     *   1. User picks a department (or "All Departments").
     *   2. Job-code dropdown is filtered to that department's codes.
     *   3. User picks a job code → checkbox list of every active system
     *      shows what the role grants today.
     *   4. Save POSTs to /admin/access-matrix/save and redirects back to
     *      this page with the same dept + jc still selected, so the user
     *      can immediately tweak another role.
     */
    public function accessMatrix(): Response
    {
        $this->requireAdmin();

        $pdo         = $this->getPdo();
        $deptRepo    = new DepartmentRepository($pdo);
        $jobCodeRepo = new JobCodeRepository($pdo);
        $systemRepo  = new SystemRepository($pdo);

        $deptId = max(0, (int)($_GET['dept'] ?? 0));
        $jcId   = max(0, (int)($_GET['jc']   ?? 0));

        $departments = $deptRepo->listActive();
        $allJobCodes = $jobCodeRepo->listActive();
        $systems     = $systemRepo->listActive();

        // Filter job codes by selected department; "All Departments" → all.
        if ($deptId > 0) {
            $deptJcIds = array_flip($deptRepo->getJobCodeIds($deptId));
            $jobCodes  = array_values(array_filter(
                $allJobCodes,
                fn($jc) => isset($deptJcIds[(int)$jc['job_code_id']])
            ));
        } else {
            $jobCodes = $allJobCodes;
        }

        // If the selected JC isn't in the filtered list, drop it so the UI
        // doesn't pretend a stale selection is valid.
        $visibleJcIds = array_map(fn($j) => (int)$j['job_code_id'], $jobCodes);
        if ($jcId > 0 && !in_array($jcId, $visibleJcIds, true)) {
            $jcId = 0;
        }

        $selectedJobCode   = null;
        $assignedSystemIds = [];
        if ($jcId > 0) {
            foreach ($allJobCodes as $jc) {
                if ((int)$jc['job_code_id'] === $jcId) {
                    $selectedJobCode = $jc;
                    break;
                }
            }
            if ($selectedJobCode) {
                $assignedSystemIds = array_map(
                    'intval',
                    array_column($jobCodeRepo->getExpectedSystemsForJobCode($jcId), 'system_id')
                );
            } else {
                $jcId = 0;
            }
        }

        return $this->render('admin/access-matrix', [
            'departments'       => $departments,
            'jobCodes'          => $jobCodes,
            'systems'           => $systems,
            'selectedDeptId'    => $deptId,
            'selectedJobCodeId' => $jcId,
            'selectedJobCode'   => $selectedJobCode,
            'assignedSystemIds' => $assignedSystemIds,
        ]);
    }

    /** Read-only full-matrix overview. Linked from the editor. */
    public function accessMatrixFull(): Response
    {
        $this->requireAdmin();
        return $this->render('admin/access-matrix-full', $this->loadAccessMatrixData());
    }

    /**
     * Save the system selection for a single job code, then redirect back
     * to the editor with the same dept + jc preserved.
     */
    public function saveAccessMatrixJobCode(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/access-matrix');

        $pdo         = $this->getPdo();
        $jobCodeRepo = new JobCodeRepository($pdo);

        $jcId      = max(0, (int)($_POST['job_code_id'] ?? 0));
        $deptId    = max(0, (int)($_POST['dept']        ?? 0));
        $systemIds = (isset($_POST['systems']) && is_array($_POST['systems']))
            ? array_values(array_unique(array_map('intval', $_POST['systems'])))
            : [];

        if ($jcId <= 0) {
            \App\Http\Flash::set('error', 'No job code selected.');
            header('Location: /admin/access-matrix?dept=' . $deptId);
            exit;
        }

        try {
            $jobCodeRepo->setSystemsForJobCode($jcId, $systemIds);
            $this->logAction('update_access_matrix', [
                'job_code_id' => $jcId,
                'system_ids'  => $systemIds,
            ]);
            \App\Http\Flash::set('success', 'Access matrix updated.');
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to update access matrix: ' . $e->getMessage());
        }

        header('Location: /admin/access-matrix?dept=' . $deptId . '&jc=' . $jcId);
        exit;
    }

    public function editAccessMatrix(): Response
    {
        $this->requireAdmin();
        return $this->render('admin/edit-access-matrix', $this->loadAccessMatrixData());
    }

    private function loadAccessMatrixData(): array
    {
        $pdo         = $this->getPdo();
        $jobCodeRepo = new JobCodeRepository($pdo);
        $systemRepo  = new SystemRepository($pdo);
        $mappings    = $jobCodeRepo->getAllJobCodeSystemMappings();

        $matrix = [];
        foreach ($mappings as $mapping) {
            $matrix[$mapping['job_code_id']][$mapping['system_id']] = true;
        }

        return [
            'jobCodes' => $jobCodeRepo->listActive(),
            'systems'  => $systemRepo->listActive(),
            'matrix'   => $matrix,
        ];
    }

    public function updateAccessMatrix(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/update-access-matrix');

        $pdo         = $this->getPdo();
        $jobCodeRepo = new JobCodeRepository($pdo);

        $updates = [];

        foreach ($_POST as $key => $value) {
            if (str_starts_with($key, 'job_') && is_array($value)) {
                $jobCodeId = (int) substr($key, 4);
                $updates[$jobCodeId] = array_map('intval', $value);
            }
        }

        try {
            $allJobCodes = $jobCodeRepo->listAll();

            foreach ($allJobCodes as $jc) {
                $jobCodeId = (int)$jc['job_code_id'];
                $jobCodeRepo->setSystemsForJobCode($jobCodeId, $updates[$jobCodeId] ?? []);
            }

            $this->logAction('update_access_matrix', [
                'updates'        => $updates,
                'job_code_count' => count($updates),
            ]);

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

        $pdo        = $this->getPdo();
        $systemRepo = new SystemRepository($pdo);

        try {
            $systemId = $systemRepo->create($systemName, $description);

            $this->logAction('create_system', [
                'system_id'   => $systemId,
                'system_name' => $systemName,
            ]);

            \App\Http\Flash::set('success', 'System created successfully.');
            header("Location: /admin/systems");
            exit;
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to create system: ' . $e->getMessage());
            return $this->render('admin/new-system', [
                'old'    => $_POST,
                'errors' => [],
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

        $pdo        = $this->getPdo();
        $systemRepo = new SystemRepository($pdo);

        $errors = [];
        if (empty($systemName)) {
            $errors['system_name'] = ['System name is required'];
        }

        if (!empty($errors)) {
            return $this->render('admin/edit-system', [
                'system' => $systemRepo->findById($systemId),
                'old'    => $_POST,
                'errors' => $errors,
            ]);
        }

        try {
            $systemRepo->update($systemId, $systemName, $description, $active);

            $this->logAction('update_system', [
                'system_id'   => $systemId,
                'system_name' => $systemName,
                'active'      => $active,
            ]);

            \App\Http\Flash::set('success', 'System updated successfully.');
            header("Location: /admin/systems");
            exit;
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to update system: ' . $e->getMessage());
            return $this->render('admin/edit-system', [
                'system' => $systemRepo->findById($systemId),
                'old'    => $_POST,
                'errors' => [],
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

        $pdo        = $this->getPdo();
        $systemRepo = new SystemRepository($pdo);

        $system = $systemRepo->findById($systemId);
        if (!$system) {
            \App\Http\Flash::set('error', 'System not found.');
            header("Location: /admin/systems");
            exit;
        }

        try {
            $systemRepo->delete($systemId);

            $this->logAction('delete_system', [
                'system_id'   => $systemId,
                'system_name' => $system['system_name'],
            ]);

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

        $jobCode      = trim($_POST['job_code'] ?? '');
        $description  = trim($_POST['description'] ?? '');
        $isManagement = (($_POST['is_management'] ?? '0') === '1');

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

        $pdo         = $this->getPdo();
        $jobCodeRepo = new JobCodeRepository($pdo);

        try {
            $jobCodeId = $jobCodeRepo->create($jobCode, $description, $isManagement);

            $this->logAction('create_job_code', [
                'job_code_id'   => $jobCodeId,
                'job_code'      => $jobCode,
                'is_management' => $isManagement,
            ]);

            \App\Http\Flash::set('success', 'Job code created successfully.');
            header("Location: /admin/job-codes");
            exit;
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to create job code: ' . $e->getMessage());
            return $this->render('admin/new-job-code', [
                'old'    => $_POST,
                'errors' => [],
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

        $jobCode      = trim($_POST['job_code'] ?? '');
        $description  = trim($_POST['description'] ?? '');
        $active       = (($_POST['active']        ?? '0') === '1');
        $isManagement = (($_POST['is_management'] ?? '0') === '1');

        $pdo         = $this->getPdo();
        $jobCodeRepo = new JobCodeRepository($pdo);

        $errors = [];
        if (empty($jobCode)) {
            $errors['job_code'] = ['Job code is required'];
        }

        if (!empty($errors)) {
            return $this->render('admin/edit-job-code', [
                'jobCode' => $jobCodeRepo->findById($jobCodeId),
                'old'     => $_POST,
                'errors'  => $errors,
            ]);
        }

        try {
            $jobCodeRepo->update($jobCodeId, $jobCode, $description, $active, $isManagement);

            $this->logAction('update_job_code', [
                'job_code_id'   => $jobCodeId,
                'job_code'      => $jobCode,
                'active'        => $active,
                'is_management' => $isManagement,
            ]);

            \App\Http\Flash::set('success', 'Job code updated successfully.');
            header("Location: /admin/job-codes");
            exit;
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to update job code: ' . $e->getMessage());
            return $this->render('admin/edit-job-code', [
                'jobCode' => $jobCodeRepo->findById($jobCodeId),
                'old'     => $_POST,
                'errors'  => [],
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

        $pdo         = $this->getPdo();
        $jobCodeRepo = new JobCodeRepository($pdo);

        $jobCode = $jobCodeRepo->findById($jobCodeId);
        if (!$jobCode) {
            \App\Http\Flash::set('error', 'Job code not found.');
            header("Location: /admin/job-codes");
            exit;
        }

        try {
            $jobCodeRepo->delete($jobCodeId);

            $this->logAction('delete_job_code', [
                'job_code_id' => $jobCodeId,
                'job_code'    => $jobCode['job_code'],
            ]);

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

        $pdo  = $this->getPdo();
        $repo = new DepartmentRepository($pdo);

        try {
            $departmentId = $repo->create($departmentName, $description);

            $this->logAction('create_department', [
                'department_id'   => $departmentId,
                'department_name' => $departmentName,
            ]);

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

        $pdo    = $this->getPdo();
        $repo   = new DepartmentRepository($pdo);
        $jcRepo = new JobCodeRepository($pdo);

        $errors = [];
        if (empty($departmentName)) {
            $errors['department_name'] = ['Department name is required'];
        }

        if (!empty($errors)) {
            return $this->render('admin/edit-department', [
                'department'         => $repo->findById($departmentId),
                'allJobCodes'        => $jcRepo->listAll(),
                'assignedJobCodeIds' => array_values($jobCodeIds),
                'old'                => $_POST,
                'errors'             => $errors,
            ]);
        }

        try {
            $repo->update($departmentId, $departmentName, $description, $active);
            $repo->setJobCodes($departmentId, array_values($jobCodeIds));

            $this->logAction('update_department', [
                'department_id'   => $departmentId,
                'department_name' => $departmentName,
                'active'          => $active,
                'job_code_ids'    => array_values($jobCodeIds),
            ]);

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

        $pdo  = $this->getPdo();
        $repo = new DepartmentRepository($pdo);

        $department = $repo->findById($departmentId);
        if (!$department) {
            \App\Http\Flash::set('error', 'Department not found.');
            header("Location: /admin/departments");
            exit;
        }

        try {
            $repo->delete($departmentId);

            $this->logAction('delete_department', [
                'department_id'   => $departmentId,
                'department_name' => $department['department_name'],
            ]);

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

            // Reconciliation no longer fans out one row per (person × source);
            // each row now corresponds to a real imported account or a
            // genuine matrix-driven access gap. The flash reflects that.
            $bits = [];
            $bits[] = 'Processed: ' . (int)($stats['total_processed'] ?? 0);
            if (isset($stats['matched']))         { $bits[] = 'Matched: '         . (int)$stats['matched']; }
            if (isset($stats['ghost']))           { $bits[] = 'Ghost: '           . (int)$stats['ghost']; }
            if (isset($stats['missing_access']))  { $bits[] = 'Missing Access: '  . (int)$stats['missing_access']; }
            if (isset($stats['over_privileged'])) { $bits[] = 'Over-Privileged: ' . (int)$stats['over_privileged']; }
            \App\Http\Flash::set('success', 'Reconciliation completed. ' . implode(' · ', $bits));
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Reconciliation failed: ' . $e->getMessage());
        }

        header("Location: /admin/reconciliation");
        exit;
    }

    /**
     * POST /admin/reconciliation/clear-all
     * Operator nuke for the reconciliation results table. By default
     * preserves manual links and service-account flags; pass
     * include_protected=1 to wipe those too. Useful when the operator
     * has fixed source-system data and wants a guaranteed-clean rebuild.
     */
    public function reconciliationClearAll(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/reconciliation');

        $includeProtected = (($_POST['include_protected'] ?? '') === '1');

        try {
            $pdo        = $this->getPdo();
            $resultRepo = new ReconciliationResultRepository($pdo);
            $user       = Session::user();
            $username   = $user['username'] ?? 'unknown';

            $deleted = $resultRepo->clearAllResults($includeProtected);

            $this->logAction('reconciliation_clear_all', [
                'summary'           => sprintf(
                    '%d reconciliation row(s) cleared (%s) by %s',
                    $deleted,
                    $includeProtected ? 'including manual + service-account' : 'auto rows only',
                    $username
                ),
                'rows_deleted'      => $deleted,
                'include_protected' => $includeProtected,
            ]);

            \App\Http\Flash::set(
                'success',
                "Cleared {$deleted} reconciliation row(s)"
                . ($includeProtected ? ' (including manual links + service accounts).' : '.')
                . ' Re-run a connector or click Reconcile to rebuild.'
            );
        } catch (\Throwable $e) {
            \App\Http\Flash::set('error', 'Clear failed: ' . $e->getMessage());
        }

        header('Location: /admin/reconciliation');
        exit;
    }

    /**
     * GET /admin/people/search?q=…&hide_terminated=1
     * Returns JSON array of people for the "Link to Person" modal.
     * `hide_terminated` defaults to 1 (active-only) so reconciliation
     * operators don't accidentally relink to a terminated employee.
     */
    public function peopleSearch(): Response
    {
        $this->requireAdmin();

        $q    = trim($_GET['q'] ?? '');
        // Default to true (hide terminated) unless the modal toggle is off.
        $hide = !isset($_GET['hide_terminated']) || $_GET['hide_terminated'] !== '0';

        $pdo  = $this->getPdo();
        $repo = new \App\Repositories\PersonRepository($pdo);

        $people = $repo->searchForLinking($q, 25, $hide);

        return new Response(200, ['Content-Type' => 'application/json'], json_encode($people));
    }

    /**
     * POST /admin/reconciliation/mark-correct
     * One-click: convert a high-confidence auto match into a manual link
     * and set its status to "Correct". Used for the "Mark Correct" button
     * surfaced on rows with confidence > 30 % and a candidate person.
     */
    public function reconciliationMarkCorrect(): Response
    {
        $this->requireAdmin();
        if ($err = $this->checkCsrfTokenForAjax()) return $err;

        $resultId = (int)($_POST['result_id'] ?? 0);
        if ($resultId <= 0) {
            return new Response(400, ['Content-Type' => 'application/json'],
                json_encode(['ok' => false, 'error' => 'result_id is required']));
        }

        try {
            $pdo        = $this->getPdo();
            $resultRepo = new ReconciliationResultRepository($pdo);
            $user       = Session::user();
            $username   = $user['username'] ?? 'unknown';

            $result = $resultRepo->findById($resultId);
            if ($result === null) {
                return new Response(404, ['Content-Type' => 'application/json'],
                    json_encode(['ok' => false, 'error' => 'Result not found']));
            }

            $personId = (int)($result['linked_person_id'] ?? $result['person_id'] ?? 0);
            if ($personId <= 0) {
                return new Response(400, ['Content-Type' => 'application/json'],
                    json_encode(['ok' => false,
                        'error' => 'No person attached — use Link… instead.']));
            }

            $updated = $resultRepo->markAsCorrect($resultId, $username);
            if (!$updated) {
                return new Response(500, ['Content-Type' => 'application/json'],
                    json_encode(['ok' => false, 'error' => 'Could not mark as correct']));
            }

            $personRepo = new \App\Repositories\PersonRepository($pdo);
            $person     = $personRepo->findById($personId);
            $personName = $person
                ? trim(($person['first_name'] ?? '') . ' ' . ($person['last_name'] ?? ''))
                : '';

            $source  = self::formatSourceSystem($result['source_system'] ?? null);
            $extId   = $result['external_id'] ?? "ID:{$resultId}";
            $summary = "{$extId} ({$source}) marked as Correct"
                     . ($personName !== '' ? " for {$personName}" : '')
                     . " by {$username}";

            $this->logAction('reconciliation_mark_correct', [
                'badge_number' => $person['badge_number'] ?? null,
                'summary'      => $summary,
                'result_id'    => $resultId,
                'person_id'    => $personId,
                'person_name'  => $personName,
                'external_id'  => $result['external_id'] ?? null,
                'source'       => $result['source_system'] ?? null,
            ]);

            return new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'ok'          => true,
                'person_name' => $personName,
                'badge'       => $person['badge_number'] ?? null,
                'status'      => $person['status'] ?? null,
                'csrf_token'  => Session::csrfToken(),
            ]));
        } catch (\Throwable $e) {
            return new Response(500, ['Content-Type' => 'application/json'],
                json_encode(['ok' => false, 'error' => 'Unexpected error: ' . $e->getMessage()]));
        }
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

            $this->logAction('reconciliation_link_manual', [
                'badge_number' => $person['badge_number'],
                'summary'      => $summary,
                'result_id'    => $resultId,
                'person_id'    => $personId,
                'person_name'  => $person['first_name'] . ' ' . $person['last_name'],
                'external_id'  => $result['external_id'] ?? null,
                'source'       => $result['source_system'] ?? null,
            ]);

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
            $user       = Session::user();
            $username   = $user['username'] ?? 'unknown';

            $personRepo = new \App\Repositories\PersonRepository($pdo);
            $person     = $personRepo->findById($personId);
            if ($person === null) {
                return new Response(404, ['Content-Type' => 'application/json'],
                    json_encode(['ok' => false, 'error' => 'Person not found']));
            }

            $preResults  = $resultRepo->findByIds($resultIds);
            $count       = $resultRepo->bulkLinkToPerson($resultIds, $personId, $username);

            $sources     = array_unique(array_filter(array_column($preResults, 'source_system')));
            $sourceStr   = count($sources) === 1
                ? self::formatSourceSystem(reset($sources))
                : (count($sources) > 1 ? 'multiple systems' : 'Unknown');
            $accountsStr = self::accountsLabel($preResults);
            $summary     = "{$accountsStr} ({$sourceStr}) bulk linked to {$person['first_name']} {$person['last_name']} by {$username}";

            $this->logAction('reconciliation_bulk_link_manual', [
                'badge_number' => $person['badge_number'],
                'summary'      => $summary,
                'result_ids'   => $resultIds,
                'person_id'    => $personId,
                'person_name'  => $person['first_name'] . ' ' . $person['last_name'],
                'count'        => $count,
            ]);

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

            $this->logAction('reconciliation_unlink_manual', [
                'summary'    => $summary,
                'result_ids' => $resultIds,
                'unlinked'   => $count,
            ]);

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
            $user       = Session::user();
            $username   = $user['username'] ?? 'unknown';

            $preResults  = $resultRepo->findByIds($resultIds);
            $count       = $resultRepo->setServiceAccountFlag($resultIds, $flag, $username);

            $accountsStr = self::accountsLabel($preResults);
            $verb        = $flag ? 'marked as service account' : 'unmarked as service account';
            $summary     = "{$accountsStr} {$verb} by {$username}";

            $this->logAction(
                $flag ? 'reconciliation_mark_service_account' : 'reconciliation_unmark_service_account',
                ['summary' => $summary, 'result_ids' => $resultIds, 'count' => $count]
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

        $pdo         = $this->getPdo();
        $mappingRepo = new \App\Repositories\ConnectorGroupSystemRepository($pdo);
        $systemRepo  = new SystemRepository($pdo);

        try {
            $mappingRepo->addConnectorSystemMapping($connectorKey, $systemId);

            $sysRow = $systemRepo->findById($systemId);
            $this->logAction('connector_mapping_added', [
                'connector_key' => $connectorKey,
                'system_id'     => $systemId,
                'system_name'   => $sysRow['system_name'] ?? null,
            ]);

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

        $pdo         = $this->getPdo();
        $mappingRepo = new \App\Repositories\ConnectorGroupSystemRepository($pdo);
        $systemRepo  = new SystemRepository($pdo);

        try {
            $mappingRepo->removeConnectorSystemMapping($connectorKey, $systemId);

            $sysRow = $systemRepo->findById($systemId);
            $this->logAction('connector_mapping_removed', [
                'connector_key' => $connectorKey,
                'system_id'     => $systemId,
                'system_name'   => $sysRow['system_name'] ?? null,
            ]);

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
        $showOn = [
            'new_hire'    => ($_POST['show_on_new_hire']    ?? '0') === '1',
            'transfer'    => ($_POST['show_on_transfer']    ?? '0') === '1',
            'termination' => ($_POST['show_on_termination'] ?? '0') === '1',
            'rehire'      => ($_POST['show_on_rehire']      ?? '0') === '1',
        ];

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
            $id = $repo->create($label, $fieldName, $type, $fieldOptions, $required, $showList, $sortOrder, $showOn);

            $this->logAction('create_custom_field', [
                'field_id'    => $id,
                'field_label' => $label,
                'field_type'  => $type,
                'show_on'     => $showOn,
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
        $showOn = [
            'new_hire'    => ($_POST['show_on_new_hire']    ?? '0') === '1',
            'transfer'    => ($_POST['show_on_transfer']    ?? '0') === '1',
            'termination' => ($_POST['show_on_termination'] ?? '0') === '1',
            'rehire'      => ($_POST['show_on_rehire']      ?? '0') === '1',
        ];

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
            $repo->update($id, $label, $fieldName, $type, $fieldOptions, $required, $showList, $sortOrder, $active, $showOn);

            $this->logAction('update_custom_field', [
                'field_id'    => $id,
                'field_label' => $label,
                'field_type'  => $type,
                'active'      => $active,
                'show_on'     => $showOn,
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

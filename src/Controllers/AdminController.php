<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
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
                ['updates' => $updates],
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

    public function reconciliation(): Response
    {
        $this->requireAdmin();

        $pdo = $this->getPdo();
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

        $results = $resultRepo->getResults($filters);
        $summary = $resultRepo->getSourceSystemSummary();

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
            $auditRepo->logAction(
                $user['username'] ?? 'system',
                'connector_mapping_added',
                null,
                ['connector_key' => $connectorKey, 'system_id' => $systemId],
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
            $auditRepo->logAction(
                $user['username'] ?? 'system',
                'connector_mapping_removed',
                null,
                ['connector_key' => $connectorKey, 'system_id' => $systemId],
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            );

            \App\Http\Flash::set('success', 'Mapping removed successfully.');
        } catch (\Exception $e) {
            \App\Http\Flash::set('error', 'Failed to remove mapping: ' . $e->getMessage());
        }

        header("Location: /admin/connector-mappings");
        exit;
    }
}

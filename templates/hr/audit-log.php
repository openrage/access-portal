<?php
$actionLabels = [
    'new_hire'                           => ['New Hire',               'action-hr'],
    'transfer'                           => ['Transfer',                'action-hr'],
    'termination'                        => ['Termination',             'action-hr'],
    'rehire'                             => ['Rehire',                  'action-hr'],
    'update_access_matrix'               => ['Access Matrix Updated',   'action-admin'],
    'create_system'                      => ['System Created',          'action-system'],
    'update_system'                      => ['System Updated',          'action-system'],
    'delete_system'                      => ['System Deleted',          'action-system'],
    'create_job_code'                    => ['Job Code Created',        'action-system'],
    'update_job_code'                    => ['Job Code Updated',        'action-system'],
    'delete_job_code'                    => ['Job Code Deleted',        'action-system'],
    'create_department'                  => ['Department Created',      'action-system'],
    'update_department'                  => ['Department Updated',      'action-system'],
    'delete_department'                  => ['Department Deleted',      'action-system'],
    'reconciliation_link_manual'         => ['Manual Link',             'action-recon'],
    'reconciliation_bulk_link_manual'    => ['Bulk Link',               'action-recon'],
    'reconciliation_unlink_manual'       => ['Unlink',                  'action-recon'],
    'reconciliation_mark_service_account'   => ['Mark Svc Account',    'action-recon'],
    'reconciliation_unmark_service_account' => ['Unmark Svc Account',  'action-recon'],
    'connector_mapping_added'            => ['Connector Mapping Added', 'action-admin'],
    'connector_mapping_removed'          => ['Connector Mapping Removed', 'action-admin'],
    'reconciliation_started'             => ['Recon Started',           'action-recon'],
    'reconciliation_completed'           => ['Recon Completed',         'action-recon'],
    'run_connector'                      => ['Connector Run',           'action-admin'],
];
?>
<?php include __DIR__ . '/../layout/header.php'; ?>

<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <h2 style="margin:0">Audit Log</h2>
    <a href="/hr/audit-log/export" class="btn btn-export">Export CSV</a>
</div>

<div style="margin-bottom:20px">
    <a href="/hr/requests" class="action-btn" style="background:#6c757d">&#8592; HR Requests</a>
</div>

<?php if (!empty($logs)): ?>
<div class="table-wrapper">
    <table style="min-width:900px">
        <thead>
            <tr>
                <th style="width:160px">Time</th>
                <th style="width:110px">User</th>
                <th style="width:160px">Action</th>
                <th style="width:90px">Badge</th>
                <th>Details</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($logs as $log):
                $raw     = $log['details'] ?? '{}';
                $decoded = json_decode($raw, true) ?? [];
                $summary = $decoded['summary'] ?? null;
                $action  = (string)$log['action'];
                [$label, $cls] = $actionLabels[$action] ?? [ucwords(str_replace('_', ' ', $action)), 'action-admin'];
            ?>
                <tr>
                    <td style="white-space:nowrap;font-size:0.85rem;color:#555">
                        <?= htmlspecialchars((string)$log['created_at']) ?>
                    </td>
                    <td style="font-size:0.88rem;font-weight:500">
                        <?= htmlspecialchars((string)$log['username']) ?>
                    </td>
                    <td>
                        <span class="audit-action <?= $cls ?>">
                            <?= htmlspecialchars($label) ?>
                        </span>
                    </td>
                    <td style="font-size:0.88rem;color:#555">
                        <?= htmlspecialchars((string)($log['badge_number'] ?? '')) ?>
                    </td>
                    <td>
                        <?php if ($summary !== null): ?>
                            <span style="font-size:0.9rem"><?= htmlspecialchars($summary) ?></span>
                            <details style="margin-top:4px">
                                <summary style="font-size:0.78rem;color:#888;cursor:pointer;user-select:none">Raw JSON</summary>
                                <pre style="max-width:420px;overflow-x:auto;white-space:pre-wrap;
                                           font-size:0.78rem;margin:6px 0 0;background:#f8f9fc;
                                           border:1px solid #e4e8f0;border-radius:4px;padding:8px"><?= htmlspecialchars(json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre>
                            </details>
                        <?php else: ?>
                            <pre style="max-width:420px;overflow-x:auto;white-space:pre-wrap;
                                       font-size:0.78rem;margin:0;background:#f8f9fc;
                                       border:1px solid #e4e8f0;border-radius:4px;padding:8px"><?= htmlspecialchars(json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
    <div style="background:white;border-radius:8px;padding:40px;text-align:center;color:#666;box-shadow:0 2px 8px rgba(0,0,0,0.06)">
        No audit log entries yet.
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

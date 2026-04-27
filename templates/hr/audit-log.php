<?php
$actionLabels = [
    'new_hire'                           => 'New Hire',
    'transfer'                           => 'Transfer',
    'termination'                        => 'Termination',
    'rehire'                             => 'Rehire',
    'update_access_matrix'               => 'Access Matrix Updated',
    'create_system'                      => 'System Created',
    'update_system'                      => 'System Updated',
    'delete_system'                      => 'System Deleted',
    'create_job_code'                    => 'Job Code Created',
    'update_job_code'                    => 'Job Code Updated',
    'delete_job_code'                    => 'Job Code Deleted',
    'reconciliation_link_manual'         => 'Manual Link',
    'reconciliation_bulk_link_manual'    => 'Bulk Link',
    'reconciliation_unlink_manual'       => 'Unlink',
    'reconciliation_mark_service_account'   => 'Mark Service Account',
    'reconciliation_unmark_service_account' => 'Unmark Service Account',
    'connector_mapping_added'            => 'Connector Mapping Added',
    'connector_mapping_removed'          => 'Connector Mapping Removed',
    'reconciliation_started'             => 'Reconciliation Started',
    'reconciliation_completed'           => 'Reconciliation Completed',
    'run_connector'                      => 'Connector Run',
];
?>
<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Audit Log</h2>

<div class="quick-actions" style="margin-bottom: 25px;">
    <a href="/hr/requests" class="action-btn">Back to HR Requests</a>
    <a href="/hr/audit-log/export" class="action-btn btn-export">Export CSV</a>
</div>

<?php if (!empty($logs)): ?>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>Time</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Badge</th>
                    <th>What Happened</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($logs as $log): ?>
                    <?php
                        $raw     = $log['details'] ?? '{}';
                        $decoded = json_decode($raw, true) ?? [];
                        $summary = $decoded['summary'] ?? null;
                        $action  = (string)$log['action'];
                        $label   = $actionLabels[$action] ?? ucwords(str_replace('_', ' ', $action));
                    ?>
                    <tr>
                        <td style="white-space: nowrap;"><?= htmlspecialchars((string)$log['created_at']) ?></td>
                        <td><?= htmlspecialchars((string)$log['username']) ?></td>
                        <td><strong><?= htmlspecialchars($label) ?></strong></td>
                        <td><?= htmlspecialchars((string)($log['badge_number'] ?? '')) ?></td>
                        <td>
                            <?php if ($summary !== null): ?>
                                <span><?= htmlspecialchars($summary) ?></span>
                                <details style="margin-top: 4px;">
                                    <summary style="font-size: 11px; color: #888; cursor: pointer;">Raw details</summary>
                                    <pre style="max-width: 380px; overflow-x: auto; white-space: pre-wrap; font-size: 11px; margin-top: 4px;"><?= htmlspecialchars(json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre>
                                </details>
                            <?php else: ?>
                                <pre style="max-width: 400px; overflow-x: auto; white-space: pre-wrap; font-size: 12px;"><?= htmlspecialchars(json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else: ?>
    <p>No audit logs found yet.</p>
<?php endif; ?>
<?php include __DIR__ . '/../layout/footer.php'; ?>

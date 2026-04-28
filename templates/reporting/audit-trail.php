<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
$actionLabels = [
    'new_hire'                              => ['New Hire',                 'action-hr'],
    'transfer'                              => ['Transfer',                  'action-hr'],
    'termination'                           => ['Termination',               'action-hr'],
    'rehire'                                => ['Rehire',                    'action-hr'],
    'update_access_matrix'                  => ['Access Matrix Updated',     'action-admin'],
    'create_system'                         => ['System Created',            'action-system'],
    'update_system'                         => ['System Updated',            'action-system'],
    'delete_system'                         => ['System Deleted',            'action-system'],
    'create_job_code'                       => ['Job Code Created',          'action-system'],
    'update_job_code'                       => ['Job Code Updated',          'action-system'],
    'delete_job_code'                       => ['Job Code Deleted',          'action-system'],
    'create_department'                     => ['Department Created',        'action-system'],
    'update_department'                     => ['Department Updated',        'action-system'],
    'delete_department'                     => ['Department Deleted',        'action-system'],
    'reconciliation_link_manual'            => ['Manual Link',               'action-recon'],
    'reconciliation_bulk_link_manual'       => ['Bulk Link',                 'action-recon'],
    'reconciliation_unlink_manual'          => ['Unlink',                    'action-recon'],
    'reconciliation_mark_service_account'   => ['Mark Svc Account',         'action-recon'],
    'reconciliation_unmark_service_account' => ['Unmark Svc Account',       'action-recon'],
    'connector_mapping_added'               => ['Connector Mapping Added',   'action-admin'],
    'connector_mapping_removed'             => ['Connector Mapping Removed', 'action-admin'],
    'reconciliation_started'                => ['Recon Started',             'action-recon'],
    'reconciliation_completed'              => ['Recon Completed',           'action-recon'],
    'run_connector'                         => ['Connector Run',             'action-admin'],
    'report_export'                         => ['Report Exported',           'action-admin'],
];
?>

<div style="display:flex;align-items:center;gap:12px;margin-bottom:8px">
    <a href="/reports" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; Reports</a>
</div>
<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <h2 style="margin:0">Audit Trail</h2>
    <a href="/reports/audit-trail/export?<?= htmlspecialchars(http_build_query($filters)) ?>"
       class="btn btn-export">Export CSV</a>
</div>

<!-- ── Filters ─────────────────────────────────────────────── -->
<form method="GET" action="/reports/audit-trail" style="margin-bottom:20px">
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end">
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">Action Type</label>
            <select name="action" style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem">
                <option value="">All Actions</option>
                <?php foreach ($actions as $act):
                    [$label] = $actionLabels[$act] ?? [ucwords(str_replace('_', ' ', $act))];
                ?>
                <option value="<?= htmlspecialchars($act) ?>" <?= ($filters['action'] ?? '') === $act ? 'selected' : '' ?>>
                    <?= htmlspecialchars($label) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">Username</label>
            <input type="text" name="username" value="<?= htmlspecialchars($filters['username'] ?? '') ?>"
                   placeholder="Filter by user…"
                   style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem;width:150px">
        </div>
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">Badge Number</label>
            <input type="text" name="badge_number" value="<?= htmlspecialchars($filters['badge_number'] ?? '') ?>"
                   placeholder="Badge #"
                   style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem;width:100px">
        </div>
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">From Date</label>
            <input type="date" name="date_from" value="<?= htmlspecialchars($filters['date_from'] ?? '') ?>"
                   style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem">
        </div>
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">To Date</label>
            <input type="date" name="date_to" value="<?= htmlspecialchars($filters['date_to'] ?? '') ?>"
                   style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem">
        </div>
        <button type="submit" class="btn btn-transfer" style="padding:7px 16px">Filter</button>
        <?php if (!empty(array_filter($filters))): ?>
        <a href="/reports/audit-trail" class="btn btn-secondary" style="padding:7px 16px">Clear</a>
        <?php endif; ?>
    </div>
</form>

<div style="font-size:0.85rem;color:#888;margin-bottom:8px">
    Showing <?= number_format(count($logs)) ?> of <?= number_format($total) ?> entries
    <?php if (!empty(array_filter($filters))): ?>
    <span>(filtered)</span>
    <?php endif; ?>
</div>

<!-- ── Results ─────────────────────────────────────────────── -->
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
                            <pre style="max-width:420px;overflow-x:auto;white-space:pre-wrap;font-size:0.75rem;color:#444;background:#f8f8f8;padding:6px 10px;border-radius:4px;margin-top:4px"><?= htmlspecialchars(json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                        </details>
                    <?php elseif (!empty($decoded)): ?>
                        <details>
                            <summary style="font-size:0.78rem;color:#888;cursor:pointer;user-select:none">View JSON</summary>
                            <pre style="max-width:420px;overflow-x:auto;white-space:pre-wrap;font-size:0.75rem;color:#444;background:#f8f8f8;padding:6px 10px;border-radius:4px;margin-top:4px"><?= htmlspecialchars(json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                        </details>
                    <?php else: ?>
                        <span style="color:#ccc;font-size:0.82rem">—</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<div class="pagination" style="margin-top:16px">
    <?php if ($page > 1): ?>
    <a class="page-link" href="/reports/audit-trail?<?= htmlspecialchars(http_build_query(array_merge($filters, ['page' => $page - 1]))) ?>">&#8249; Prev</a>
    <?php endif; ?>
    <?php for ($i = max(1, $page - 3); $i <= min($totalPages, $page + 3); $i++): ?>
    <a class="page-link <?= $i === $page ? 'active' : '' ?>"
       href="/reports/audit-trail?<?= htmlspecialchars(http_build_query(array_merge($filters, ['page' => $i]))) ?>">
        <?= $i ?>
    </a>
    <?php endfor; ?>
    <?php if ($page < $totalPages): ?>
    <a class="page-link" href="/reports/audit-trail?<?= htmlspecialchars(http_build_query(array_merge($filters, ['page' => $page + 1]))) ?>">Next &#8250;</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php else: ?>
<div style="text-align:center;padding:60px 20px;color:#999">
    <div style="font-size:2rem;margin-bottom:12px">&#128196;</div>
    <div>No audit entries match the current filters.</div>
    <?php if (!empty(array_filter($filters))): ?>
    <a href="/reports/audit-trail" style="display:inline-block;margin-top:10px;color:#3182ce">Clear all filters</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

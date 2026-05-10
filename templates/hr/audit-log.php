<?php
// ── Action metadata: [label, category, color] ────────────────
$actionMeta = [
    // HR lifecycle
    'new_hire'                              => ['New Hire',                'hr',    '#38a169'],
    'transfer'                              => ['Transfer',                'hr',    '#3182ce'],
    'termination'                           => ['Termination',             'hr',    '#e53e3e'],
    'rehire'                                => ['Rehire',                  'hr',    '#805ad5'],
    // IT workflow
    'never_started'                         => ['Never Started',           'it',    '#dd6b20'],
    'request_status_change'                 => ['Status Change',           'it',    '#3182ce'],
    'request_completed'                     => ['Request Completed',       'it',    '#38a169'],
    'system_action'                         => ['System Action',           'it',    '#2b6cb0'],
    'system_note'                           => ['System Note',             'it',    '#718096'],
    // Reconciliation
    'reconciliation_link_manual'            => ['Manual Link',             'recon', '#744210'],
    'reconciliation_bulk_link_manual'       => ['Bulk Link',               'recon', '#744210'],
    'reconciliation_unlink_manual'          => ['Unlink',                  'recon', '#c05621'],
    'reconciliation_mark_service_account'   => ['Mark Svc Account',       'recon', '#553c9a'],
    'reconciliation_unmark_service_account' => ['Unmark Svc Account',     'recon', '#553c9a'],
    'reconciliation_started'                => ['Recon Started',           'recon', '#718096'],
    'reconciliation_completed'              => ['Recon Completed',         'recon', '#276749'],
    // Admin / system
    'update_access_matrix'                  => ['Access Matrix',           'admin', '#2c5282'],
    'create_system'                         => ['System Created',          'admin', '#276749'],
    'update_system'                         => ['System Updated',          'admin', '#2b6cb0'],
    'delete_system'                         => ['System Deleted',          'admin', '#c53030'],
    'create_job_code'                       => ['Job Code Created',        'admin', '#276749'],
    'update_job_code'                       => ['Job Code Updated',        'admin', '#2b6cb0'],
    'delete_job_code'                       => ['Job Code Deleted',        'admin', '#c53030'],
    'create_department'                     => ['Department Created',      'admin', '#276749'],
    'update_department'                     => ['Department Updated',      'admin', '#2b6cb0'],
    'delete_department'                     => ['Department Deleted',      'admin', '#c53030'],
    'run_connector'                         => ['Connector Run',           'admin', '#553c9a'],
    'connector_mapping_added'               => ['Connector Mapping +',     'admin', '#276749'],
    'connector_mapping_removed'             => ['Connector Mapping −',     'admin', '#c53030'],
    'create_custom_field'                   => ['Custom Field Created',    'admin', '#276749'],
    'update_custom_field'                   => ['Custom Field Updated',    'admin', '#2b6cb0'],
    'delete_custom_field'                   => ['Custom Field Deleted',    'admin', '#c53030'],
    'report_export'                         => ['Report Export',           'admin', '#718096'],
];

$catLabel = ['hr' => 'HR', 'it' => 'IT', 'recon' => 'Reconciliation', 'admin' => 'Admin'];
$catColor = ['hr' => '#38a169', 'it' => '#3182ce', 'recon' => '#744210', 'admin' => '#553c9a'];

$currentFilters = $filters ?? [];
$exportQs = http_build_query($currentFilters);

$auditQs = static function (array $extra) use (&$currentFilters): string {
    // Strip empty values so URLs don't carry stale "?date_from=" type junk
    // when the user toggles a quick-filter pill.
    return http_build_query(array_filter(
        array_merge($currentFilters, $extra),
        fn($v) => $v !== '' && $v !== null
    ));
};
?>
<?php include __DIR__ . '/../layout/header.php'; ?>

<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:8px">
    <h2 style="margin:0">Audit Log</h2>
    <a href="/hr/audit-log/export?<?= $exportQs ?>" class="btn btn-export">Export CSV</a>
</div>
<div style="margin-bottom:18px">
    <a href="/hr/requests" style="color:#888;font-size:0.88rem;text-decoration:none">&#8592; HR Requests</a>
</div>

<!-- ── Filters ────────────────────────────────────────────────── -->
<form method="GET" action="/hr/audit-log" style="margin-bottom:20px">
    <div style="display:grid;grid-template-columns:1fr 1fr auto auto auto;gap:8px;align-items:end">

        <div>
            <label style="display:block;font-size:0.75rem;font-weight:600;color:#718096;margin-bottom:3px">Search</label>
            <input type="text" name="search" value="<?= htmlspecialchars($currentFilters['search'] ?? '') ?>"
                   placeholder="Summary, user, badge..."
                   style="width:100%;padding:7px 10px;border:1px solid #cbd5e0;border-radius:4px;font-size:0.88rem;box-sizing:border-box">
        </div>

        <div>
            <label style="display:block;font-size:0.75rem;font-weight:600;color:#718096;margin-bottom:3px">Action</label>
            <select name="action" style="width:100%;padding:7px 10px;border:1px solid #cbd5e0;border-radius:4px;font-size:0.85rem">
                <option value="">All actions</option>
                <?php foreach (($actions ?? []) as $act):
                    [$aLbl] = $actionMeta[$act] ?? [ucwords(str_replace('_', ' ', $act)), 'admin', '#718096'];
                ?>
                <option value="<?= htmlspecialchars($act) ?>" <?= ($currentFilters['action'] ?? '') === $act ? 'selected' : '' ?>>
                    <?= htmlspecialchars($aLbl) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label style="display:block;font-size:0.75rem;font-weight:600;color:#718096;margin-bottom:3px">Category</label>
            <select name="category" style="padding:7px 10px;border:1px solid #cbd5e0;border-radius:4px;font-size:0.85rem">
                <option value="">All</option>
                <?php foreach ($catLabel as $k => $lbl): ?>
                <option value="<?= $k ?>" <?= ($currentFilters['category'] ?? '') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label style="display:block;font-size:0.75rem;font-weight:600;color:#718096;margin-bottom:3px">From</label>
            <input type="date" name="date_from" value="<?= htmlspecialchars($currentFilters['date_from'] ?? '') ?>"
                   style="padding:7px 10px;border:1px solid #cbd5e0;border-radius:4px;font-size:0.85rem">
        </div>

        <div>
            <label style="display:block;font-size:0.75rem;font-weight:600;color:#718096;margin-bottom:3px">To</label>
            <input type="date" name="date_to" value="<?= htmlspecialchars($currentFilters['date_to'] ?? '') ?>"
                   style="padding:7px 10px;border:1px solid #cbd5e0;border-radius:4px;font-size:0.85rem">
        </div>
    </div>

    <div style="display:flex;gap:8px;margin-top:8px;align-items:center">
        <button type="submit" class="btn btn-secondary">Filter</button>
        <?php if (!empty(array_filter($currentFilters))): ?>
        <a href="/hr/audit-log" class="btn btn-secondary" style="background:#718096;color:#fff">Clear</a>
        <?php endif; ?>
        <span style="font-size:0.82rem;color:#a0aec0;margin-left:4px">
            <?= number_format($total ?? 0) ?> entr<?= ($total ?? 0) !== 1 ? 'ies' : 'y' ?>
            <?php if (!empty(array_filter($currentFilters))): ?>&middot; filtered<?php endif; ?>
        </span>
    </div>
</form>

<?php if (!empty($logs)): ?>

<!-- Category quick-filter pills -->
<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:14px">
    <a href="/hr/audit-log?<?= $auditQs(['category' => '', 'page' => 1]) ?>"
       style="font-size:0.75rem;padding:3px 10px;border-radius:10px;text-decoration:none;
              background:<?= empty($currentFilters['category']) ? '#2d3748' : '#edf2f7' ?>;
              color:<?= empty($currentFilters['category']) ? '#fff' : '#718096' ?>">All</a>
    <?php foreach ($catLabel as $k => $lbl): ?>
    <a href="/hr/audit-log?<?= $auditQs(['category' => $k, 'page' => 1]) ?>"
       style="font-size:0.75rem;padding:3px 10px;border-radius:10px;text-decoration:none;
              background:<?= ($currentFilters['category'] ?? '') === $k ? $catColor[$k] : $catColor[$k].'18' ?>;
              color:<?= ($currentFilters['category'] ?? '') === $k ? '#fff' : $catColor[$k] ?>;
              border:1px solid <?= $catColor[$k] ?>44">
        <?= $lbl ?>
    </a>
    <?php endforeach; ?>
</div>

<!-- ── Log entries (sortable / filterable table) ──────────────── -->
<div class="table-wrapper">
<table class="data-table" data-table-id="audit-log">
    <thead>
        <tr>
            <th class="nowrap" data-sort-type="date">Time</th>
            <th class="nowrap">User</th>
            <th class="nowrap">Category</th>
            <th class="nowrap">Action</th>
            <th class="nowrap">Badge</th>
            <th>Summary</th>
            <th data-no-sort data-no-filter>Details</th>
        </tr>
    </thead>
    <tbody>
<?php foreach ($logs as $log):
    $action  = (string)$log['action'];
    $summary = (string)($log['summary'] ?? '');
    $details = json_decode((string)($log['details'] ?? '{}'), true) ?? [];

    if ($summary === '') {
        $summary = \App\Services\AuditSummary::generate($action, $details);
    }

    [$aLabel, $cat, $aColor] = $actionMeta[$action]
        ?? [ucwords(str_replace('_', ' ', $action)), 'admin', '#718096'];

    $catCol  = $catColor[$cat] ?? '#718096';
    $catName = $catLabel[$cat] ?? $cat;
    $badge   = (string)($log['badge_number'] ?? '');
    $ts      = substr((string)$log['created_at'], 0, 16);

    $displayDetails = $details;
    unset($displayDetails['summary']);
    $hasDetails = !empty($displayDetails);
    $jsonPretty = $hasDetails
        ? json_encode($displayDetails, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        : '';
?>
        <tr>
            <td class="nowrap" data-sort-value="<?= htmlspecialchars((string)$log['created_at']) ?>"
                style="font-family:monospace;font-size:0.78rem;color:#4a5568">
                <?= htmlspecialchars($ts) ?>
            </td>
            <td class="nowrap" style="font-weight:600;color:#2d3748;font-size:0.86rem">
                <?= htmlspecialchars((string)$log['username']) ?>
            </td>
            <td class="nowrap" data-sort-value="<?= htmlspecialchars($catName) ?>">
                <span style="font-size:0.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.3px;color:<?= $catCol ?>;background:<?= $catCol ?>1a;border:1px solid <?= $catCol ?>33;padding:2px 7px;border-radius:9px">
                    <?= htmlspecialchars($catName) ?>
                </span>
            </td>
            <td class="nowrap" data-sort-value="<?= htmlspecialchars($aLabel) ?>">
                <span style="font-size:0.72rem;font-weight:700;color:#fff;background:<?= $aColor ?>;padding:2px 7px;border-radius:9px;white-space:nowrap">
                    <?= htmlspecialchars($aLabel) ?>
                </span>
            </td>
            <td class="nowrap" style="color:#718096;font-size:0.82rem">
                <?= $badge !== '' ? htmlspecialchars($badge) : '<span style="color:#cbd5e0">—</span>' ?>
            </td>
            <td style="font-size:0.9rem;color:#1a202c;line-height:1.4">
                <?= htmlspecialchars($summary) ?>
            </td>
            <td class="actions-col">
                <?php if ($hasDetails): ?>
                <details>
                    <summary style="font-size:0.75rem;color:#3182ce;cursor:pointer;user-select:none">
                        Show
                    </summary>
                    <pre style="margin:6px 0 0;font-size:0.72rem;background:#f7fafc;border:1px solid #e2e8f0;border-radius:4px;padding:7px;white-space:pre-wrap;max-width:420px;max-height:180px;overflow:auto;line-height:1.4"><?= htmlspecialchars($jsonPretty) ?></pre>
                </details>
                <?php else: ?>
                <span style="color:#cbd5e0;font-size:0.78rem">—</span>
                <?php endif; ?>
            </td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>

<!-- ── Pagination ──────────────────────────────────────────────── -->
<?php if (($totalPages ?? 1) > 1): ?>
<div style="display:flex;align-items:center;justify-content:center;gap:6px;margin:14px 0 6px;flex-wrap:wrap">
    <?php if ($page > 1): ?>
    <a href="/hr/audit-log?<?= $auditQs(['page' => $page - 1]) ?>" class="btn btn-secondary" style="padding:5px 12px;font-size:0.85rem">&#8592; Prev</a>
    <?php endif; ?>

    <?php for ($i = max(1, $page - 3); $i <= min($totalPages, $page + 3); $i++): ?>
        <?php if ($i === $page): ?>
        <span style="font-weight:700;color:#2d3748;padding:5px 10px"><?= $i ?></span>
        <?php else: ?>
        <a href="/hr/audit-log?<?= $auditQs(['page' => $i]) ?>" style="color:#3182ce;padding:5px 10px"><?= $i ?></a>
        <?php endif; ?>
    <?php endfor; ?>

    <?php if ($page < $totalPages): ?>
    <a href="/hr/audit-log?<?= $auditQs(['page' => $page + 1]) ?>" class="btn btn-secondary" style="padding:5px 12px;font-size:0.85rem">Next &#8594;</a>
    <?php endif; ?>
</div>
<div style="text-align:center;font-size:0.8rem;color:#a0aec0;margin-bottom:16px">
    Showing <?= $offset + 1 ?>–<?= min($offset + count($logs), $total) ?> of <?= number_format($total) ?>
</div>
<?php endif; ?>

<?php else: ?>
<div style="text-align:center;padding:60px;color:#a0aec0;border:2px dashed #e2e8f0;border-radius:8px">
    <div style="font-size:2rem;margin-bottom:10px">&#128203;</div>
    No audit log entries<?php if (!empty(array_filter($currentFilters))): ?> matching your filters<?php endif; ?>.
</div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

<?php
$statusLabel = [
    'pending'   => 'Submitted',
    'on_leave'  => 'On Leave',
    'returned'  => 'Returned',
    'cancelled' => 'Cancelled',
];
$statusBadge = [
    'pending'   => 'badge-warning',
    'on_leave'  => 'badge-orange',
    'returned'  => 'badge-success',
    'cancelled' => 'badge-secondary',
];
$typeLabel = [
    'medical'  => 'Medical',
    'fmla'     => 'FMLA',
    'parental' => 'Parental',
    'military' => 'Military',
    'personal' => 'Personal',
    'other'    => 'Other',
];
$actionColor = [
    'suspend' => '#2b6cb0',
    'revoke'  => '#c53030',
    'none'    => '#718096',
];
$actionLabel = [
    'suspend' => 'Suspend',
    'revoke'  => 'Revoke',
    'none'    => 'No Change',
];
?>

<div class="page-header">
    <div>
        <h2>Leave of Absence</h2>
        <p class="page-subtitle">Active access-governance events &mdash; suspend on LOA, restore on return.</p>
    </div>
    <div class="page-header-actions">
        <a href="/m/leave-management/new" class="btn btn-transfer">+ New LOA Event</a>
        <a href="/m/leave-management/history" class="btn btn-secondary">Full History</a>
        <a href="/m/leave-management/export" class="btn btn-export">Export CSV</a>
    </div>
</div>

<div class="kpi-grid" style="grid-template-columns:repeat(auto-fit,minmax(200px,1fr));margin-bottom:20px">
    <div class="kpi-card kpi-warning">
        <div class="kpi-value"><?= (int)($counts['pending'] ?? 0) ?></div>
        <div class="kpi-label">Submitted</div>
    </div>
    <div class="kpi-card" style="border-left-color:#dd6b20">
        <div class="kpi-value" style="color:#c05621"><?= (int)($counts['on_leave'] ?? 0) ?></div>
        <div class="kpi-label">Currently On Leave</div>
    </div>
</div>

<?php
$pendingItCount = count(array_filter($rows ?? [], fn($r) => $r['it_action_pending'] ?? false));
if ($pendingItCount > 0):
?>
<div class="callout callout-warning" style="display:flex;align-items:center;gap:10px">
    <span style="font-size:1.1rem">&#9201;</span>
    <div>
        <strong><?= $pendingItCount ?> event<?= $pendingItCount !== 1 ? 's' : '' ?> with pending IT actions</strong>
        <span class="text-sm"> &mdash; access has not been fully suspended in all required systems.</span>
    </div>
</div>
<?php endif; ?>

<div class="table-wrapper">
    <table class="data-table" data-table-id="leave-active">
        <thead>
            <tr>
                <th style="width:90px">Badge</th>
                <th>Employee</th>
                <th style="width:90px">Type</th>
                <th style="width:110px" data-sort-type="date">Leave Start</th>
                <th style="width:130px" data-sort-type="date">Exp. Return</th>
                <th style="width:130px">Status</th>
                <th style="width:105px">Access</th>
                <th style="width:70px" data-no-sort></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows)): ?>
            <tr>
                <td colspan="8">
                    <div class="empty-state" style="margin:0;box-shadow:none;padding:36px 0">
                        <div class="empty-state-icon">&#10003;</div>
                        <div class="empty-state-title">No active leave events</div>
                        <p>All employees are accounted for.</p>
                    </div>
                </td>
            </tr>
            <?php else: ?>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td class="text-mono text-sm"><?= htmlspecialchars($r['badge_number']) ?></td>
                <td>
                    <a href="/m/leave-management/detail?id=<?= (int)$r['id'] ?>"
                       class="action-link" style="font-weight:600">
                        <?= htmlspecialchars($r['employee_name']) ?>
                    </a>
                </td>
                <td class="text-sm"><?= htmlspecialchars($typeLabel[$r['leave_type']] ?? $r['leave_type']) ?></td>
                <td class="text-sm nowrap"><?= htmlspecialchars((string)$r['leave_start']) ?></td>
                <td class="text-sm nowrap">
                    <?= $r['expected_return']
                        ? htmlspecialchars((string)$r['expected_return'])
                        : '<span class="text-muted">—</span>' ?>
                </td>
                <td>
                    <span class="badge <?= $statusBadge[$r['status']] ?? 'badge-secondary' ?>">
                        <?= htmlspecialchars($statusLabel[$r['status']] ?? $r['status']) ?>
                    </span>
                    <?php if ($r['it_action_pending'] ?? false): ?>
                    <div style="margin-top:4px">
                        <span class="pill pill-warning">&#9201; IT Pending</span>
                    </div>
                    <?php endif; ?>
                </td>
                <td class="text-sm fw-600" style="color:<?= $actionColor[$r['access_action']] ?? '#718096' ?>">
                    <?= htmlspecialchars($actionLabel[$r['access_action']] ?? $r['access_action']) ?>
                </td>
                <td>
                    <a href="/m/leave-management/detail?id=<?= (int)$r['id'] ?>"
                       class="btn btn-secondary btn-sm">View</a>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

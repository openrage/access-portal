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

<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <div>
        <h2 style="margin:0">Leave of Absence</h2>
        <p style="margin:4px 0 0;color:#888;font-size:0.88rem">Active access-governance events &mdash; suspend on LOA, restore on return.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a href="/m/leave-management/new" class="btn btn-transfer">+ New LOA Event</a>
        <a href="/m/leave-management/history" class="btn btn-secondary">Full History</a>
        <a href="/m/leave-management/export" class="btn btn-export">Export CSV</a>
    </div>
</div>

<!-- Stat cards -->
<div style="display:grid;grid-template-columns:repeat(2,1fr);gap:12px;margin-bottom:24px">
    <div style="background:#fffaf0;border:1px solid #fbd38d;border-left:4px solid #d69e2e;border-radius:8px;padding:14px 18px">
        <div style="font-size:1.9rem;font-weight:700;color:#744210"><?= (int)($counts['pending'] ?? 0) ?></div>
        <div style="font-size:0.82rem;color:#975a16;font-weight:600;margin-top:2px">Submitted</div>
    </div>
    <div style="background:#fff5eb;border:1px solid #fbd38d;border-left:4px solid #dd6b20;border-radius:8px;padding:14px 18px">
        <div style="font-size:1.9rem;font-weight:700;color:#c05621"><?= (int)($counts['on_leave'] ?? 0) ?></div>
        <div style="font-size:0.82rem;color:#7b341e;font-weight:600;margin-top:2px">Currently On Leave</div>
    </div>
</div>

<?php
$pendingItCount = count(array_filter($rows ?? [], fn($r) => $r['it_action_pending'] ?? false));
if ($pendingItCount > 0):
?>
<div style="background:#fff5eb;border:1px solid #fbd38d;border-left:5px solid #dd6b20;border-radius:6px;padding:12px 16px;margin-bottom:16px;display:flex;align-items:center;gap:10px">
    <span style="font-size:1.1rem">&#9201;</span>
    <div>
        <strong style="color:#c05621"><?= $pendingItCount ?> event<?= $pendingItCount !== 1 ? 's' : '' ?> with pending IT actions</strong>
        <span style="font-size:0.86rem;color:#7b341e"> &mdash; access has not been fully suspended in all required systems.</span>
    </div>
</div>
<?php endif; ?>

<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th style="width:90px">Badge</th>
                <th>Employee</th>
                <th style="width:90px">Type</th>
                <th style="width:110px">Leave Start</th>
                <th style="width:130px">Exp. Return</th>
                <th style="width:110px">Status</th>
                <th style="width:105px">Access</th>
                <th style="width:70px"></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows)): ?>
            <tr>
                <td colspan="8" style="text-align:center;color:#999;padding:48px 0">
                    <div style="font-size:1.5rem;margin-bottom:8px">&#10003;</div>
                    No active leave events on file.
                </td>
            </tr>
            <?php else: ?>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td style="font-family:monospace;font-size:0.88rem"><?= htmlspecialchars($r['badge_number']) ?></td>
                <td>
                    <a href="/m/leave-management/detail?id=<?= (int)$r['id'] ?>"
                       style="color:#2b6cb0;text-decoration:none;font-weight:600">
                        <?= htmlspecialchars($r['employee_name']) ?>
                    </a>
                </td>
                <td style="font-size:0.88rem"><?= htmlspecialchars($typeLabel[$r['leave_type']] ?? $r['leave_type']) ?></td>
                <td style="font-size:0.88rem"><?= htmlspecialchars((string)$r['leave_start']) ?></td>
                <td style="font-size:0.88rem">
                    <?= $r['expected_return']
                        ? htmlspecialchars((string)$r['expected_return'])
                        : '<span style="color:#aaa">—</span>' ?>
                </td>
                <td>
                    <span class="badge <?= $statusBadge[$r['status']] ?? 'badge-secondary' ?>">
                        <?= htmlspecialchars($statusLabel[$r['status']] ?? $r['status']) ?>
                    </span>
                    <?php if ($r['it_action_pending'] ?? false): ?>
                    <div style="margin-top:3px">
                        <span style="font-size:0.72rem;font-weight:700;color:#c05621;background:#fff5eb;border:1px solid #fbd38d;border-radius:10px;padding:1px 7px;white-space:nowrap">
                            &#9201; IT Pending
                        </span>
                    </div>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.82rem;font-weight:600;color:<?= $actionColor[$r['access_action']] ?? '#718096' ?>">
                    <?= htmlspecialchars($actionLabel[$r['access_action']] ?? $r['access_action']) ?>
                </td>
                <td>
                    <a href="/m/leave-management/detail?id=<?= (int)$r['id'] ?>"
                       class="btn btn-secondary"
                       style="font-size:0.78rem;padding:4px 10px">View</a>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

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
$actionLabel = [
    'suspend' => 'Suspend',
    'revoke'  => 'Revoke',
    'none'    => 'None',
];

$exportQuery = http_build_query(array_filter([
    'search'     => $search ?? '',
    'status'     => $status ?? '',
    'leave_type' => $leaveType ?? '',
    'date_from'  => $dateFrom ?? '',
    'date_to'    => $dateTo ?? '',
]));
?>

<div style="display:flex;align-items:center;gap:10px;margin-bottom:16px">
    <a href="/m/leave-management" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; Leave of Absence</a>
</div>

<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <div>
        <h2 style="margin:0">Leave History</h2>
        <p style="margin:4px 0 0;color:#888;font-size:0.88rem">
            All LOA governance events &mdash; <?= number_format($total) ?> total
        </p>
    </div>
    <div style="display:flex;gap:8px">
        <a href="/m/leave-management/new" class="btn btn-transfer">+ New LOA Event</a>
        <a href="/m/leave-management/export<?= $exportQuery ? '?' . $exportQuery : '' ?>"
           class="btn btn-export">Export CSV</a>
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
        <span style="font-size:0.86rem;color:#7b341e"> &mdash; access has not been fully suspended or restored.</span>
    </div>
</div>
<?php endif; ?>

<!-- Filters -->
<form method="GET" action="/m/leave-management/history"
      style="background:#f7fafc;border:1px solid #e2e8f0;border-radius:8px;padding:16px;margin-bottom:20px">
    <div style="display:grid;grid-template-columns:2fr 1fr 1fr 1fr 1fr auto;gap:10px;align-items:flex-end">
        <div class="form-group" style="margin-bottom:0">
            <label style="font-size:0.8rem;margin-bottom:4px">Search</label>
            <input type="text" name="search" value="<?= htmlspecialchars($search ?? '') ?>"
                   placeholder="Badge, name, submitted by&hellip;"
                   style="font-size:0.88rem;padding:6px 10px">
        </div>
        <div class="form-group" style="margin-bottom:0">
            <label style="font-size:0.8rem;margin-bottom:4px">Status</label>
            <select name="status" style="font-size:0.88rem;padding:6px 8px">
                <option value="">All</option>
                <?php foreach ($statusLabel as $val => $lbl): ?>
                <option value="<?= $val ?>"<?= (($status ?? '') === $val) ? ' selected' : '' ?>>
                    <?= htmlspecialchars($lbl) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom:0">
            <label style="font-size:0.8rem;margin-bottom:4px">Leave Type</label>
            <select name="leave_type" style="font-size:0.88rem;padding:6px 8px">
                <option value="">All</option>
                <?php foreach ($typeLabel as $val => $lbl): ?>
                <option value="<?= $val ?>"<?= (($leaveType ?? '') === $val) ? ' selected' : '' ?>>
                    <?= htmlspecialchars($lbl) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-bottom:0">
            <label style="font-size:0.8rem;margin-bottom:4px">From</label>
            <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom ?? '') ?>"
                   style="font-size:0.88rem;padding:6px 8px">
        </div>
        <div class="form-group" style="margin-bottom:0">
            <label style="font-size:0.8rem;margin-bottom:4px">To</label>
            <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo ?? '') ?>"
                   style="font-size:0.88rem;padding:6px 8px">
        </div>
        <div style="display:flex;gap:6px">
            <button type="submit" class="btn btn-secondary" style="font-size:0.88rem;padding:6px 14px">Filter</button>
            <?php if (!empty($filters)): ?>
            <a href="/m/leave-management/history" class="btn btn-secondary"
               style="font-size:0.88rem;padding:6px 12px;background:#6c757d">Clear</a>
            <?php endif; ?>
        </div>
    </div>
</form>

<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th style="width:50px">ID</th>
                <th style="width:90px">Badge</th>
                <th>Employee</th>
                <th style="width:90px">Type</th>
                <th style="width:110px">Leave Start</th>
                <th style="width:110px">Returned</th>
                <th style="width:110px">Status</th>
                <th style="width:90px">Access</th>
                <th style="width:120px">Affected Systems</th>
                <th style="width:70px"></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows)): ?>
            <tr>
                <td colspan="10" style="text-align:center;color:#999;padding:48px 0">
                    No leave events found<?= !empty($filters) ? ' matching these filters.' : '.' ?>
                    <?php if (!empty($filters)): ?>
                    <br><a href="/m/leave-management/history" style="color:#3182ce;font-size:0.88rem">Clear filters</a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php else: ?>
            <?php foreach ($rows as $r):
                $sysArr = json_decode($r['affected_systems'] ?? '[]', true) ?: [];
            ?>
            <tr>
                <td style="font-size:0.85rem;color:#718096"><?= (int)$r['id'] ?></td>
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
                    <?= $r['actual_return']
                        ? htmlspecialchars((string)$r['actual_return'])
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
                <td style="font-size:0.82rem"><?= htmlspecialchars($actionLabel[$r['access_action']] ?? $r['access_action']) ?></td>
                <td style="font-size:0.8rem;color:#718096">
                    <?php if (!empty($sysArr)): ?>
                        <?= htmlspecialchars(implode(', ', array_slice($sysArr, 0, 2))) ?>
                        <?php if (count($sysArr) > 2): ?>
                            <span style="color:#aaa"> +<?= count($sysArr) - 2 ?> more</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span style="color:#aaa">—</span>
                    <?php endif; ?>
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

<!-- Pagination -->
<?php if (($pages ?? 1) > 1): ?>
<div style="display:flex;justify-content:center;align-items:center;gap:8px;margin-top:20px">
    <?php
    $baseParams = array_filter([
        'search'     => $search ?? '',
        'status'     => $status ?? '',
        'leave_type' => $leaveType ?? '',
        'date_from'  => $dateFrom ?? '',
        'date_to'    => $dateTo ?? '',
    ]);
    for ($p = 1; $p <= $pages; $p++):
        $params = array_merge($baseParams, ['page' => $p]);
        $href   = '/m/leave-management/history?' . http_build_query($params);
        $active = $p === ($page ?? 1);
    ?>
    <a href="<?= htmlspecialchars($href) ?>"
       style="display:inline-block;padding:5px 11px;border-radius:4px;font-size:0.88rem;text-decoration:none;
              <?= $active
                  ? 'background:#1a3c6e;color:#fff;font-weight:600'
                  : 'background:#f0f0f0;color:#4a5568' ?>">
        <?= $p ?>
    </a>
    <?php endfor; ?>
    <span style="font-size:0.84rem;color:#718096">of <?= $pages ?> pages &mdash; <?= number_format($total) ?> total</span>
</div>
<?php endif; ?>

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
$statusBg = [
    'pending'   => ['#fffaf0', '#f6e05e', '#744210'],
    'on_leave'  => ['#fff5eb', '#fbd38d', '#c05621'],
    'returned'  => ['#f0fff4', '#9ae6b4', '#276749'],
    'cancelled' => ['#f7f7f7', '#cbd5e0', '#4a5568'],
];
$typeLabel = [
    'medical'  => 'Medical Leave',
    'fmla'     => 'FMLA',
    'parental' => 'Parental Leave',
    'military' => 'Military Leave',
    'personal' => 'Personal Leave',
    'other'    => 'Other',
];
$actionLabel = [
    'suspend' => 'Suspend Access',
    'revoke'  => 'Revoke Access',
    'none'    => 'No Access Change',
];
$actionDesc = [
    'suspend' => 'Access will be suspended during leave. Entitlements are preserved and can be restored on return.',
    'revoke'  => 'Access will be fully revoked during leave. Re-provisioning required on return.',
    'none'    => 'No access changes are required for this leave.',
];
$actionColor = ['suspend' => '#2b6cb0', 'revoke' => '#c53030', 'none' => '#718096'];

$status          = $row['status'];
$canStart        = $status === 'pending';
$canReturn       = $status === 'on_leave';
$canCancel       = $status === 'pending';
$isClosed        = in_array($status, ['returned', 'cancelled'], true);
$checklistClosed = $status === 'cancelled'; // 'returned' still needs IT restore actions

[$bgColor, $borderColor, $textColor] = $statusBg[$status] ?? ['#f7f7f7', '#cbd5e0', '#4a5568'];
$csrf = \App\Security\Session::csrfToken();
?>

<div style="display:flex;align-items:center;gap:10px;margin-bottom:16px">
    <a href="/m/leave-management" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; Leave of Absence</a>
    <span style="color:#ccc">/</span>
    <span style="color:#718096;font-size:0.9rem">Event #<?= (int)$row['id'] ?></span>
</div>

<!-- Status banner -->
<div style="background:<?= $bgColor ?>;border:1px solid <?= $borderColor ?>;border-left:5px solid <?= $borderColor ?>;border-radius:8px;padding:14px 20px;margin-bottom:20px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
    <div style="display:flex;align-items:center;gap:12px">
        <span class="badge <?= $statusBadge[$status] ?? 'badge-secondary' ?>" style="font-size:0.85rem;padding:5px 12px">
            <?= htmlspecialchars($statusLabel[$status] ?? $status) ?>
        </span>
        <span style="font-weight:600;color:<?= $textColor ?>;font-size:1rem">
            <?= htmlspecialchars($row['employee_name']) ?>
        </span>
        <span style="color:<?= $textColor ?>;font-size:0.88rem;font-family:monospace">
            #<?= htmlspecialchars($row['badge_number']) ?>
        </span>
    </div>
    <!-- Action buttons -->
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <?php if ($canStart): ?>
        <form method="POST" action="/m/leave-management/start" style="display:inline">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
            <button type="submit" class="btn btn-transfer"
                    onclick="return confirm('Confirm employee has started leave and access action has been applied?')">
                &#9201; Confirm Leave Started
            </button>
        </form>
        <?php endif; ?>

        <?php if ($canReturn): ?>
        <button type="button" class="btn btn-export"
                onclick="document.getElementById('return-form').style.display='block';this.style.display='none'">
            &#8617; Record Return
        </button>
        <?php endif; ?>

        <?php if ($canCancel): ?>
        <form method="POST" action="/m/leave-management/cancel" style="display:inline">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
            <button type="submit" class="btn btn-terminate"
                    onclick="return confirm('Cancel this LOA event? This cannot be undone.')">
                &#10005; Cancel LOA
            </button>
        </form>
        <?php endif; ?>
    </div>
</div>

<!-- Return date form (hidden until button clicked) -->
<?php if ($canReturn): ?>
<div id="return-form" style="display:none;background:#f0fff4;border:1px solid #9ae6b4;border-radius:8px;padding:16px 20px;margin-bottom:20px">
    <div style="font-size:0.78rem;font-weight:700;color:#276749;text-transform:uppercase;letter-spacing:.5px;margin-bottom:12px">
        Record Employee Return
    </div>
    <form method="POST" action="/m/leave-management/return" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
        <div class="form-group" style="margin-bottom:0;flex:0 0 auto">
            <label>Actual Return Date</label>
            <input type="date" name="actual_return" value="<?= date('Y-m-d') ?>" required style="width:180px">
        </div>
        <button type="submit" class="btn btn-export"
                onclick="return confirm('Confirm this return date and restore access per governance policy?')">
            &#8617; Confirm Return
        </button>
        <button type="button" class="btn btn-secondary"
                onclick="document.getElementById('return-form').style.display='none';document.querySelector('.btn-export').style.display=''">
            Cancel
        </button>
    </form>
    <?php if ($row['access_action'] !== 'none'): ?>
    <div style="font-size:0.8rem;color:#276749;margin-top:10px">
        &#9432; After recording the return, restore access in all affected systems per your governance policy.
        This event will be closed and appear in the audit trail.
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Two-column layout -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px">

    <!-- Left: Employee + Leave details -->
    <div>
        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:18px;margin-bottom:12px">
            <div style="font-size:0.74rem;font-weight:700;color:#4a5568;text-transform:uppercase;letter-spacing:.6px;margin-bottom:14px">
                Employee
            </div>
            <table style="width:100%;border-collapse:collapse;font-size:0.9rem">
                <tr>
                    <td style="color:#718096;padding:4px 0;width:120px">Name</td>
                    <td style="font-weight:600"><?= htmlspecialchars($row['employee_name']) ?></td>
                </tr>
                <tr>
                    <td style="color:#718096;padding:4px 0">Badge</td>
                    <td style="font-family:monospace;font-weight:600"><?= htmlspecialchars($row['badge_number']) ?></td>
                </tr>
                <tr>
                    <td style="color:#718096;padding:4px 0">Submitted By</td>
                    <td><?= htmlspecialchars($row['submitted_by']) ?></td>
                </tr>
                <tr>
                    <td style="color:#718096;padding:4px 0">Submitted</td>
                    <td><?= htmlspecialchars(substr((string)$row['created_at'], 0, 16)) ?></td>
                </tr>
            </table>
        </div>

        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:18px">
            <div style="font-size:0.74rem;font-weight:700;color:#4a5568;text-transform:uppercase;letter-spacing:.6px;margin-bottom:14px">
                Leave Details
            </div>
            <table style="width:100%;border-collapse:collapse;font-size:0.9rem">
                <tr>
                    <td style="color:#718096;padding:4px 0;width:140px">Leave Type</td>
                    <td style="font-weight:600"><?= htmlspecialchars($typeLabel[$row['leave_type']] ?? $row['leave_type']) ?></td>
                </tr>
                <tr>
                    <td style="color:#718096;padding:4px 0">Leave Start</td>
                    <td style="font-weight:600"><?= htmlspecialchars((string)$row['leave_start']) ?></td>
                </tr>
                <tr>
                    <td style="color:#718096;padding:4px 0">Exp. Return</td>
                    <td>
                        <?= $row['expected_return']
                            ? htmlspecialchars((string)$row['expected_return'])
                            : '<span style="color:#aaa">Not specified</span>' ?>
                    </td>
                </tr>
                <?php if ($row['actual_return']): ?>
                <tr>
                    <td style="color:#718096;padding:4px 0">Actual Return</td>
                    <td style="font-weight:600;color:#276749"><?= htmlspecialchars((string)$row['actual_return']) ?></td>
                </tr>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <!-- Right: Access Impact + Timeline -->
    <div>
        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:18px;margin-bottom:12px">
            <div style="font-size:0.74rem;font-weight:700;color:#4a5568;text-transform:uppercase;letter-spacing:.6px;margin-bottom:14px">
                Access Impact
            </div>
            <div style="margin-bottom:12px">
                <div style="font-size:0.78rem;color:#718096;margin-bottom:4px">Access Action</div>
                <div style="font-weight:700;font-size:0.95rem;color:<?= $actionColor[$row['access_action']] ?? '#718096' ?>">
                    <?= htmlspecialchars($actionLabel[$row['access_action']] ?? $row['access_action']) ?>
                </div>
                <div style="font-size:0.8rem;color:#718096;margin-top:4px;line-height:1.5">
                    <?= htmlspecialchars($actionDesc[$row['access_action']] ?? '') ?>
                </div>
            </div>

            <div style="font-size:0.78rem;color:#718096;margin-bottom:8px">Affected Systems</div>
            <?php if (!empty($systems)): ?>
            <div style="display:flex;flex-direction:column;gap:5px">
                <?php foreach ($systems as $sys): ?>
                <div style="display:flex;align-items:center;gap:8px;background:#f7fafc;border:1px solid #e2e8f0;border-radius:4px;padding:6px 10px;font-size:0.88rem">
                    <span style="width:8px;height:8px;border-radius:50%;background:<?= $actionColor[$row['access_action']] ?? '#718096' ?>;flex-shrink:0;display:inline-block"></span>
                    <span style="font-weight:500"><?= htmlspecialchars($sys) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div style="color:#aaa;font-size:0.88rem;font-style:italic">No systems recorded at time of submission.</div>
            <?php endif; ?>
        </div>

        <!-- Governance Timeline -->
        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:18px">
            <div style="font-size:0.74rem;font-weight:700;color:#4a5568;text-transform:uppercase;letter-spacing:.6px;margin-bottom:14px">
                Governance Timeline
            </div>
            <?php
            $steps = [
                [
                    'status' => 'pending',
                    'label'  => 'Submitted',
                    'time'   => $row['created_at'],
                    'by'     => $row['submitted_by'],
                ],
                [
                    'status' => 'on_leave',
                    'label'  => 'Leave Started',
                    'time'   => $row['started_at'],
                    'by'     => $row['started_by'],
                ],
                [
                    'status' => 'returned',
                    'label'  => 'Employee Returned',
                    'time'   => $row['returned_at'],
                    'by'     => $row['returned_by'],
                ],
            ];
            $statusOrder  = ['pending' => 0, 'on_leave' => 1, 'returned' => 2, 'cancelled' => 99];
            $currentOrder = $statusOrder[$status] ?? 0;
            $lastIdx      = count($steps) - 1;
            ?>
            <div style="display:flex;flex-direction:column;gap:0">
                <?php foreach ($steps as $idx => $step):
                    $stepStatus = $step['status'];
                    $stepLabel  = $step['label'];
                    $stepTime   = $step['time'];
                    $stepBy     = $step['by'];
                    $stepOrder  = $statusOrder[$stepStatus] ?? 0;
                    $isDone    = $currentOrder >= $stepOrder && $status !== 'cancelled';
                    $isCurrent = $currentOrder === $stepOrder && $status !== 'cancelled';
                    $dotColor  = $isDone ? '#38a169' : '#cbd5e0';
                    $lineColor = $isDone ? '#9ae6b4' : '#e2e8f0';
                ?>
                <div style="display:flex;gap:12px;align-items:flex-start">
                    <div style="display:flex;flex-direction:column;align-items:center;flex-shrink:0">
                        <div style="width:14px;height:14px;border-radius:50%;background:<?= $dotColor ?>;margin-top:2px;display:flex;align-items:center;justify-content:center">
                            <?php if ($isDone): ?><span style="color:#fff;font-size:8px;line-height:1">&#10003;</span><?php endif; ?>
                        </div>
                        <?php if ($idx < $lastIdx): ?>
                        <div style="width:2px;height:28px;background:<?= $lineColor ?>"></div>
                        <?php endif; ?>
                    </div>
                    <div style="padding-bottom:8px">
                        <div style="font-size:0.86rem;font-weight:<?= $isCurrent ? '700' : '500' ?>;color:<?= $isDone ? '#2d3748' : '#a0aec0' ?>">
                            <?= htmlspecialchars($stepLabel) ?>
                            <?php if ($isDone && $stepBy): ?>
                            <span style="font-weight:400;color:#718096"> by <?= htmlspecialchars($stepBy) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($isDone && $stepTime): ?>
                        <div style="font-size:0.76rem;color:#a0aec0">
                            <?= htmlspecialchars(substr((string)$stepTime, 0, 16)) ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>

                <?php if ($status === 'cancelled'): ?>
                <div style="display:flex;gap:12px;align-items:flex-start">
                    <div style="width:14px;height:14px;border-radius:50%;background:#e53e3e;margin-top:2px;flex-shrink:0;display:flex;align-items:center;justify-content:center">
                        <span style="color:#fff;font-size:8px">&#10005;</span>
                    </div>
                    <div>
                        <div style="font-size:0.86rem;font-weight:700;color:#c53030">Cancelled</div>
                        <div style="font-size:0.76rem;color:#a0aec0"><?= htmlspecialchars(substr((string)$row['updated_at'], 0, 16)) ?></div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- IT Action Checklist -->
<?php
$itCheckLabel = [
    'suspend' => 'Access Suspension Checklist',
    'restore' => 'Access Restoration Checklist',
];
$itActionOptions = [
    'suspend' => [
        'access_suspended' => '&#128274; Access Suspended',
        'no_access_needed' => '&#8212; No Account / Already Removed',
        'other'            => '&#8505; Other',
    ],
    'restore' => [
        'access_restored'  => '&#128275; Access Unsuspended',
        'no_access_needed' => '&#8212; No Action Needed',
        'other'            => '&#8505; Other',
    ],
];
$loggedLabel = [
    'access_suspended' => 'Access Suspended',
    'access_restored'  => 'Access Unsuspended',
    'no_access_needed' => 'No Action Needed',
    'other'            => 'Other',
];

$showChecklist = $itPhase !== null && $row['access_action'] !== 'none';
$doneCount     = count(array_filter($systemProgress, fn($s) => $s['is_complete']));
$totalCount    = count($systemProgress);
$pendingCount  = $totalCount - $doneCount;
$allDone       = $totalCount > 0 && $doneCount === $totalCount;
?>
<?php if ($showChecklist): ?>
<div style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:18px;margin-bottom:16px">

    <!-- Header -->
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;flex-wrap:wrap;gap:8px">
        <div style="font-size:0.74rem;font-weight:700;color:#4a5568;text-transform:uppercase;letter-spacing:.6px">
            IT &#9657; <?= htmlspecialchars($itCheckLabel[$itPhase] ?? 'IT Checklist') ?>
        </div>
        <div style="display:flex;align-items:center;gap:16px">
            <?php if (!$checklistClosed && $pendingCount > 0): ?>
            <a href="#" id="loa-select-all-link" onclick="loaSelectAll();return false"
               style="font-size:0.8rem;color:#3182ce;text-decoration:none">Select all pending</a>
            <?php endif; ?>
            <div style="font-size:0.82rem;color:#718096">
                <?= $doneCount ?> / <?= $totalCount ?> systems actioned
                <?php if ($allDone): ?>
                <span style="color:#38a169;font-weight:700"> &#10003; All Complete</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if (empty($systemProgress)): ?>
    <div style="color:#aaa;font-size:0.88rem;font-style:italic;padding:8px 0">
        No system mappings on file for this employee — nothing to action.
    </div>
    <?php else: ?>

    <!-- System rows -->
    <?php foreach ($systemProgress as $sys): ?>
    <div style="border:1px solid <?= $sys['is_complete'] ? '#9ae6b4' : '#e2e8f0' ?>;border-radius:6px;margin-bottom:10px;overflow:hidden">
        <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 14px;background:<?= $sys['is_complete'] ? '#f0fff4' : '#f7fafc' ?>;gap:12px;flex-wrap:wrap">
            <div style="display:flex;align-items:center;gap:10px">
                <?php if (!$sys['is_complete'] && !$checklistClosed): ?>
                <input type="checkbox"
                       class="loa-sys-cb"
                       value="<?= (int)$sys['system_id'] ?>"
                       data-name="<?= htmlspecialchars($sys['system_name'], ENT_QUOTES) ?>"
                       onchange="loaCbChange()"
                       style="width:16px;height:16px;cursor:pointer;flex-shrink:0;accent-color:#1a3c6e">
                <?php else: ?>
                <span style="width:20px;height:20px;border-radius:50%;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;font-size:10px;color:#fff;background:<?= $sys['is_complete'] ? '#38a169' : '#cbd5e0' ?>">
                    <?= $sys['is_complete'] ? '&#10003;' : '' ?>
                </span>
                <?php endif; ?>
                <div>
                    <div style="font-weight:600;font-size:0.9rem;color:#2d3748"><?= htmlspecialchars($sys['system_name']) ?></div>
                    <?php if ($sys['is_complete']): ?>
                    <div style="font-size:0.77rem;color:#718096;margin-top:2px">
                        <?= htmlspecialchars($loggedLabel[$sys['logged_action']] ?? $sys['logged_action']) ?>
                        &bull; by <?= htmlspecialchars($sys['logged_actor'] ?? '') ?>
                        &bull; <?= htmlspecialchars(substr((string)$sys['logged_at'], 0, 16)) ?>
                        <?php if (trim($sys['logged_notes'] ?? '') !== ''): ?>
                        &mdash; <em><?= htmlspecialchars($sys['logged_notes']) ?></em>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!$sys['is_complete'] && !$checklistClosed): ?>
            <button type="button" id="loa-btn-<?= (int)$sys['system_id'] ?>"
                    onclick="loaOpenSingle(<?= (int)$sys['system_id'] ?>, this)"
                    class="btn btn-secondary" style="font-size:0.78rem;padding:4px 12px;white-space:nowrap">
                Log Action
            </button>
            <?php endif; ?>
        </div>
        <?php if (!$sys['is_complete'] && !$checklistClosed): ?>
        <div id="loa-sf-<?= (int)$sys['system_id'] ?>" style="display:none;padding:12px 14px;border-top:1px solid #e2e8f0;background:#fff">
            <form method="POST" action="/m/leave-management/log-system-action"
                  style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
                <input type="hidden" name="csrf_token"  value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
                <input type="hidden" name="loa_id"      value="<?= (int)$row['id'] ?>">
                <input type="hidden" name="system_id"   value="<?= (int)$sys['system_id'] ?>">
                <input type="hidden" name="system_name" value="<?= htmlspecialchars($sys['system_name'], ENT_QUOTES) ?>">
                <input type="hidden" name="phase"       value="<?= htmlspecialchars($itPhase, ENT_QUOTES) ?>">
                <div class="form-group" style="margin-bottom:0;flex:0 0 auto">
                    <label style="font-size:0.78rem;font-weight:600;display:block;margin-bottom:4px">Action Taken</label>
                    <select name="action" style="font-size:0.85rem;padding:5px 8px">
                        <?php foreach ($itActionOptions[$itPhase] as $val => $lbl): ?>
                        <option value="<?= $val ?>"><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom:0;flex:1;min-width:160px">
                    <label style="font-size:0.78rem;font-weight:600;display:block;margin-bottom:4px">
                        Notes <span style="font-weight:400;color:#a0aec0">(optional)</span>
                    </label>
                    <input type="text" name="notes" placeholder="e.g. Disabled in AD, ticket #1234&hellip;"
                           style="font-size:0.85rem;padding:5px 8px">
                </div>
                <button type="submit" class="btn btn-transfer"
                        style="font-size:0.82rem;padding:5px 14px;white-space:nowrap">Save</button>
            </form>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>

    <!-- Bulk action bar — visible when ≥1 checkboxes checked -->
    <?php if (!$checklistClosed && $pendingCount > 0): ?>
    <div id="loa-bulk-bar" style="display:none;margin-top:6px;border:2px solid #1a3c6e;border-radius:8px;overflow:hidden">
        <div style="background:#1a3c6e;color:#fff;padding:7px 14px;font-size:0.8rem;font-weight:700;display:flex;align-items:center;gap:10px">
            &#9776; Bulk Action &mdash; <span id="loa-bulk-count"></span>
        </div>
        <div style="padding:12px 14px;background:#f7fafc">
            <form method="POST" action="/m/leave-management/bulk-log-system-action"
                  style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
                <input type="hidden" name="loa_id"     value="<?= (int)$row['id'] ?>">
                <input type="hidden" name="phase"      value="<?= htmlspecialchars($itPhase, ENT_QUOTES) ?>">
                <div id="loa-bulk-inputs"></div>
                <div class="form-group" style="margin-bottom:0;flex:0 0 auto">
                    <label style="font-size:0.78rem;font-weight:600;display:block;margin-bottom:4px">Action Taken</label>
                    <select name="action" style="font-size:0.85rem;padding:5px 8px">
                        <?php foreach ($itActionOptions[$itPhase] as $val => $lbl): ?>
                        <option value="<?= $val ?>"><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom:0;flex:1;min-width:180px">
                    <label style="font-size:0.78rem;font-weight:600;display:block;margin-bottom:4px">
                        Notes <span style="font-weight:400;color:#a0aec0">(optional — applied to all)</span>
                    </label>
                    <input type="text" name="notes" placeholder="e.g. All suspended in AD&hellip;"
                           style="font-size:0.85rem;padding:5px 8px">
                </div>
                <button type="submit" class="btn btn-transfer"
                        style="font-size:0.82rem;padding:5px 16px;white-space:nowrap;font-weight:700">
                    Apply to Selected
                </button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php endif; /* systemProgress not empty */ ?>
</div>

<script>
function loaCbChange() {
    var checked = document.querySelectorAll('.loa-sys-cb:checked');
    var all     = document.querySelectorAll('.loa-sys-cb');
    var bar     = document.getElementById('loa-bulk-bar');
    var countEl = document.getElementById('loa-bulk-count');
    var inputs  = document.getElementById('loa-bulk-inputs');
    var link    = document.getElementById('loa-select-all-link');

    if (bar) bar.style.display = checked.length > 0 ? 'block' : 'none';
    if (countEl) countEl.textContent = checked.length + ' system' + (checked.length !== 1 ? 's' : '') + ' selected';

    if (inputs) {
        inputs.innerHTML = '';
        checked.forEach(function(cb) {
            var i = document.createElement('input');
            i.type = 'hidden'; i.name = 'system_ids[]'; i.value = cb.value;
            inputs.appendChild(i);
            var n = document.createElement('input');
            n.type = 'hidden'; n.name = 'system_names[]'; n.value = cb.dataset.name;
            inputs.appendChild(n);
        });
    }

    if (link) link.textContent = (checked.length === all.length && all.length > 0) ? 'Deselect all' : 'Select all pending';
}

function loaSelectAll() {
    var all     = document.querySelectorAll('.loa-sys-cb');
    var checked = document.querySelectorAll('.loa-sys-cb:checked');
    var select  = checked.length < all.length;
    all.forEach(function(cb) { cb.checked = select; });
    loaCbChange();
}

function loaOpenSingle(sysId, btn) {
    var f = document.getElementById('loa-sf-' + sysId);
    if (f) { f.style.display = 'block'; btn.style.display = 'none'; }
}
</script>
<?php endif; ?>

<!-- Notes -->
<?php if (trim($row['notes'] ?? '') !== ''): ?>
<div style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:18px">
    <div style="font-size:0.74rem;font-weight:700;color:#4a5568;text-transform:uppercase;letter-spacing:.6px;margin-bottom:10px">
        Notes
    </div>
    <div style="font-size:0.9rem;color:#4a5568;white-space:pre-wrap;line-height:1.6">
        <?= htmlspecialchars($row['notes']) ?>
    </div>
</div>
<?php endif; ?>

<!-- Governance reminder for completed events -->
<?php if ($status === 'returned' && $row['access_action'] !== 'none'): ?>
<div style="background:#f0fff4;border:1px solid #9ae6b4;border-left:4px solid #38a169;border-radius:8px;padding:12px 18px;margin-top:16px">
    <strong style="color:#276749">&#10003; Governance complete.</strong>
    <span style="color:#276749;font-size:0.9rem">
        This event is closed. Access was <?= $row['access_action'] === 'suspend' ? 'suspended and should have been restored' : 'revoked — re-provision if required' ?>.
        The full audit trail is in the <a href="/hr/audit-log" style="color:#276749">Audit Log</a>.
    </span>
</div>
<?php endif; ?>

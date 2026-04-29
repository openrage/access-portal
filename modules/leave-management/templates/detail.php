<?php
$statusLabel = [
    'pending'  => 'Pending Approval',
    'approved' => 'Approved',
    'on_leave' => 'On Leave',
    'returned' => 'Returned',
    'cancelled' => 'Cancelled',
];
$statusBadge = [
    'pending'  => 'badge-warning',
    'approved' => 'badge-info',
    'on_leave' => 'badge-orange',
    'returned' => 'badge-success',
    'cancelled' => 'badge-secondary',
];
$statusBg = [
    'pending'  => ['#fffaf0', '#f6e05e', '#744210'],
    'approved' => ['#ebf8ff', '#90cdf4', '#2b6cb0'],
    'on_leave' => ['#fff5eb', '#fbd38d', '#c05621'],
    'returned' => ['#f0fff4', '#9ae6b4', '#276749'],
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

$status     = $row['status'];
$canApprove = $status === 'pending';
$canStart   = $status === 'approved';
$canReturn  = $status === 'on_leave';
$canCancel  = in_array($status, ['pending', 'approved'], true);
$isClosed   = in_array($status, ['returned', 'cancelled'], true);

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
        <?php if ($canApprove): ?>
        <form method="POST" action="/m/leave-management/approve" style="display:inline">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
            <button type="submit" class="btn btn-transfer"
                    onclick="return confirm('Approve this LOA and confirm access will be suspended on the leave start date?')">
                &#10003; Approve LOA
            </button>
        </form>
        <?php endif; ?>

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
                <?php if ($row['approved_by']): ?>
                <tr>
                    <td style="color:#718096;padding:4px 0">Approved By</td>
                    <td><?= htmlspecialchars($row['approved_by']) ?></td>
                </tr>
                <tr>
                    <td style="color:#718096;padding:4px 0">Approved</td>
                    <td><?= htmlspecialchars(substr((string)$row['approved_at'], 0, 16)) ?></td>
                </tr>
                <?php endif; ?>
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

    <!-- Right: Access Impact -->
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

        <!-- Status timeline -->
        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:18px">
            <div style="font-size:0.74rem;font-weight:700;color:#4a5568;text-transform:uppercase;letter-spacing:.6px;margin-bottom:14px">
                Governance Timeline
            </div>
            <div style="display:flex;flex-direction:column;gap:0">
                <?php
                $steps = [
                    ['pending',   'Submitted',       $row['created_at']],
                    ['approved',  'Approved',         $row['approved_at']],
                    ['on_leave',  'Leave Started',    null],
                    ['returned',  'Employee Returned',$row['returned_at']],
                ];
                $statusOrder = ['pending' => 0, 'approved' => 1, 'on_leave' => 2, 'returned' => 3, 'cancelled' => 99];
                $currentOrder = $statusOrder[$status] ?? 0;

                foreach ($steps as [$stepStatus, $stepLabel, $stepTime]):
                    $stepOrder = $statusOrder[$stepStatus] ?? 0;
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
                        <?php if ($stepStatus !== 'returned'): ?>
                        <div style="width:2px;height:28px;background:<?= $lineColor ?>"></div>
                        <?php endif; ?>
                    </div>
                    <div style="padding-bottom:8px">
                        <div style="font-size:0.86rem;font-weight:<?= $isCurrent ? '700' : '500' ?>;color:<?= $isDone ? '#2d3748' : '#a0aec0' ?>">
                            <?= htmlspecialchars($stepLabel) ?>
                        </div>
                        <?php if ($stepTime): ?>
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

<!-- Governance reminder for active events -->
<?php if ($status === 'returned' && $row['access_action'] !== 'none'): ?>
<div style="background:#f0fff4;border:1px solid #9ae6b4;border-left:4px solid #38a169;border-radius:8px;padding:12px 18px;margin-top:16px">
    <strong style="color:#276749">&#10003; Governance complete.</strong>
    <span style="color:#276749;font-size:0.9rem">
        This event is closed. Access was <?= $row['access_action'] === 'suspend' ? 'suspended and should have been restored' : 'revoked — re-provision if required' ?>.
        The full audit trail is in the <a href="/hr/audit-log" style="color:#276749">Audit Log</a>.
    </span>
</div>
<?php endif; ?>

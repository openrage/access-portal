<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
$tabs = [
    'out_of_compliance' => ['Out of Compliance', (int)$summary['out_of_compliance'], 'badge-danger'],
    'never_started'     => ['Never Started',      (int)$summary['never_started'],     'badge-orange'],
    'pending'           => ['Pending Requests',   (int)$summary['pending_requests'],  'badge-warning'],
    'no_job_codes'      => ['No Job Codes',       (int)$summary['no_job_codes'],      'badge-warning'],
    'no_prox_card'      => ['No Prox Card',       (int)$summary['no_prox_card'],      'badge-orange'],
    'no_department'     => ['No Department',      (int)$summary['no_department'],     'badge-secondary'],
];
$typeMap = [
    'new_hire'    => ['badge-success', 'New Hire'],
    'rehire'      => ['badge-info',    'Rehire'],
    'transfer'    => ['badge-orange',  'Transfer'],
    'termination' => ['badge-danger',  'Termination'],
];
$statusMap = [
    'submitted'         => ['#718096', 'Submitted'],
    'in_progress'       => ['#d69e2e', 'In Progress'],
    'completed'         => ['#38a169', 'Completed'],
    'cancelled'         => ['#a0aec0', 'Cancelled'],
    'never_started'     => ['#dd6b20', 'Never Started'],
    'out_of_compliance' => ['#e53e3e', 'Out of Compliance'],
];
?>

<div style="display:flex;align-items:center;gap:12px;margin-bottom:8px">
    <a href="/reports" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; Reports</a>
</div>
<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <div>
        <h2 style="margin:0">HR Compliance Report</h2>
        <p style="margin:4px 0 0;color:#888;font-size:0.88rem">
            Active employees with missing data or pending actions
        </p>
    </div>
    <a href="/reports/hr-compliance/export?tab=<?= htmlspecialchars($tab) ?>"
       class="btn btn-export">Export CSV</a>
</div>

<!-- ── Summary Banner ─────────────────────────────────────── -->
<?php if ((int)$summary['out_of_compliance'] > 0): ?>
<div style="background:#fff5f5;border:1px solid #fed7d7;border-left:5px solid #e53e3e;border-radius:8px;padding:12px 18px;margin-bottom:12px;display:flex;align-items:center;gap:10px">
    <span style="font-size:1.3rem">&#9888;</span>
    <div>
        <strong style="color:#c53030"><?= (int)$summary['out_of_compliance'] ?> request<?= (int)$summary['out_of_compliance'] !== 1 ? 's' : '' ?> out of compliance</strong>
        <span style="font-size:0.88rem;color:#742a2a;margin-left:8px">— IT access deadline has passed. Immediate action required.</span>
        <a href="/reports/hr-compliance?tab=out_of_compliance" style="margin-left:10px;font-size:0.85rem;color:#c53030;font-weight:600">View &#8594;</a>
    </div>
</div>
<?php endif; ?>
<?php if ((int)$summary['total_issues'] > 0 && (int)$summary['out_of_compliance'] === 0): ?>
<div style="background:#fffff0;border:1px solid #f6e05e;border-radius:8px;padding:12px 18px;margin-bottom:12px;display:flex;align-items:center;gap:10px">
    <span style="font-size:1.3rem">&#9888;</span>
    <div>
        <strong style="color:#975a16"><?= (int)$summary['total_issues'] ?> data quality issue<?= (int)$summary['total_issues'] !== 1 ? 's' : '' ?> detected</strong>
        <span style="font-size:0.88rem;color:#7b6616;margin-left:8px">across active employees.</span>
    </div>
</div>
<?php elseif ((int)$summary['total_issues'] === 0): ?>
<div style="background:#f0fff4;border:1px solid #9ae6b4;border-radius:8px;padding:12px 18px;margin-bottom:12px">
    <strong style="color:#276749">&#10003; No compliance issues — all active employees have complete records.</strong>
</div>
<?php endif; ?>

<!-- ── Tab Navigation ─────────────────────────────────────── -->
<div style="display:flex;gap:4px;margin-bottom:20px;flex-wrap:wrap">
    <?php foreach ($tabs as $tabKey => [$tabLabel, $tabCount, $tabBadge]): ?>
    <a href="/reports/hr-compliance?tab=<?= $tabKey ?>"
       style="display:inline-flex;align-items:center;gap:8px;padding:8px 16px;border-radius:8px;font-size:0.88rem;text-decoration:none;
              border:1px solid <?= $tab === $tabKey ? '#2b6cb0' : '#e2e8f0' ?>;
              background:<?= $tab === $tabKey ? '#ebf4ff' : '#fff' ?>;
              color:<?= $tab === $tabKey ? '#2b6cb0' : '#4a5568' ?>;
              font-weight:<?= $tab === $tabKey ? '600' : '400' ?>">
        <?= $tabLabel ?>
        <?php if ($tabCount > 0): ?>
        <span class="badge <?= $tabBadge ?>" style="font-size:0.72rem"><?= $tabCount ?></span>
        <?php else: ?>
        <span style="font-size:0.72rem;color:#a0aec0">0</span>
        <?php endif; ?>
    </a>
    <?php endforeach; ?>
</div>

<!-- =========================================================
     TAB: Out of Compliance
     ======================================================= -->
<?php if ($tab === 'out_of_compliance'): ?>
<?php if (!empty($outOfCompliance)): ?>
<p style="font-size:0.88rem;color:#c53030;font-weight:600;margin-bottom:12px">
    &#9888; These requests have passed their IT action deadline and are out of compliance.
    Open each request to log remediation actions.
</p>
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th style="width:60px">ID</th>
                <th style="width:110px">Type</th>
                <th>Employee</th>
                <th style="width:90px">Badge</th>
                <th style="width:120px">Effective Date</th>
                <th style="width:145px">IT Deadline</th>
                <th style="width:110px;text-align:right">Hours Overdue</th>
                <th style="width:100px">Submitted By</th>
                <th style="width:80px"></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($outOfCompliance as $r):
                [$badgeCls, $badgeLbl] = $typeMap[$r['request_type']] ?? ['badge-secondary', $r['request_type']];
                $hoursOver = round((float)$r['hours_overdue'], 1);
            ?>
            <tr style="background:#fff5f5">
                <td style="font-size:0.82rem;color:#888">#<?= (int)$r['request_id'] ?></td>
                <td><span class="badge <?= $badgeCls ?>" style="font-size:0.72rem"><?= $badgeLbl ?></span></td>
                <td style="font-weight:600;color:#c53030"><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></td>
                <td style="font-size:0.85rem"><?= htmlspecialchars($r['badge_number'] ?? '—') ?></td>
                <td style="font-size:0.85rem"><?= htmlspecialchars($r['start_or_effective_date'] ?? '—') ?></td>
                <td style="font-size:0.82rem;color:#e53e3e;font-weight:600"><?= htmlspecialchars(substr((string)($r['it_action_due_at'] ?? ''), 0, 16)) ?></td>
                <td style="text-align:right;font-weight:700;color:#c53030">+<?= $hoursOver ?>h</td>
                <td style="font-size:0.78rem;color:#888"><?= htmlspecialchars($r['submitted_by']) ?></td>
                <td>
                    <a href="/hr/request?id=<?= (int)$r['request_id'] ?>" class="btn btn-terminate" style="font-size:0.75rem;padding:3px 9px">
                        Remediate
                    </a>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
<div style="text-align:center;padding:50px;color:#999">
    <div style="font-size:2rem;margin-bottom:10px">&#10003;</div>
    No out-of-compliance requests — all IT deadlines have been met.
</div>
<?php endif; ?>

<!-- =========================================================
     TAB: Never Started
     ======================================================= -->
<?php elseif ($tab === 'never_started'): ?>
<?php if (!empty($neverStarted)): ?>
<p style="font-size:0.88rem;color:#dd6b20;font-weight:600;margin-bottom:12px">
    These New Hire requests were marked Never Started. IT must revoke any provisioned access
    before the deadline shown.
</p>
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th style="width:60px">ID</th>
                <th>Employee</th>
                <th style="width:90px">Badge</th>
                <th style="width:120px">Start Date</th>
                <th style="width:145px">IT Deadline</th>
                <th style="width:110px;text-align:right">Hours Left</th>
                <th style="width:100px">Submitted By</th>
                <th style="width:80px"></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($neverStarted as $r):
                $hoursLeft = round((float)$r['hours_remaining'], 1);
                $urgent    = $hoursLeft < 8;
                $overdue   = $hoursLeft < 0;
            ?>
            <tr style="background:<?= $overdue ? '#fff5f5' : ($urgent ? '#fffaf0' : '') ?>">
                <td style="font-size:0.82rem;color:#888">#<?= (int)$r['request_id'] ?></td>
                <td style="font-weight:600;color:#dd6b20"><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></td>
                <td style="font-size:0.85rem"><?= htmlspecialchars($r['badge_number'] ?? '—') ?></td>
                <td style="font-size:0.85rem"><?= htmlspecialchars($r['start_or_effective_date'] ?? '—') ?></td>
                <td style="font-size:0.82rem;font-weight:600;color:<?= $overdue ? '#e53e3e' : '#dd6b20' ?>"><?= htmlspecialchars(substr((string)($r['it_action_due_at'] ?? ''), 0, 16)) ?></td>
                <td style="text-align:right;font-weight:700;color:<?= $overdue ? '#c53030' : ($urgent ? '#c05621' : '#718096') ?>">
                    <?= $overdue ? '+' . abs($hoursLeft) . 'h over' : $hoursLeft . 'h' ?>
                </td>
                <td style="font-size:0.78rem;color:#888"><?= htmlspecialchars($r['submitted_by']) ?></td>
                <td>
                    <a href="/hr/request?id=<?= (int)$r['request_id'] ?>" class="btn btn-secondary" style="font-size:0.75rem;padding:3px 9px">
                        View
                    </a>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
<div style="text-align:center;padding:50px;color:#999">
    <div style="font-size:2rem;margin-bottom:10px">&#10003;</div>
    No never-started requests pending access revocation.
</div>
<?php endif; ?>

<!-- =========================================================
     TAB: No Job Codes
     ======================================================= -->
<?php elseif ($tab === 'no_job_codes'): ?>
<?php if (!empty($noJobCodes)): ?>
<p style="font-size:0.88rem;color:#718096;margin-bottom:12px">
    These active employees have no current job code assignment. They may be missing their access configuration.
</p>
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>Name</th>
                <th style="width:100px">Badge</th>
                <th>Department</th>
                <th style="width:140px">Added to System</th>
                <th style="width:120px">Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($noJobCodes as $p): ?>
            <tr style="background:#fffff0">
                <td style="font-weight:500"><?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name']) ?></td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($p['badge_number']) ?></td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($p['department_name'] ?? '—') ?></td>
                <td style="font-size:0.82rem;color:#888"><?= htmlspecialchars(substr((string)$p['created_at'], 0, 10)) ?></td>
                <td>
                    <a href="/people/edit?id=<?= $p['person_id'] ?>" class="btn btn-secondary" style="font-size:0.78rem;padding:4px 10px">Edit Person</a>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
<div style="text-align:center;padding:50px;color:#999">
    <div style="font-size:2rem;margin-bottom:10px">&#10003;</div>
    All active employees have job codes assigned.
</div>
<?php endif; ?>

<!-- =========================================================
     TAB: No Prox Card
     ======================================================= -->
<?php elseif ($tab === 'no_prox_card'): ?>
<?php if (!empty($noProxCard)): ?>
<p style="font-size:0.88rem;color:#718096;margin-bottom:12px">
    These active employees have no prox card number recorded. Physical access credentials may be missing.
</p>
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>Name</th>
                <th style="width:100px">Badge</th>
                <th>Department</th>
                <th style="width:140px">Added to System</th>
                <th style="width:120px">Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($noProxCard as $p): ?>
            <tr style="background:#fff5f0">
                <td style="font-weight:500"><?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name']) ?></td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($p['badge_number']) ?></td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($p['department_name'] ?? '—') ?></td>
                <td style="font-size:0.82rem;color:#888"><?= htmlspecialchars(substr((string)$p['created_at'], 0, 10)) ?></td>
                <td>
                    <a href="/people/edit?id=<?= $p['person_id'] ?>" class="btn btn-secondary" style="font-size:0.78rem;padding:4px 10px">Edit Person</a>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
<div style="text-align:center;padding:50px;color:#999">
    <div style="font-size:2rem;margin-bottom:10px">&#10003;</div>
    All active employees have prox cards recorded.
</div>
<?php endif; ?>

<!-- =========================================================
     TAB: No Department
     ======================================================= -->
<?php elseif ($tab === 'no_department'): ?>
<?php if (!empty($noDepartment)): ?>
<p style="font-size:0.88rem;color:#718096;margin-bottom:12px">
    These active employees have no department assigned. Department compliance reporting and access matrix coverage will be incomplete.
</p>
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>Name</th>
                <th style="width:100px">Badge</th>
                <th style="width:140px">Added to System</th>
                <th style="width:120px">Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($noDepartment as $p): ?>
            <tr style="background:#f7fafc">
                <td style="font-weight:500"><?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name']) ?></td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($p['badge_number']) ?></td>
                <td style="font-size:0.82rem;color:#888"><?= htmlspecialchars(substr((string)$p['created_at'], 0, 10)) ?></td>
                <td>
                    <a href="/people/edit?id=<?= $p['person_id'] ?>" class="btn btn-secondary" style="font-size:0.78rem;padding:4px 10px">Edit Person</a>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
<div style="text-align:center;padding:50px;color:#999">
    <div style="font-size:2rem;margin-bottom:10px">&#10003;</div>
    All active employees have a department assigned.
</div>
<?php endif; ?>

<!-- =========================================================
     TAB: Pending Requests
     ======================================================= -->
<?php elseif ($tab === 'pending'): ?>
<?php if (!empty($pendingRequests)): ?>
<p style="font-size:0.88rem;color:#718096;margin-bottom:12px">
    Requests in <strong>submitted</strong> or <strong>in_progress</strong> status that have not been completed or cancelled.
</p>
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th style="width:110px">Type</th>
                <th>Employee</th>
                <th style="width:90px">Badge</th>
                <th>Department</th>
                <th style="width:110px">Status</th>
                <th style="width:120px">Effective Date</th>
                <th style="width:90px;text-align:right">Days Open</th>
                <th style="width:110px">Submitted By</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($pendingRequests as $r):
                [$badgeCls, $badgeLbl] = $typeMap[$r['request_type']] ?? ['badge-secondary', $r['request_type']];
                [$statusColor, $statusLbl] = $statusMap[$r['status']] ?? ['#aaa', $r['status']];
                $daysOpen = (int)$r['days_open'];
            ?>
            <tr style="<?= $daysOpen > 14 ? 'background:#fff5f5' : ($daysOpen > 7 ? 'background:#fffff0' : '') ?>">
                <td><span class="badge <?= $badgeCls ?>" style="font-size:0.72rem"><?= $badgeLbl ?></span></td>
                <td style="font-weight:500"><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($r['badge_number'] ?? '—') ?></td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($r['department'] ?? '—') ?></td>
                <td><span style="font-size:0.78rem;color:<?= $statusColor ?>;font-weight:500"><?= $statusLbl ?></span></td>
                <td style="font-size:0.85rem"><?= htmlspecialchars($r['start_or_effective_date'] ?? '—') ?></td>
                <td style="text-align:right">
                    <span style="font-weight:600;color:<?= $daysOpen > 14 ? '#c53030' : ($daysOpen > 7 ? '#d69e2e' : '#555') ?>"><?= $daysOpen ?>d</span>
                </td>
                <td style="font-size:0.82rem;color:#888"><?= htmlspecialchars($r['submitted_by']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
<div style="text-align:center;padding:50px;color:#999">
    <div style="font-size:2rem;margin-bottom:10px">&#10003;</div>
    No pending requests — the queue is clear.
</div>
<?php endif; ?>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

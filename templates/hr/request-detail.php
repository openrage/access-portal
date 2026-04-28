<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
$req    = $request;
$type   = (string)$req['request_type'];
$status = (string)$req['status'];

$typeLabels = [
    'new_hire'    => 'New Hire',
    'transfer'    => 'Transfer',
    'termination' => 'Termination',
    'rehire'      => 'Rehire',
];
$typeBadgeColor = [
    'new_hire'    => '#38a169',
    'transfer'    => '#3182ce',
    'termination' => '#e53e3e',
    'rehire'      => '#805ad5',
];
$statusMeta = [
    'submitted'         => ['#718096', '#edf2f7', 'Submitted'],
    'in_progress'       => ['#d69e2e', '#fffff0', 'In Progress'],
    'completed'         => ['#38a169', '#f0fff4', 'Completed'],
    'cancelled'         => ['#a0aec0', '#f7fafc', 'Cancelled'],
    'never_started'     => ['#dd6b20', '#fffaf0', 'Never Started'],
    'out_of_compliance' => ['#e53e3e', '#fff5f5', 'Out of Compliance'],
];
[$sColor, $sBg, $sLabel] = $statusMeta[$status] ?? ['#718096', '#edf2f7', ucwords(str_replace('_', ' ', $status))];

$isTermination  = ($type === 'termination');
$isNeverStarted = ($status === 'never_started');
$isOoc          = ($status === 'out_of_compliance');
$isNewHire      = ($type === 'new_hire');
$isTransfer     = ($type === 'transfer');
$isDone         = in_array($status, ['completed', 'cancelled'], true);

$effectiveDate  = (string)($req['start_or_effective_date'] ?? '');
$dueAt          = (string)($req['it_action_due_at'] ?? '');
$flaggedAt      = (string)($req['compliance_flagged_at'] ?? '');
$completedAt    = (string)($req['it_completed_at'] ?? '');
$nsWindow       = (int)($complianceCfg['never_started_window_hours'] ?? 72);

$now       = new DateTimeImmutable();
$hoursLeft = null;
$hoursOver = null;
if ($dueAt !== '') {
    $due  = new DateTimeImmutable($dueAt);
    $diff = $now->getTimestamp() - $due->getTimestamp();
    if ($diff > 0) {
        $hoursOver = round($diff / 3600, 1);
    } else {
        $hoursLeft = round(-$diff / 3600, 1);
    }
}

// System action display helpers
$actionMeta = [
    'access_added'     => ['#38a169', '&#10003;', 'Access Added'],
    'access_removed'   => ['#e53e3e', '&#128274;', 'Access Removed'],
    'no_access_needed' => ['#718096', '&#8212;', 'No Access Needed'],
    'other'            => ['#805ad5', '&#8505;', 'Other'],
];

// Expected action labels for the checklist
$expectedLabel = [
    'access_added'   => ['#2b6cb0', '#ebf8ff', '&#8679; Grant Access'],
    'access_removed' => ['#c53030', '#fff5f5', '&#8681; Remove Access'],
];

// General event log type display
$eventMeta = [
    'note'               => ['#718096', '&#128221;', 'Note'],
    'access_granted'     => ['#38a169', '&#10003;',  'Access Granted'],
    'access_removed'     => ['#e53e3e', '&#128274;', 'Access Removed'],
    'access_revoked'     => ['#dd6b20', '&#128683;', 'Access Revoked'],
    'status_change'      => ['#3182ce', '&#8635;',   'Status Change'],
    'never_started'      => ['#dd6b20', '&#10006;',  'Never Started'],
    'compliance_flagged' => ['#e53e3e', '&#9888;',   'Compliance Flagged'],
    'system_note'        => ['#718096', '&#8505;',   'System Note'],
    'system_action'      => ['#3182ce', '&#9660;',   'System Action'],
];
?>

<!-- Breadcrumb -->
<div style="margin-bottom:12px">
    <a href="/hr/requests" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; HR Requests</a>
</div>

<!-- ── Header ────────────────────────────────────────────────── -->
<div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <div>
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px;flex-wrap:wrap">
            <span style="background:<?= $typeBadgeColor[$type] ?? '#718096' ?>;color:#fff;padding:4px 12px;border-radius:12px;font-size:0.78rem;font-weight:700;letter-spacing:.4px">
                <?= htmlspecialchars($typeLabels[$type] ?? ucwords($type)) ?>
            </span>
            <span style="background:<?= $sBg ?>;color:<?= $sColor ?>;border:1px solid <?= $sColor ?>44;padding:4px 12px;border-radius:12px;font-size:0.78rem;font-weight:700">
                <?= $sLabel ?>
            </span>
            <?php if ($totalSystems > 0 && !$isDone): ?>
            <span style="background:<?= $allSystemsDone ? '#f0fff4' : '#fffff0' ?>;color:<?= $allSystemsDone ? '#276749' : '#975a16' ?>;border:1px solid <?= $allSystemsDone ? '#9ae6b4' : '#f6e05e' ?>;padding:4px 12px;border-radius:12px;font-size:0.78rem;font-weight:600">
                <?= $doneSystems ?> / <?= $totalSystems ?> systems done
            </span>
            <?php endif; ?>
            <span style="color:#aaa;font-size:0.82rem">#<?= (int)$req['request_id'] ?></span>
        </div>
        <h2 style="margin:0 0 4px">
            <?= htmlspecialchars($req['first_name'] . ' ' . $req['last_name']) ?>
        </h2>
        <div style="color:#718096;font-size:0.88rem;display:flex;gap:12px;flex-wrap:wrap">
            <span>Badge: <strong><?= htmlspecialchars((string)($req['badge_number'] ?? '—')) ?></strong></span>
            <?php if (!empty($req['prox_card_number'])): ?>
            <span>Prox: <strong><?= htmlspecialchars((string)$req['prox_card_number']) ?></strong></span>
            <?php endif; ?>
            <span>By <strong><?= htmlspecialchars((string)$req['submitted_by']) ?></strong> on <?= htmlspecialchars(substr((string)$req['submitted_at'], 0, 16)) ?></span>
        </div>
    </div>
</div>

<!-- ── Compliance Banner ──────────────────────────────────────── -->
<?php if ($isOoc): ?>
<div style="background:#fff5f5;border:1px solid #fed7d7;border-left:5px solid #e53e3e;border-radius:6px;padding:14px 18px;margin-bottom:18px">
    <div style="font-weight:700;color:#c53030;font-size:1rem;margin-bottom:4px">&#9888; Out of Compliance</div>
    <div style="color:#742a2a;font-size:0.9rem">
        IT deadline was <strong><?= htmlspecialchars(substr($dueAt, 0, 16)) ?></strong>.
        <strong><?= $hoursOver ?>h overdue.</strong>
        Flagged <?= htmlspecialchars(substr($flaggedAt, 0, 16)) ?>.
    </div>
</div>
<?php elseif ($dueAt !== '' && !$isDone): ?>
    <?php if ($hoursLeft !== null && $hoursLeft <= 8): ?>
    <div style="background:#fffaf0;border:1px solid #fbd38d;border-left:5px solid #dd6b20;border-radius:6px;padding:12px 16px;margin-bottom:18px">
        <strong style="color:#c05621">&#9888; Deadline Approaching:</strong>
        <span style="color:#7b341e;font-size:0.9rem"> Must complete by <strong><?= htmlspecialchars(substr($dueAt, 0, 16)) ?></strong> — <?= $hoursLeft ?>h remaining.</span>
    </div>
    <?php else: ?>
    <div style="background:#ebf8ff;border:1px solid #bee3f8;border-left:5px solid #3182ce;border-radius:6px;padding:10px 16px;margin-bottom:18px">
        <span style="font-weight:600;color:#2b6cb0;font-size:0.9rem">
            &#9200; IT deadline: <strong><?= htmlspecialchars(substr($dueAt, 0, 16)) ?></strong>
            <?php if ($hoursLeft !== null): ?>(<?= $hoursLeft ?>h remaining)<?php endif; ?>
        </span>
    </div>
    <?php endif; ?>
<?php elseif ($isDone && $completedAt !== ''): ?>
<div style="background:#f0fff4;border:1px solid #9ae6b4;border-left:5px solid #38a169;border-radius:6px;padding:10px 16px;margin-bottom:18px">
    <strong style="color:#276749">&#10003; Completed <?= htmlspecialchars(substr($completedAt, 0, 16)) ?></strong>
</div>
<?php endif; ?>

<!-- ── Info Grid ─────────────────────────────────────────────── -->
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:10px;margin-bottom:20px">
    <div style="background:#f7fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 14px">
        <div style="font-size:0.7rem;color:#718096;font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin-bottom:3px">Effective Date</div>
        <div style="font-size:0.95rem;font-weight:700;color:#1a202c"><?= $effectiveDate !== '' ? htmlspecialchars($effectiveDate) : '—' ?></div>
    </div>
    <div style="background:#f7fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 14px">
        <div style="font-size:0.7rem;color:#718096;font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin-bottom:3px">Department</div>
        <div style="font-size:0.9rem;color:#2d3748"><?= htmlspecialchars((string)($req['department'] ?? '—')) ?></div>
    </div>
    <div style="background:#f7fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 14px">
        <div style="font-size:0.7rem;color:#718096;font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin-bottom:3px">Positions</div>
        <div style="font-size:0.85rem;color:#2d3748"><?= htmlspecialchars((string)($req['positions_display'] ?: '—')) ?></div>
    </div>
    <?php if ($dueAt !== ''): ?>
    <div style="background:<?= $isOoc ? '#fff5f5' : '#f7fafc' ?>;border:1px solid <?= $isOoc ? '#fed7d7' : '#e2e8f0' ?>;border-radius:8px;padding:10px 14px">
        <div style="font-size:0.7rem;color:<?= $isOoc ? '#c53030' : '#718096' ?>;font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin-bottom:3px">IT Deadline</div>
        <div style="font-size:0.9rem;font-weight:700;color:<?= $isOoc ? '#c53030' : '#2d3748' ?>"><?= htmlspecialchars(substr($dueAt, 0, 16)) ?></div>
    </div>
    <?php endif; ?>
</div>

<?php if (!empty($req['notes'])): ?>
<div style="background:#fffbeb;border:1px solid #f6e05e;border-radius:6px;padding:10px 14px;margin-bottom:20px;font-size:0.88rem;color:#5d4037">
    <strong>HR Notes:</strong> <?= nl2br(htmlspecialchars((string)$req['notes'])) ?>
</div>
<?php endif; ?>

<!-- ════════════════════════════════════════════════════════════
     SYSTEM ACCESS CHECKLIST
     ════════════════════════════════════════════════════════════ -->
<div style="margin-bottom:28px">
    <!-- Section header -->
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:12px">
        <div style="display:flex;align-items:center;gap:10px">
            <h3 style="margin:0;font-size:1rem;font-weight:700;color:#2d3748">Access Checklist</h3>
            <?php if ($totalSystems > 0): ?>
            <!-- Progress bar -->
            <div style="display:flex;align-items:center;gap:8px">
                <div style="width:120px;height:8px;background:#e2e8f0;border-radius:4px;overflow:hidden">
                    <div style="width:<?= $totalSystems > 0 ? round(($doneSystems/$totalSystems)*100) : 0 ?>%;height:100%;background:<?= $allSystemsDone ? '#38a169' : '#3182ce' ?>;border-radius:4px;transition:width .3s"></div>
                </div>
                <span style="font-size:0.78rem;color:#718096"><?= $doneSystems ?>/<?= $totalSystems ?></span>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($allSystemsDone && !$isDone): ?>
        <!-- All done → CTA to mark complete -->
        <form method="POST" action="/hr/request/status" style="display:inline">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="request_id" value="<?= (int)$req['request_id'] ?>">
            <input type="hidden" name="status" value="completed">
            <input type="hidden" name="notes" value="All <?= $totalSystems ?> systems addressed — marked complete.">
            <button type="submit" style="background:#38a169;color:#fff;border:none;padding:8px 16px;border-radius:6px;font-weight:700;cursor:pointer;font-size:0.85rem">
                &#10003; Mark Request Complete
            </button>
        </form>
        <?php elseif (!$isDone && !$allSystemsDone && $totalSystems > 0): ?>
        <span style="font-size:0.82rem;color:#dd6b20;font-weight:600">
            <?= $totalSystems - $doneSystems ?> system<?= ($totalSystems - $doneSystems) !== 1 ? 's' : '' ?> remaining
        </span>
        <?php endif; ?>
    </div>

    <?php if ($totalSystems === 0): ?>
    <!-- No systems in the access matrix for these positions -->
    <div style="background:#f7fafc;border:1px solid #e2e8f0;border-radius:8px;padding:20px;text-align:center;color:#a0aec0">
        <div style="font-size:1.4rem;margin-bottom:6px">&#128196;</div>
        <div style="font-size:0.9rem">No systems found in the Access Matrix for the position(s) on this request.</div>
        <div style="font-size:0.82rem;margin-top:4px">
            <a href="/admin/access-matrix" style="color:#3182ce">Configure the Access Matrix</a> to link systems to job codes.
        </div>
    </div>

    <?php else: ?>
    <div style="border:1px solid #e2e8f0;border-radius:8px;overflow:hidden">
        <table style="width:100%;border-collapse:collapse">
            <thead>
                <tr style="background:#f7fafc;border-bottom:1px solid #e2e8f0">
                    <th style="text-align:left;padding:8px 14px;font-size:0.72rem;color:#718096;font-weight:700;text-transform:uppercase;letter-spacing:.4px;width:200px">System</th>
                    <th style="text-align:left;padding:8px 14px;font-size:0.72rem;color:#718096;font-weight:700;text-transform:uppercase;letter-spacing:.4px;width:130px">Required Action</th>
                    <th style="text-align:left;padding:8px 14px;font-size:0.72rem;color:#718096;font-weight:700;text-transform:uppercase;letter-spacing:.4px">Status / Logged</th>
                    <?php if (!$isDone): ?>
                    <th style="text-align:right;padding:8px 14px;width:100px"></th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($systemProgress as $i => $sys):
                $isComplete    = (bool)$sys['is_complete'];
                $loggedAction  = (string)($sys['logged_action'] ?? '');
                $loggedActor   = (string)($sys['logged_actor'] ?? '');
                $loggedAt      = (string)($sys['logged_at'] ?? '');
                $loggedNotes   = (string)($sys['logged_notes'] ?? '');
                $expectedAct   = (string)$sys['expected_action'];

                [$eColor, $eBg, $eLabel] = $expectedLabel[$expectedAct]
                    ?? ['#718096', '#f7fafc', ucwords(str_replace('_', ' ', $expectedAct))];
                [$aColor, $aIcon, $aLabel] = $actionMeta[$loggedAction]
                    ?? ['#718096', '&#9679;', ucwords(str_replace('_', ' ', $loggedAction))];

                $rowBg = $isComplete
                    ? 'background:#f9fffe'
                    : (($i % 2 === 0) ? 'background:#fff' : 'background:#fafafa');
            ?>
            <tr style="<?= $rowBg ?>;border-bottom:1px solid #f0f4f8">
                <!-- System name -->
                <td style="padding:10px 14px">
                    <div style="font-weight:600;color:#2d3748;font-size:0.88rem"><?= htmlspecialchars($sys['system_name']) ?></div>
                    <?php if (!empty($sys['system_description'])): ?>
                    <div style="font-size:0.75rem;color:#a0aec0;margin-top:1px"><?= htmlspecialchars($sys['system_description']) ?></div>
                    <?php endif; ?>
                </td>

                <!-- Required action badge -->
                <td style="padding:10px 14px">
                    <span style="font-size:0.72rem;font-weight:700;color:<?= $eColor ?>;background:<?= $eBg ?>;border:1px solid <?= $eColor ?>44;padding:2px 8px;border-radius:10px;white-space:nowrap">
                        <?= $eLabel ?>
                    </span>
                </td>

                <!-- Status -->
                <td style="padding:10px 14px">
                    <?php if ($isComplete): ?>
                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
                        <span style="font-size:0.75rem;font-weight:700;color:<?= $aColor ?>;background:<?= $aColor ?>15;border:1px solid <?= $aColor ?>33;padding:2px 8px;border-radius:10px">
                            <?= $aIcon ?>&nbsp;<?= $aLabel ?>
                        </span>
                        <span style="font-size:0.75rem;color:#718096">
                            <?= htmlspecialchars($loggedActor) ?> &middot; <?= htmlspecialchars(substr($loggedAt, 0, 16)) ?>
                        </span>
                    </div>
                    <?php if ($loggedNotes !== ''): ?>
                    <div style="font-size:0.78rem;color:#4a5568;margin-top:3px;font-style:italic"><?= htmlspecialchars($loggedNotes) ?></div>
                    <?php endif; ?>
                    <?php else: ?>
                    <span style="font-size:0.78rem;color:#a0aec0;font-style:italic">Pending</span>
                    <?php endif; ?>
                </td>

                <!-- Inline log form (only when request is open) -->
                <?php if (!$isDone): ?>
                <td style="padding:6px 10px;text-align:right;vertical-align:middle">
                    <details style="position:relative;display:inline-block">
                        <summary style="
                            list-style:none;
                            cursor:pointer;
                            font-size:0.75rem;
                            font-weight:600;
                            padding:5px 10px;
                            border-radius:4px;
                            border:1px solid <?= $isComplete ? '#e2e8f0' : '#3182ce' ?>;
                            background:<?= $isComplete ? '#f7fafc' : '#ebf8ff' ?>;
                            color:<?= $isComplete ? '#718096' : '#2b6cb0' ?>;
                            white-space:nowrap;
                            user-select:none
                        ">
                            <?= $isComplete ? '&#8635; Update' : '&#43; Log' ?>
                        </summary>

                        <div style="
                            position:absolute;right:0;top:calc(100% + 4px);
                            z-index:200;
                            background:#fff;
                            border:1px solid #e2e8f0;
                            border-radius:8px;
                            box-shadow:0 8px 24px rgba(0,0,0,.14);
                            padding:14px 16px;
                            width:280px;
                        ">
                            <div style="font-weight:700;font-size:0.82rem;color:#2d3748;margin-bottom:10px">
                                <?= htmlspecialchars($sys['system_name']) ?>
                            </div>
                            <form method="POST" action="/hr/request/system-action">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="request_id" value="<?= (int)$req['request_id'] ?>">
                                <input type="hidden" name="system_id" value="<?= (int)$sys['system_id'] ?>">

                                <div style="margin-bottom:10px">
                                    <label style="font-size:0.78rem;font-weight:600;display:block;margin-bottom:4px;color:#4a5568">Action Taken</label>
                                    <select name="action" required style="width:100%;padding:6px 8px;border:1px solid #cbd5e0;border-radius:4px;font-size:0.85rem">
                                        <?php if ($expectedAct === 'access_added'): ?>
                                        <option value="access_added" selected>&#10003; Access Added</option>
                                        <option value="no_access_needed">&#8212; No Access Needed</option>
                                        <option value="other">&#8505; Other</option>
                                        <?php else: ?>
                                        <option value="access_removed" selected>&#128274; Access Removed</option>
                                        <option value="no_access_needed">&#8212; No Account / Already Gone</option>
                                        <option value="other">&#8505; Other</option>
                                        <?php endif; ?>
                                    </select>
                                </div>

                                <div style="margin-bottom:10px">
                                    <label style="font-size:0.78rem;font-weight:600;display:block;margin-bottom:4px;color:#4a5568">Notes <span style="font-weight:400;color:#a0aec0">(optional)</span></label>
                                    <textarea name="notes" rows="2"
                                        placeholder="e.g. Disabled in AD, account #12345..."
                                        style="width:100%;padding:6px 8px;border:1px solid #cbd5e0;border-radius:4px;font-size:0.82rem;box-sizing:border-box;resize:vertical"></textarea>
                                </div>

                                <button type="submit" style="width:100%;padding:7px;background:#3182ce;color:#fff;border:none;border-radius:4px;font-weight:600;cursor:pointer;font-size:0.85rem">
                                    Save
                                </button>
                            </form>
                        </div>
                    </details>
                </td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div><!-- /checklist -->

<!-- ════════════════════════════════════════════════════════════
     HR ACTIONS (never-started, status override, general note)
     ════════════════════════════════════════════════════════════ -->
<?php if (!$isDone): ?>
<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:28px;align-items:flex-start">

    <!-- General note -->
    <details style="position:relative">
        <summary class="btn btn-secondary" style="cursor:pointer;list-style:none;font-size:0.85rem">
            &#128221; Add Note
        </summary>
        <div style="position:absolute;top:100%;left:0;z-index:150;background:#fff;border:1px solid #e2e8f0;border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.12);padding:14px;width:320px;margin-top:4px">
            <form method="POST" action="/hr/request/action">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="request_id" value="<?= (int)$req['request_id'] ?>">
                <input type="hidden" name="action_type" value="note">
                <div style="margin-bottom:10px">
                    <label style="font-size:0.8rem;font-weight:600;display:block;margin-bottom:4px">Note</label>
                    <textarea name="notes" rows="3" placeholder="General progress note..."
                        style="width:100%;padding:7px 10px;border:1px solid #cbd5e0;border-radius:4px;font-size:0.88rem;box-sizing:border-box;resize:vertical"></textarea>
                </div>
                <button type="submit" class="btn btn-secondary" style="width:100%">Save Note</button>
            </form>
        </div>
    </details>

    <!-- Status override -->
    <details style="position:relative">
        <summary class="btn btn-secondary" style="cursor:pointer;list-style:none;font-size:0.85rem">
            &#8635; Update Status
        </summary>
        <div style="position:absolute;top:100%;left:0;z-index:150;background:#fff;border:1px solid #e2e8f0;border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.12);padding:14px;width:280px;margin-top:4px">
            <form method="POST" action="/hr/request/status">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="request_id" value="<?= (int)$req['request_id'] ?>">
                <div style="margin-bottom:10px">
                    <label style="font-size:0.8rem;font-weight:600;display:block;margin-bottom:4px">New Status</label>
                    <select name="status" required style="width:100%;padding:7px 10px;border:1px solid #cbd5e0;border-radius:4px;font-size:0.85rem">
                        <option value="in_progress" <?= $status === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                        <option value="completed">Completed (override)</option>
                        <option value="cancelled">Cancelled</option>
                        <option value="submitted" <?= $status === 'submitted' ? 'selected' : '' ?>>Submitted (revert)</option>
                    </select>
                </div>
                <div style="margin-bottom:10px">
                    <label style="font-size:0.8rem;font-weight:600;display:block;margin-bottom:4px">Reason <span style="font-weight:400;color:#a0aec0">(optional)</span></label>
                    <input type="text" name="notes" placeholder="Reason..."
                        style="width:100%;padding:7px 10px;border:1px solid #cbd5e0;border-radius:4px;font-size:0.85rem;box-sizing:border-box">
                </div>
                <button type="submit" class="btn btn-secondary" style="width:100%">Update Status</button>
            </form>
        </div>
    </details>

    <!-- Never Started (New Hire only) -->
    <?php if ($isNewHire && in_array($status, ['submitted', 'in_progress'], true)): ?>
    <details style="position:relative">
        <summary class="btn btn-terminate" style="cursor:pointer;list-style:none;font-size:0.85rem">
            &#10006; Never Started
        </summary>
        <div style="position:absolute;top:100%;left:0;z-index:150;background:#fff;border:1px solid #fed7d7;border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.12);padding:14px;width:320px;margin-top:4px">
            <div style="background:#fff5f5;border:1px solid #fed7d7;border-radius:4px;padding:10px;margin-bottom:10px;font-size:0.82rem;color:#c53030">
                <strong>This will:</strong>
                <ul style="margin:4px 0 0 16px;padding:0;line-height:1.6">
                    <li>Set status to <strong>Never Started</strong></li>
                    <li>Mark employee as <strong>terminated</strong></li>
                    <li>Start a <strong><?= $nsWindow ?>h</strong> IT access-removal window</li>
                </ul>
            </div>
            <form method="POST" action="/hr/request/never-started">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="request_id" value="<?= (int)$req['request_id'] ?>">
                <div style="margin-bottom:10px">
                    <label style="font-size:0.8rem;font-weight:600;display:block;margin-bottom:4px">HR Notes <span style="font-weight:400;color:#a0aec0">(optional)</span></label>
                    <textarea name="notes" rows="2" placeholder="Reason, e.g. did not report, failed background check..."
                        style="width:100%;padding:7px 10px;border:1px solid #fed7d7;border-radius:4px;font-size:0.85rem;box-sizing:border-box;resize:vertical"></textarea>
                </div>
                <button type="submit" class="btn btn-terminate" style="width:100%">Confirm — Never Started</button>
            </form>
        </div>
    </details>
    <?php endif; ?>

</div><!-- /action controls -->
<?php endif; ?>

<!-- ════════════════════════════════════════════════════════════
     EVENT LOG (general actions + system actions merged)
     ════════════════════════════════════════════════════════════ -->
<?php
// Merge general actions and system-level history into one sorted timeline
$allEvents = [];

foreach ($generalActions as $a) {
    $allEvents[] = [
        'kind'       => 'general',
        'sort_key'   => (string)$a['performed_at'] . '-a-' . $a['action_id'],
        'action'     => (string)$a['action_type'],
        'actor'      => (string)$a['actor'],
        'notes'      => (string)($a['notes'] ?? ''),
        'performed_at' => (string)$a['performed_at'],
        'system_name'  => null,
    ];
}

foreach ($systemHistory as $s) {
    $allEvents[] = [
        'kind'         => 'system',
        'sort_key'     => (string)$s['performed_at'] . '-b-' . $s['id'],
        'action'       => (string)$s['action'],
        'actor'        => (string)$s['actor'],
        'notes'        => (string)($s['notes'] ?? ''),
        'performed_at' => (string)$s['performed_at'],
        'system_name'  => (string)$s['system_name'],
    ];
}

usort($allEvents, fn($a, $b) => strcmp($a['sort_key'], $b['sort_key']));
?>

<div style="margin-bottom:8px;display:flex;align-items:center;gap:10px">
    <h3 style="margin:0;font-size:1rem;font-weight:700;color:#2d3748">Event Log</h3>
    <span style="background:#e2e8f0;color:#718096;border-radius:10px;padding:2px 8px;font-size:0.78rem"><?= count($allEvents) ?></span>
</div>

<?php if (empty($allEvents)): ?>
<div style="text-align:center;padding:40px;color:#a0aec0;border:2px dashed #e2e8f0;border-radius:8px">
    <div style="font-size:1.5rem;margin-bottom:8px">&#128221;</div>
    No events logged yet.
    <?php if (!$isDone): ?>
    <div style="font-size:0.85rem;margin-top:4px">Use the Access Checklist above to record actions.</div>
    <?php endif; ?>
</div>
<?php else: ?>
<div style="position:relative;padding-left:26px">
    <div style="position:absolute;left:7px;top:0;bottom:0;width:2px;background:#e2e8f0"></div>

    <?php foreach ($allEvents as $i => $ev):
        $isLast  = ($i === count($allEvents) - 1);
        $isSys   = ($ev['kind'] === 'system');

        if ($isSys) {
            [$evColor, $evIcon, $evLabel] = $actionMeta[$ev['action']] ?? ['#718096', '&#9679;', ucwords(str_replace('_', ' ', $ev['action']))];
        } else {
            [$evColor, $evIcon, $evLabel] = $eventMeta[$ev['action']] ?? ['#718096', '&#9679;', ucwords(str_replace('_', ' ', $ev['action']))];
        }
    ?>
    <div style="position:relative;margin-bottom:<?= $isLast ? '0' : '14px' ?>">
        <!-- dot -->
        <div style="position:absolute;left:-22px;top:3px;width:12px;height:12px;border-radius:50%;background:<?= $evColor ?>;border:2px solid #fff"></div>

        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:7px;padding:10px 13px">
            <div style="display:flex;align-items:center;gap:7px;flex-wrap:wrap;margin-bottom:<?= (!empty($ev['notes']) || $isSys && !empty($ev['system_name'])) ? '5px' : '0' ?>">
                <?php if ($isSys && !empty($ev['system_name'])): ?>
                <span style="font-size:0.72rem;font-weight:700;color:#fff;background:<?= $evColor ?>;padding:2px 7px;border-radius:8px">
                    <?= $evIcon ?>&nbsp;<?= $evLabel ?>
                </span>
                <span style="font-size:0.78rem;color:#4a5568;font-weight:600"><?= htmlspecialchars($ev['system_name']) ?></span>
                <?php else: ?>
                <span style="font-size:0.72rem;font-weight:700;color:<?= $evColor ?>;background:<?= $evColor ?>18;border:1px solid <?= $evColor ?>33;padding:2px 7px;border-radius:8px">
                    <?= $evIcon ?>&nbsp;<?= $evLabel ?>
                </span>
                <?php endif; ?>
                <span style="font-size:0.78rem;font-weight:600;color:#2d3748"><?= htmlspecialchars($ev['actor']) ?></span>
                <span style="font-size:0.75rem;color:#a0aec0"><?= htmlspecialchars(substr($ev['performed_at'], 0, 16)) ?></span>
            </div>
            <?php if (!empty($ev['notes'])): ?>
            <div style="font-size:0.85rem;color:#4a5568;white-space:pre-wrap"><?= htmlspecialchars($ev['notes']) ?></div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

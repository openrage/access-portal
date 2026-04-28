<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
$statusBadge = [
    'submitted'         => ['#718096', 'Submitted'],
    'in_progress'       => ['#d69e2e', 'In Progress'],
    'completed'         => ['#38a169', 'Completed'],
    'cancelled'         => ['#a0aec0', 'Cancelled'],
    'never_started'     => ['#dd6b20', 'Never Started'],
    'out_of_compliance' => ['#e53e3e', 'Out of Compliance'],
];
$typeBadge = [
    'new_hire'    => ['#38a169', 'New Hire'],
    'transfer'    => ['#3182ce', 'Transfer'],
    'termination' => ['#e53e3e', 'Termination'],
    'rehire'      => ['#805ad5', 'Rehire'],
];

$oocCount = 0;
foreach ($rows as $r) {
    if ((string)$r['status'] === 'out_of_compliance') {
        $oocCount++;
    }
}
?>

<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:16px">
    <h2 style="margin:0">HR Requests</h2>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a href="/hr/new-hire" class="btn btn-transfer">+ New Hire</a>
        <a href="/people" class="btn btn-secondary">Manage People</a>
        <a href="/hr/requests/export?<?= http_build_query(['search' => $search ?? '']) ?>" class="btn btn-export">Export CSV</a>
    </div>
</div>

<?php if ($oocCount > 0): ?>
<div style="background:#fff5f5;border:1px solid #fed7d7;border-left:5px solid #e53e3e;border-radius:6px;padding:12px 16px;margin-bottom:16px;display:flex;align-items:center;gap:10px">
    <span style="font-size:1.2rem">&#9888;</span>
    <div>
        <strong style="color:#c53030"><?= $oocCount ?> request<?= $oocCount !== 1 ? 's' : '' ?> out of compliance</strong>
        <span style="font-size:0.86rem;color:#742a2a;margin-left:6px">— access removal deadline has passed. Immediate action required.</span>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($upcomingDeadlines)): ?>
<div style="background:#fffaf0;border:1px solid #fbd38d;border-left:5px solid #dd6b20;border-radius:6px;padding:12px 16px;margin-bottom:16px">
    <strong style="color:#c05621">&#9201; <?= count($upcomingDeadlines) ?> deadline<?= count($upcomingDeadlines) !== 1 ? 's' : '' ?> within 24 hours:</strong>
    <?php foreach ($upcomingDeadlines as $dl): ?>
    <span style="display:inline-block;margin:4px 0 0 8px;font-size:0.85rem;color:#7b341e">
        <a href="/hr/request?id=<?= (int)$dl['request_id'] ?>" style="color:#c05621;font-weight:600">
            <?= htmlspecialchars($dl['first_name'] . ' ' . $dl['last_name']) ?>
        </a>
        (<?= htmlspecialchars(substr((string)$dl['it_action_due_at'], 0, 16)) ?>)
    </span>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Search -->
<form method="GET" action="/hr/requests" style="margin-bottom:16px">
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <input type="text" name="search" value="<?= htmlspecialchars($search ?? '') ?>"
            placeholder="Search by name, badge, type, status, or submitter..."
            style="flex:1;min-width:200px;padding:8px 12px;border:1px solid #cbd5e0;border-radius:4px;font-size:0.9rem">
        <button type="submit" class="btn btn-secondary">Search</button>
        <?php if (!empty($search)): ?>
            <a href="/hr/requests" class="btn btn-secondary" style="background:#6c757d;color:#fff">Clear</a>
        <?php endif; ?>
    </div>
</form>

<?php if (!empty($rows)): ?>
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th style="width:50px">ID</th>
                <th style="width:110px">Type</th>
                <th>Employee</th>
                <th>Positions</th>
                <th style="width:90px">Badge</th>
                <th style="width:110px">Effective Date</th>
                <th style="width:130px">Status</th>
                <th style="width:130px">IT Deadline</th>
                <th style="width:90px">By</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $r):
                $rStatus = (string)$r['status'];
                $rType   = (string)$r['request_type'];
                $isOoc   = ($rStatus === 'out_of_compliance');
                $isNS    = ($rStatus === 'never_started');
                $dueAt   = (string)($r['it_action_due_at'] ?? '');
                [$sColor, $sLabel] = $statusBadge[$rStatus] ?? ['#718096', ucwords(str_replace('_', ' ', $rStatus))];
                [$tColor, $tLabel] = $typeBadge[$rType] ?? ['#718096', ucwords($rType)];
                $rowBg = $isOoc ? 'background:#fff5f5' : ($isNS ? 'background:#fffaf0' : '');
            ?>
            <tr style="<?= $rowBg ?>">
                <td style="font-size:0.82rem;color:#888">
                    <a href="/hr/request?id=<?= (int)$r['request_id'] ?>" style="color:#3182ce;font-weight:600;text-decoration:none">
                        #<?= (int)$r['request_id'] ?>
                    </a>
                </td>
                <td>
                    <span style="font-size:0.72rem;font-weight:600;color:#fff;background:<?= $tColor ?>;padding:2px 7px;border-radius:10px;white-space:nowrap">
                        <?= $tLabel ?>
                    </span>
                </td>
                <td style="font-weight:500">
                    <a href="/hr/request?id=<?= (int)$r['request_id'] ?>" style="color:#2d3748;text-decoration:none">
                        <?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?>
                    </a>
                </td>
                <td style="font-size:0.82rem;color:#555"><?= htmlspecialchars((string)($r['positions_display'] ?? '')) ?></td>
                <td style="font-size:0.82rem;color:#555"><?= htmlspecialchars((string)($r['badge_number'] ?? '')) ?></td>
                <td style="font-size:0.85rem"><?= htmlspecialchars((string)($r['start_or_effective_date'] ?? '')) ?></td>
                <td>
                    <span style="font-size:0.75rem;font-weight:600;color:<?= $sColor ?>;background:<?= $sColor ?>18;border:1px solid <?= $sColor ?>44;padding:2px 8px;border-radius:10px;white-space:nowrap">
                        <?php if ($isOoc): ?>&#9888; <?php elseif ($isNS): ?>&#10006; <?php endif; ?>
                        <?= $sLabel ?>
                    </span>
                </td>
                <td style="font-size:0.78rem">
                    <?php if ($dueAt !== ''): ?>
                        <?php
                        $due  = new DateTimeImmutable($dueAt);
                        $now  = new DateTimeImmutable();
                        $diff = $now->getTimestamp() - $due->getTimestamp();
                        if ($diff > 0) {
                            $h = round($diff / 3600, 1);
                            echo '<span style="color:#e53e3e;font-weight:700">+' . $h . 'h overdue</span>';
                        } else {
                            $h = round(-$diff / 3600, 1);
                            $col = $h <= 8 ? '#dd6b20' : '#718096';
                            echo '<span style="color:' . $col . '">' . htmlspecialchars(substr($dueAt, 0, 10)) . ' (' . $h . 'h)</span>';
                        }
                        ?>
                    <?php else: ?>
                        <span style="color:#a0aec0">—</span>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.78rem;color:#888"><?= htmlspecialchars((string)($r['submitted_by'] ?? '')) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Pagination -->
<div style="margin-top:20px;text-align:center">
    <p style="margin-bottom:10px;color:#718096;font-size:0.88rem">
        Showing <?= $offset + 1 ?>–<?= min($offset + count($rows), $total) ?> of <?= number_format($total) ?> requests
    </p>
    <div>
        <?php if ($page > 1): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="btn btn-secondary" style="margin-right:8px">&#8592; Prev</a>
        <?php endif; ?>

        <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
            <?php if ($i == $page): ?>
                <span style="margin:0 4px;font-weight:700;color:#2d3748"><?= $i ?></span>
            <?php else: ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>" style="margin:0 4px;color:#3182ce"><?= $i ?></a>
            <?php endif; ?>
        <?php endfor; ?>

        <?php if ($page < $totalPages): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="btn btn-secondary" style="margin-left:8px">Next &#8594;</a>
        <?php endif; ?>
    </div>
</div>

<?php else: ?>
<div style="text-align:center;padding:60px;color:#a0aec0;border:2px dashed #e2e8f0;border-radius:8px;margin-top:20px">
    <div style="font-size:2rem;margin-bottom:12px">&#128221;</div>
    <div>No HR requests found<?php if (!empty($search)): ?> matching "<?= htmlspecialchars($search) ?>"<?php endif; ?>.</div>
    <div style="margin-top:12px">
        <a href="/hr/new-hire" class="btn btn-transfer">Submit a New Hire Request</a>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

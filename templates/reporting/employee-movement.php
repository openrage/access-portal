<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
$typeMap = [
    'transfer'    => ['badge-orange',  'Transfer'],
    'termination' => ['badge-danger',  'Termination'],
    'rehire'      => ['badge-info',    'Rehire'],
];
$statusMap = [
    'submitted'   => ['#718096', 'Submitted'],
    'in_progress' => ['#d69e2e', 'In Progress'],
    'completed'   => ['#38a169', 'Completed'],
    'cancelled'   => ['#a0aec0', 'Cancelled'],
];
?>

<div style="display:flex;align-items:center;gap:12px;margin-bottom:8px">
    <a href="/reports" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; Reports</a>
</div>
<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <div>
        <h2 style="margin:0">Employee Movement Report</h2>
        <p style="margin:4px 0 0;color:#888;font-size:0.88rem">Transfers, terminations, and rehires</p>
    </div>
    <a href="/reports/employee-movement/export?<?= htmlspecialchars(http_build_query($filters)) ?>"
       class="btn btn-export">Export CSV</a>
</div>

<!-- ── 90-day summary chips ───────────────────────────────── -->
<div style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:20px">
    <?php
    $chips = [
        ['label' => 'Transfers (90d)',    'count' => (int)$movSummary['transfers'],    'color' => '#2b6cb0', 'bg' => '#ebf4ff', 'type' => 'transfer'],
        ['label' => 'Terminations (90d)', 'count' => (int)$movSummary['terminations'], 'color' => '#c53030', 'bg' => '#fff5f5', 'type' => 'termination'],
        ['label' => 'Rehires (90d)',      'count' => (int)$movSummary['rehires'],      'color' => '#276749', 'bg' => '#f0fff4', 'type' => 'rehire'],
    ];
    foreach ($chips as $chip):
        $isActive = ($filters['request_type'] ?? '') === $chip['type'];
        $qs = http_build_query(array_merge($filters, ['request_type' => $chip['type']]));
        $clearQs = http_build_query(array_diff_key($filters, ['request_type' => '']));
    ?>
    <a href="/reports/employee-movement?<?= $isActive ? htmlspecialchars($clearQs) : htmlspecialchars($qs) ?>"
       style="display:inline-flex;align-items:center;gap:8px;padding:8px 16px;border-radius:8px;
              background:<?= $isActive ? $chip['color'] : $chip['bg'] ?>;
              border:1px solid <?= $chip['color'] ?>;
              color:<?= $isActive ? '#fff' : $chip['color'] ?>;
              font-size:0.85rem;text-decoration:none;font-weight:500">
        <span><?= $chip['label'] ?></span>
        <strong style="font-size:1rem"><?= $chip['count'] ?></strong>
    </a>
    <?php endforeach; ?>
</div>

<!-- ── Period Quick-Picks ──────────────────────────────────── -->
<?php
$activePeriod = $_GET['period'] ?? '';
$periodLinks = [
    'last30' => ['Last 30d',  date('Y-m-d', strtotime('-30 days')),  date('Y-m-d')],
    'last90' => ['Last 90d',  date('Y-m-d', strtotime('-90 days')),  date('Y-m-d')],
    'ytd'    => ['YTD',       date('Y-01-01'),                        date('Y-m-d')],
    'last12' => ['Last 12mo', date('Y-m-d', strtotime('-12 months')), date('Y-m-d')],
];
$hasDateFilter = !empty($filters['date_from']) || !empty($filters['date_to']);
?>
<div style="display:flex;flex-wrap:wrap;gap:4px;align-items:center;margin-bottom:12px">
    <span style="font-size:0.82rem;color:#718096;margin-right:4px">Quick range:</span>
    <?php foreach ($periodLinks as $key => [$label, $from, $to]): ?>
    <?php
    $isActive = ($activePeriod === $key);
    $qs = http_build_query(array_merge(
        array_filter($filters, fn($k) => !in_array($k, ['date_from','date_to']), ARRAY_FILTER_USE_KEY),
        ['period' => $key, 'date_from' => $from, 'date_to' => $to]
    ));
    ?>
    <a href="/reports/employee-movement?<?= htmlspecialchars($qs) ?>"
       style="padding:4px 12px;border-radius:6px;font-size:0.82rem;text-decoration:none;border:1px solid #ddd;
              <?= $isActive ? 'background:#2b6cb0;color:#fff;border-color:#2b6cb0' : 'background:#fff;color:#4a5568' ?>">
        <?= $label ?>
    </a>
    <?php endforeach; ?>
    <?php if ($hasDateFilter || $activePeriod): ?>
    <a href="/reports/employee-movement<?= !empty($filters['request_type']) ? '?request_type='.urlencode($filters['request_type']) : '' ?>"
       style="padding:4px 10px;border-radius:6px;font-size:0.78rem;text-decoration:none;color:#718096;border:1px solid #e2e8f0;background:#f7fafc">
        Clear dates
    </a>
    <?php endif; ?>
</div>

<!-- ── Filters ─────────────────────────────────────────────── -->
<form method="GET" action="/reports/employee-movement" style="margin-bottom:20px">
    <?php if (!empty($filters['request_type'])): ?>
    <input type="hidden" name="request_type" value="<?= htmlspecialchars($filters['request_type']) ?>">
    <?php endif; ?>
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end">
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">Search</label>
            <input type="text" name="search" value="<?= htmlspecialchars($filters['search'] ?? '') ?>"
                   placeholder="Name or badge…"
                   style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem;width:180px">
        </div>
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">Type</label>
            <select name="request_type" style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem">
                <option value="">All Types</option>
                <option value="transfer"    <?= ($filters['request_type'] ?? '') === 'transfer'    ? 'selected' : '' ?>>Transfer</option>
                <option value="termination" <?= ($filters['request_type'] ?? '') === 'termination' ? 'selected' : '' ?>>Termination</option>
                <option value="rehire"      <?= ($filters['request_type'] ?? '') === 'rehire'      ? 'selected' : '' ?>>Rehire</option>
            </select>
        </div>
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">Department</label>
            <input type="text" name="department" value="<?= htmlspecialchars($filters['department'] ?? '') ?>"
                   placeholder="Filter by dept…"
                   style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem;width:160px">
        </div>
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">From</label>
            <input type="date" name="date_from" value="<?= htmlspecialchars($filters['date_from'] ?? '') ?>"
                   style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem">
        </div>
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">To</label>
            <input type="date" name="date_to" value="<?= htmlspecialchars($filters['date_to'] ?? '') ?>"
                   style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem">
        </div>
        <button type="submit" class="btn btn-transfer" style="padding:7px 16px">Filter</button>
        <?php if (!empty(array_filter($filters))): ?>
        <a href="/reports/employee-movement" class="btn btn-secondary" style="padding:7px 16px">Clear</a>
        <?php endif; ?>
    </div>
</form>

<div style="font-size:0.85rem;color:#888;margin-bottom:8px">
    <?= number_format($total) ?> record<?= $total !== 1 ? 's' : '' ?>
    <?php if (!empty(array_filter($filters))): ?>(filtered)<?php endif; ?>
</div>

<!-- ── Results ─────────────────────────────────────────────── -->
<?php if (!empty($movements)): ?>
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th style="width:110px">Type</th>
                <th>Employee</th>
                <th style="width:90px">Badge</th>
                <th>Department</th>
                <th>Title</th>
                <th style="width:110px">Status</th>
                <th style="width:120px">Effective Date</th>
                <th style="width:110px">Submitted By</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($movements as $r):
                [$badgeCls, $badgeLbl] = $typeMap[$r['request_type']] ?? ['badge-secondary', $r['request_type']];
                [$statusColor, $statusLbl] = $statusMap[$r['status']] ?? ['#aaa', $r['status']];
            ?>
            <tr>
                <td><span class="badge <?= $badgeCls ?>" style="font-size:0.75rem"><?= $badgeLbl ?></span></td>
                <td style="font-weight:500"><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($r['badge_number'] ?? '—') ?></td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($r['department'] ?? '—') ?></td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($r['title'] ?? '—') ?></td>
                <td>
                    <span style="font-size:0.78rem;color:<?= $statusColor ?>;font-weight:500"><?= $statusLbl ?></span>
                </td>
                <td style="font-size:0.85rem;white-space:nowrap"><?= htmlspecialchars($r['start_or_effective_date'] ?? '—') ?></td>
                <td style="font-size:0.82rem;color:#888"><?= htmlspecialchars($r['submitted_by']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<div class="pagination" style="margin-top:16px">
    <?php if ($page > 1): ?>
    <a class="page-link" href="/reports/employee-movement?<?= htmlspecialchars(http_build_query(array_merge($filters, ['page' => $page - 1]))) ?>">&#8249; Prev</a>
    <?php endif; ?>
    <?php for ($i = max(1, $page - 3); $i <= min($totalPages, $page + 3); $i++): ?>
    <a class="page-link <?= $i === $page ? 'active' : '' ?>"
       href="/reports/employee-movement?<?= htmlspecialchars(http_build_query(array_merge($filters, ['page' => $i]))) ?>"><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($page < $totalPages): ?>
    <a class="page-link" href="/reports/employee-movement?<?= htmlspecialchars(http_build_query(array_merge($filters, ['page' => $page + 1]))) ?>">Next &#8250;</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php else: ?>
<div style="text-align:center;padding:60px 20px;color:#999">
    <div style="font-size:2rem;margin-bottom:12px">&#128203;</div>
    No movement records match the current filters.
    <?php if (!empty(array_filter($filters))): ?>
    <a href="/reports/employee-movement" style="display:block;margin-top:10px;color:#3182ce">Clear filters</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

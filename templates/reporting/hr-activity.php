<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
$typeMap = [
    'new_hire'    => ['badge-success', 'New Hire'],
    'rehire'      => ['badge-info',    'Rehire'],
    'transfer'    => ['badge-orange',  'Transfer'],
    'termination' => ['badge-danger',  'Termination'],
];
$statusMap = [
    'submitted'   => ['#718096', 'Submitted'],
    'in_progress' => ['#d69e2e', 'In Progress'],
    'completed'   => ['#38a169', 'Completed'],
    'cancelled'   => ['#a0aec0', 'Cancelled'],
];
$total     = (int)($summary['total'] ?? 0);
$pendCount = (int)($summary['pending'] ?? 0);
$compCount = (int)($summary['completed'] ?? 0);
$avgLead   = $summary['avg_lead_days'] !== null ? (int)$summary['avg_lead_days'] : null;
?>

<div style="display:flex;align-items:center;gap:12px;margin-bottom:8px">
    <a href="/reports" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; Reports</a>
</div>
<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <div>
        <h2 style="margin:0">HR Activity Report</h2>
        <p style="margin:4px 0 0;color:#888;font-size:0.88rem"><?= htmlspecialchars($periodLabel) ?></p>
    </div>
    <div style="display:flex;gap:8px">
        <a href="/reports/hr-activity/export?<?= htmlspecialchars(http_build_query(['period' => $period, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'tab' => 'details'])) ?>"
           class="btn btn-export">Export Details</a>
        <?php if ($pendCount > 0): ?>
        <a href="/reports/hr-activity/export?tab=pending" class="btn btn-export" style="background:#c53030">
            Export Pending (<?= $pendCount ?>)
        </a>
        <?php endif; ?>
    </div>
</div>

<!-- ── Period Selector ─────────────────────────────────────── -->
<div style="display:flex;flex-wrap:wrap;gap:4px;margin-bottom:24px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px 14px;align-items:center">
    <span style="font-size:0.82rem;color:#718096;margin-right:8px">Period:</span>
    <?php foreach (['last12' => 'Last 12 Months', 'ytd' => 'Year to Date', 'last30' => 'Last 30 Days', 'last90' => 'Last 90 Days'] as $val => $lbl): ?>
    <a href="/reports/hr-activity?period=<?= $val ?>"
       style="padding:5px 14px;border-radius:6px;font-size:0.85rem;text-decoration:none;border:1px solid #ddd;
              <?= $period === $val ? 'background:#2b6cb0;color:#fff;border-color:#2b6cb0' : 'background:#fff;color:#4a5568' ?>">
        <?= $lbl ?>
    </a>
    <?php endforeach; ?>
    <a href="/reports/hr-activity?period=custom"
       style="padding:5px 14px;border-radius:6px;font-size:0.85rem;text-decoration:none;border:1px solid #ddd;
              <?= $period === 'custom' ? 'background:#2b6cb0;color:#fff;border-color:#2b6cb0' : 'background:#fff;color:#4a5568' ?>">
        Custom
    </a>
    <?php if ($period === 'custom'): ?>
    <form method="GET" action="/reports/hr-activity" style="display:flex;gap:8px;align-items:center;margin-left:8px">
        <input type="hidden" name="period" value="custom">
        <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>"
               style="padding:5px 8px;border:1px solid #ddd;border-radius:6px;font-size:0.85rem">
        <span style="color:#888">–</span>
        <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>"
               style="padding:5px 8px;border:1px solid #ddd;border-radius:6px;font-size:0.85rem">
        <button type="submit" class="btn btn-transfer" style="padding:5px 14px">Apply</button>
    </form>
    <?php endif; ?>
</div>

<!-- ── KPI Cards ───────────────────────────────────────────── -->
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(145px,1fr));gap:12px;margin-bottom:28px">
    <div class="kpi-card">
        <div class="kpi-label">Total Requests</div>
        <div class="kpi-value" style="color:#2d3748"><?= number_format($total) ?></div>
        <div class="kpi-sub">In period</div>
    </div>
    <div class="kpi-card" style="<?= $pendCount > 0 ? 'border-color:#feb2b2' : '' ?>">
        <div class="kpi-label">Pending</div>
        <div class="kpi-value" style="color:<?= $pendCount > 0 ? '#c53030' : '#2d3748' ?>"><?= $pendCount ?></div>
        <div class="kpi-sub">Needs action</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Completed</div>
        <div class="kpi-value" style="color:#276749"><?= $compCount ?></div>
        <div class="kpi-sub">Processed</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">New Hires</div>
        <div class="kpi-value" style="color:#276749"><?= (int)($summary['new_hires'] ?? 0) ?></div>
        <div class="kpi-sub">+ <?= (int)($summary['rehires'] ?? 0) ?> rehires</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Transfers</div>
        <div class="kpi-value" style="color:#2b6cb0"><?= (int)($summary['transfers'] ?? 0) ?></div>
        <div class="kpi-sub">In period</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Terminations</div>
        <div class="kpi-value" style="color:<?= (int)($summary['terminations'] ?? 0) > 0 ? '#c53030' : '#2d3748' ?>"><?= (int)($summary['terminations'] ?? 0) ?></div>
        <div class="kpi-sub">In period</div>
    </div>
    <?php if ($avgLead !== null): ?>
    <div class="kpi-card">
        <div class="kpi-label">Avg Lead Time</div>
        <div class="kpi-value" style="color:<?= $avgLead < 0 ? '#c53030' : '#2d3748' ?>"><?= $avgLead ?>d</div>
        <div class="kpi-sub"><?= $avgLead >= 0 ? 'Advance notice' : 'Submitted late' ?></div>
    </div>
    <?php endif; ?>
</div>

<!-- ── Monthly Trend Chart ─────────────────────────────────── -->
<?php if (!empty($byMonth)): ?>
<div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:20px;margin-bottom:24px">
    <h3 style="font-size:0.95rem;margin:0 0 16px;color:#2d3748">Monthly Activity</h3>
    <div style="position:relative;height:200px">
        <canvas id="hrActivityChart"></canvas>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
(function() {
    var labels = <?= json_encode(array_column($byMonth, 'month_label')) ?>;
    var hires  = <?= json_encode(array_map(fn($r) => (int)$r['new_hires'] + (int)$r['rehires'], $byMonth)) ?>;
    var terms  = <?= json_encode(array_map(fn($r) => (int)$r['terminations'], $byMonth)) ?>;
    var xfers  = <?= json_encode(array_map(fn($r) => (int)$r['transfers'], $byMonth)) ?>;
    new Chart(document.getElementById('hrActivityChart'), {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                { label: 'Hires', data: hires, backgroundColor: '#68d391', borderColor: '#38a169', borderWidth: 1 },
                { label: 'Terminations', data: terms, backgroundColor: '#fc8181', borderColor: '#e53e3e', borderWidth: 1 },
                { label: 'Transfers', data: xfers, backgroundColor: '#90cdf4', borderColor: '#3182ce', borderWidth: 1 }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'top' } },
            scales: {
                x: { grid: { display: false } },
                y: { beginAtZero: true, ticks: { precision: 0 } }
            }
        }
    });
})();
</script>
<?php endif; ?>

<!-- ── Two-column: Monthly Breakdown Table + Pending ──────── -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:28px">

    <!-- Monthly Breakdown -->
    <div>
        <h3 style="font-size:1rem;margin-bottom:12px">Monthly Breakdown</h3>
        <?php if (!empty($byMonth)): ?>
        <div class="table-wrapper" style="max-height:340px;overflow-y:auto">
            <table>
                <thead>
                    <tr>
                        <th>Month</th>
                        <th style="text-align:right;width:65px">Hires</th>
                        <th style="text-align:right;width:65px">Terms</th>
                        <th style="text-align:right;width:65px">Xfers</th>
                        <th style="text-align:right;width:55px">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($byMonth as $row): ?>
                    <tr>
                        <td style="font-size:0.88rem"><?= htmlspecialchars($row['month_label']) ?></td>
                        <td style="text-align:right;color:#276749;font-weight:500"><?= (int)$row['new_hires'] + (int)$row['rehires'] ?></td>
                        <td style="text-align:right;color:<?= (int)$row['terminations'] > 0 ? '#c53030' : '#aaa' ?>;font-weight:500"><?= $row['terminations'] ?></td>
                        <td style="text-align:right;color:#2b6cb0"><?= $row['transfers'] ?></td>
                        <td style="text-align:right;font-weight:600"><?= $row['total'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <p style="color:#999;font-size:0.9rem">No data for this period.</p>
        <?php endif; ?>
    </div>

    <!-- Pending Requests -->
    <div>
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
            <h3 style="font-size:1rem;margin:0">Pending Requests</h3>
            <?php if (!empty($pending)): ?>
            <span class="badge badge-danger" style="font-size:0.78rem"><?= count($pending) ?> open</span>
            <?php endif; ?>
        </div>
        <?php if (!empty($pending)): ?>
        <div class="table-wrapper" style="max-height:340px;overflow-y:auto">
            <table>
                <thead>
                    <tr>
                        <th style="width:100px">Type</th>
                        <th>Name</th>
                        <th style="width:70px;text-align:right">Open</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pending as $r):
                        [$badgeCls, $badgeLbl] = $typeMap[$r['request_type']] ?? ['badge-secondary', $r['request_type']];
                        $daysOpen = (int)$r['days_open'];
                    ?>
                    <tr style="<?= $daysOpen > 14 ? 'background:#fff5f5' : ($daysOpen > 7 ? 'background:#fffff0' : '') ?>">
                        <td><span class="badge <?= $badgeCls ?>" style="font-size:0.72rem"><?= $badgeLbl ?></span></td>
                        <td style="font-size:0.88rem">
                            <div><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></div>
                            <div style="font-size:0.76rem;color:#888"><?= htmlspecialchars($r['submitted_by']) ?></div>
                        </td>
                        <td style="text-align:right">
                            <span style="font-size:0.85rem;font-weight:600;color:<?= $daysOpen > 14 ? '#c53030' : ($daysOpen > 7 ? '#d69e2e' : '#555') ?>"><?= $daysOpen ?>d</span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div style="text-align:center;padding:30px;color:#999;border:1px dashed #e2e8f0;border-radius:8px">
            <div style="font-size:1.4rem;margin-bottom:6px">&#10003;</div>
            No pending requests
        </div>
        <?php endif; ?>
    </div>
</div>

<style>
.kpi-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 14px;
    text-align: center;
}
.kpi-label { font-size: 0.75rem; color: #718096; margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.04em; }
.kpi-value { font-size: 1.7rem; font-weight: 700; line-height: 1; margin-bottom: 4px; }
.kpi-sub   { font-size: 0.72rem; color: #a0aec0; }
</style>

<?php include __DIR__ . '/../layout/footer.php'; ?>

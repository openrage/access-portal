<?php include __DIR__ . '/../layout/header.php'; ?>

<div style="display:flex;align-items:center;gap:12px;margin-bottom:8px">
    <a href="/reports" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; Reports</a>
</div>
<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <div>
        <h2 style="margin:0">Turnover Report</h2>
        <p style="margin:4px 0 0;color:#888;font-size:0.88rem"><?= htmlspecialchars($periodLabel) ?></p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a href="/reports/turnover/export?<?= htmlspecialchars(http_build_query(['period' => $period, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'tab' => 'details', 'request_type' => $requestType])) ?>"
           class="btn btn-export">Export Details CSV</a>
        <a href="/reports/turnover/export?<?= htmlspecialchars(http_build_query(['period' => $period, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'tab' => 'dept'])) ?>"
           class="btn btn-export" style="background:#5a7fa8">Export by Dept CSV</a>
    </div>
</div>

<!-- ── Period Selector ─────────────────────────────────────── -->
<form method="GET" action="/reports/turnover" style="margin-bottom:24px">
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:14px 16px">
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px;font-weight:500">Period</label>
            <div style="display:flex;gap:4px">
                <?php foreach (['mtd' => 'Month to Date', 'qtd' => 'Quarter to Date', 'ytd' => 'Year to Date', 'last12' => 'Last 12 Months', 'custom' => 'Custom Range'] as $val => $lbl): ?>
                <a href="/reports/turnover?period=<?= $val ?>"
                   style="padding:6px 14px;border-radius:6px;font-size:0.85rem;text-decoration:none;border:1px solid #ddd;
                          <?= $period === $val ? 'background:#2b6cb0;color:#fff;border-color:#2b6cb0' : 'background:#fff;color:#4a5568' ?>">
                    <?= $lbl ?>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($period === 'custom'): ?>
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">From</label>
            <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>"
                   style="padding:6px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem">
        </div>
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">To</label>
            <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>"
                   style="padding:6px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem">
        </div>
        <input type="hidden" name="period" value="custom">
        <button type="submit" class="btn btn-transfer" style="padding:6px 16px">Apply</button>
        <?php endif; ?>
    </div>
</form>

<!-- ── Summary KPI Cards ───────────────────────────────────── -->
<?php
$hires = (int)($summary['total_hires'] ?? 0);
$terms = (int)($summary['total_terminations'] ?? 0);
$net   = (int)($summary['net_change'] ?? 0);
$pct   = (float)($summary['turnover_pct'] ?? 0);
$head  = (int)($summary['active_headcount'] ?? 0);
?>
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px;margin-bottom:28px">
    <div class="kpi-card">
        <div class="kpi-label">Active Headcount</div>
        <div class="kpi-value" style="color:#2d3748"><?= number_format($head) ?></div>
        <div class="kpi-sub">Current</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Total Hires</div>
        <div class="kpi-value" style="color:#276749"><?= number_format($hires) ?></div>
        <div class="kpi-sub">New hires + rehires</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Terminations</div>
        <div class="kpi-value" style="color:<?= $terms > 0 ? '#c53030' : '#2d3748' ?>"><?= number_format($terms) ?></div>
        <div class="kpi-sub">In period</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Net Change</div>
        <div class="kpi-value" style="color:<?= $net >= 0 ? '#276749' : '#c53030' ?>">
            <?= $net >= 0 ? '+' : '' ?><?= number_format($net) ?>
        </div>
        <div class="kpi-sub">Hires minus terms</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Turnover Rate</div>
        <div class="kpi-value" style="color:<?= $pct >= 20 ? '#c53030' : ($pct >= 10 ? '#d69e2e' : '#276749') ?>"><?= $pct ?>%</div>
        <div class="kpi-sub">Approximate</div>
    </div>
</div>

<!-- ── Monthly Trend Chart ─────────────────────────────────── -->
<?php if (!empty($byMonth)): ?>
<div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:20px;margin-bottom:28px">
    <h3 style="font-size:0.95rem;margin:0 0 16px;color:#2d3748">Monthly Trend</h3>
    <div style="position:relative;height:220px">
        <canvas id="turnoverChart"></canvas>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
(function() {
    var labels  = <?= json_encode(array_column($byMonth, 'month_label')) ?>;
    var hires   = <?= json_encode(array_map(fn($r) => (int)$r['new_hires'] + (int)$r['rehires'], $byMonth)) ?>;
    var terms   = <?= json_encode(array_map(fn($r) => (int)$r['terminations'], $byMonth)) ?>;
    new Chart(document.getElementById('turnoverChart'), {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                { label: 'Hires', data: hires, backgroundColor: '#68d391', borderColor: '#38a169', borderWidth: 1 },
                { label: 'Terminations', data: terms, backgroundColor: '#fc8181', borderColor: '#e53e3e', borderWidth: 1 }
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

<!-- ── Two-column lower section ───────────────────────────── -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:28px">

    <!-- By Department -->
    <div>
        <h3 style="font-size:1rem;margin-bottom:12px">By Department</h3>
        <?php if (!empty($byDept)): ?>
        <div class="table-wrapper" style="max-height:380px;overflow-y:auto">
            <table>
                <thead>
                    <tr>
                        <th>Department</th>
                        <th style="text-align:right;width:60px">Hires</th>
                        <th style="text-align:right;width:70px">Terms</th>
                        <th style="text-align:right;width:60px">Net</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($byDept as $row): ?>
                    <tr>
                        <td style="font-size:0.88rem"><?= htmlspecialchars($row['department']) ?></td>
                        <td style="text-align:right;color:#276749;font-weight:500"><?= $row['hires'] ?></td>
                        <td style="text-align:right;color:<?= (int)$row['terminations'] > 0 ? '#c53030' : '#555' ?>;font-weight:500"><?= $row['terminations'] ?></td>
                        <td style="text-align:right;color:<?= (int)$row['net_change'] >= 0 ? '#276749' : '#c53030' ?>;font-weight:600">
                            <?= (int)$row['net_change'] >= 0 ? '+' : '' ?><?= $row['net_change'] ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <p style="color:#999;font-size:0.9rem">No data for this period.</p>
        <?php endif; ?>
    </div>

    <!-- Quick Breakdown -->
    <div>
        <h3 style="font-size:1rem;margin-bottom:12px">Breakdown</h3>
        <div style="display:flex;flex-direction:column;gap:10px">
            <?php
            $breakdown = [
                ['New Hires',    (int)($summary['new_hires'] ?? 0),  '#276749', '/reports/turnover?' . http_build_query(['period' => $period, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'request_type' => 'new_hire'])],
                ['Rehires',      (int)($summary['rehires'] ?? 0),    '#2b6cb0', '/reports/turnover?' . http_build_query(['period' => $period, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'request_type' => 'rehire'])],
                ['Terminations', $terms,                               '#c53030', '/reports/turnover?' . http_build_query(['period' => $period, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'request_type' => 'termination'])],
            ];
            $maxVal = max(1, ...array_column($breakdown, 1));
            foreach ($breakdown as [$label, $count, $color, $url]):
            ?>
            <a href="<?= htmlspecialchars($url) ?>" style="text-decoration:none;color:inherit">
                <div style="display:flex;align-items:center;gap:10px;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;cursor:pointer;transition:background 0.1s;<?= $requestType === (strstr($url,'request_type=') ? substr(strstr($url,'request_type='),13) : '') ? 'background:#ebf4ff;border-color:#bee3f8' : 'background:#fff' ?>">
                    <div style="flex:1">
                        <div style="font-size:0.85rem;color:#4a5568;margin-bottom:4px"><?= $label ?></div>
                        <div style="height:6px;background:#e2e8f0;border-radius:3px;overflow:hidden">
                            <div style="width:<?= $maxVal > 0 ? round($count / $maxVal * 100) : 0 ?>%;height:100%;background:<?= $color ?>;border-radius:3px"></div>
                        </div>
                    </div>
                    <div style="font-size:1.2rem;font-weight:700;color:<?= $color ?>;min-width:32px;text-align:right"><?= $count ?></div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- ── Detail Table ────────────────────────────────────────── -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">
    <h3 style="font-size:1rem;margin:0">
        Individual Records
        <?php if ($requestType): ?>
        <span style="font-size:0.83rem;font-weight:400;color:#888;margin-left:6px">
            — <?= ucwords(str_replace('_', ' ', $requestType)) ?> only
            <a href="/reports/turnover?<?= htmlspecialchars(http_build_query(['period' => $period, 'date_from' => $dateFrom, 'date_to' => $dateTo])) ?>"
               style="font-size:0.78rem;margin-left:4px;color:#3182ce">clear</a>
        </span>
        <?php endif; ?>
    </h3>
    <span style="font-size:0.82rem;color:#888"><?= count($details) ?> records</span>
</div>

<?php if (!empty($details)): ?>
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th style="width:110px">Type</th>
                <th>Name</th>
                <th style="width:90px">Badge</th>
                <th>Department</th>
                <th>Title</th>
                <th style="width:120px">Effective Date</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $typeMap = [
                'new_hire'    => ['badge-success',   'New Hire'],
                'rehire'      => ['badge-info',      'Rehire'],
                'termination' => ['badge-danger',    'Termination'],
                'transfer'    => ['badge-orange',    'Transfer'],
            ];
            foreach ($details as $r):
                [$badgeCls, $badgeLbl] = $typeMap[$r['request_type']] ?? ['badge-secondary', $r['request_type']];
            ?>
            <tr>
                <td><span class="badge <?= $badgeCls ?>" style="font-size:0.75rem"><?= $badgeLbl ?></span></td>
                <td style="font-weight:500"><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($r['badge_number'] ?? '—') ?></td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($r['department'] ?? '—') ?></td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($r['title'] ?? '—') ?></td>
                <td style="font-size:0.85rem;white-space:nowrap"><?= htmlspecialchars($r['start_or_effective_date'] ?? '') ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
<div style="text-align:center;padding:50px 20px;color:#999">
    <div style="font-size:2rem;margin-bottom:10px">&#128202;</div>
    No records found for this period.
</div>
<?php endif; ?>

<style>
.kpi-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 16px;
    text-align: center;
}
.kpi-label { font-size: 0.78rem; color: #718096; margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.04em; }
.kpi-value { font-size: 1.8rem; font-weight: 700; line-height: 1; margin-bottom: 4px; }
.kpi-sub   { font-size: 0.72rem; color: #a0aec0; }
</style>

<?php include __DIR__ . '/../layout/footer.php'; ?>

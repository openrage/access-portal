<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
$hires = (int)($turnoverSummary['total_hires'] ?? 0);
$terms = (int)($turnoverSummary['total_terminations'] ?? 0);
$net   = (int)($turnoverSummary['net_change'] ?? 0);
$pct   = (float)($turnoverSummary['turnover_pct'] ?? 0);
$totalIssues = (int)($complianceSummary['total_issues'] ?? 0);
$outOfComp   = (int)($complianceSummary['out_of_compliance'] ?? 0);
$pending     = (int)($complianceSummary['pending_requests'] ?? 0);
$compRate    = (float)($termMetrics['compliance_rate'] ?? 0);
?>

<div style="display:flex;align-items:center;gap:12px;margin-bottom:8px">
    <a href="/reports" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; Reports</a>
</div>
<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:24px">
    <div>
        <h2 style="margin:0">Executive Summary</h2>
        <p style="margin:4px 0 0;color:#888;font-size:0.88rem">Last 12 months &mdash; <?= htmlspecialchars($dateFrom) ?> to <?= htmlspecialchars($dateTo) ?></p>
    </div>
    <span style="font-size:0.82rem;color:#aaa">Generated <?= date('M j, Y g:i A') ?></span>
</div>

<!-- ── Top KPI Row ──────────────────────────────────────────── -->
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px;margin-bottom:28px">

    <div class="exec-kpi" style="border-top:3px solid #3182ce">
        <div class="exec-kpi-label">Active Headcount</div>
        <div class="exec-kpi-value" style="color:#2d3748"><?= number_format($activeHeadcount) ?></div>
        <div class="exec-kpi-sub">Current employees</div>
    </div>

    <div class="exec-kpi" style="border-top:3px solid <?= $pct >= 20 ? '#e53e3e' : ($pct >= 10 ? '#d69e2e' : '#38a169') ?>">
        <div class="exec-kpi-label">Turnover Rate</div>
        <div class="exec-kpi-value" style="color:<?= $pct >= 20 ? '#c53030' : ($pct >= 10 ? '#d69e2e' : '#276749') ?>"><?= $pct ?>%</div>
        <div class="exec-kpi-sub"><?= $terms ?> terminations</div>
    </div>

    <div class="exec-kpi" style="border-top:3px solid <?= $totalGhosts > 0 ? '#e53e3e' : '#38a169' ?>">
        <div class="exec-kpi-label">Ghost Accounts</div>
        <div class="exec-kpi-value" style="color:<?= $totalGhosts > 0 ? '#c53030' : '#276749' ?>"><?= number_format($totalGhosts) ?></div>
        <div class="exec-kpi-sub"><?= $totalGhosts > 0 ? 'Require action' : 'All clear' ?></div>
    </div>

    <div class="exec-kpi" style="border-top:3px solid <?= $outOfComp > 0 ? '#e53e3e' : '#38a169' ?>">
        <div class="exec-kpi-label">Out of Compliance</div>
        <div class="exec-kpi-value" style="color:<?= $outOfComp > 0 ? '#c53030' : '#276749' ?>"><?= $outOfComp ?></div>
        <div class="exec-kpi-sub">IT SLA breaches</div>
    </div>

    <div class="exec-kpi" style="border-top:3px solid <?= $pending > 0 ? '#d69e2e' : '#38a169' ?>">
        <div class="exec-kpi-label">Pending Requests</div>
        <div class="exec-kpi-value" style="color:<?= $pending > 0 ? '#d69e2e' : '#276749' ?>"><?= $pending ?></div>
        <div class="exec-kpi-sub">Awaiting IT action</div>
    </div>

    <div class="exec-kpi" style="border-top:3px solid <?= $compRate >= 90 ? '#38a169' : ($compRate >= 70 ? '#d69e2e' : '#e53e3e') ?>">
        <div class="exec-kpi-label">Term Compliance</div>
        <div class="exec-kpi-value" style="color:<?= $compRate >= 90 ? '#276749' : ($compRate >= 70 ? '#d69e2e' : '#c53030') ?>"><?= $compRate ?>%</div>
        <div class="exec-kpi-sub">On-time deprovisioning (90d)</div>
    </div>

</div>

<!-- ── Charts Row ───────────────────────────────────────────── -->
<?php if (!empty($hrActivityByMonth) || !empty($turnoverByMonth)): ?>
<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:28px">

    <?php if (!empty($turnoverByMonth)): ?>
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px">
        <div style="font-size:0.9rem;font-weight:600;color:#2d3748;margin-bottom:14px">Turnover Trend (12mo)</div>
        <div style="position:relative;height:180px">
            <canvas id="execTurnoverChart"></canvas>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($hrActivityByMonth)): ?>
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px">
        <div style="font-size:0.9rem;font-weight:600;color:#2d3748;margin-bottom:14px">HR Activity by Month (12mo)</div>
        <div style="position:relative;height:180px">
            <canvas id="execHrChart"></canvas>
        </div>
    </div>
    <?php endif; ?>

</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
(function() {
    var chartDefaults = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'top', labels: { boxWidth: 12, font: { size: 11 } } } },
        scales: {
            x: { grid: { display: false }, ticks: { font: { size: 10 } } },
            y: { beginAtZero: true, ticks: { precision: 0, font: { size: 10 } } }
        }
    };

    <?php if (!empty($turnoverByMonth)): ?>
    new Chart(document.getElementById('execTurnoverChart'), {
        type: 'bar',
        data: {
            labels: <?= json_encode(array_column($turnoverByMonth, 'month_label')) ?>,
            datasets: [
                { label: 'Hires',         data: <?= json_encode(array_map(fn($r) => (int)$r['new_hires'] + (int)$r['rehires'], $turnoverByMonth)) ?>, backgroundColor: '#68d391', borderColor: '#38a169', borderWidth: 1 },
                { label: 'Terminations',  data: <?= json_encode(array_map(fn($r) => (int)$r['terminations'], $turnoverByMonth)) ?>,                   backgroundColor: '#fc8181', borderColor: '#e53e3e', borderWidth: 1 }
            ]
        },
        options: chartDefaults
    });
    <?php endif; ?>

    <?php if (!empty($hrActivityByMonth)): ?>
    new Chart(document.getElementById('execHrChart'), {
        type: 'bar',
        data: {
            labels: <?= json_encode(array_column($hrActivityByMonth, 'month_label')) ?>,
            datasets: [
                { label: 'Hires',        data: <?= json_encode(array_map(fn($r) => (int)$r['new_hires'] + (int)$r['rehires'], $hrActivityByMonth)) ?>, backgroundColor: '#68d391', borderColor: '#38a169', borderWidth: 1 },
                { label: 'Terminations', data: <?= json_encode(array_map(fn($r) => (int)$r['terminations'], $hrActivityByMonth)) ?>,                   backgroundColor: '#fc8181', borderColor: '#e53e3e', borderWidth: 1 },
                { label: 'Transfers',    data: <?= json_encode(array_map(fn($r) => (int)$r['transfers'], $hrActivityByMonth)) ?>,                       backgroundColor: '#90cdf4', borderColor: '#3182ce', borderWidth: 1 }
            ]
        },
        options: chartDefaults
    });
    <?php endif; ?>
})();
</script>
<?php endif; ?>

<!-- ── Three-column detail row ──────────────────────────────── -->
<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:20px;margin-bottom:28px">

    <!-- Workforce Summary -->
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px">
        <div style="font-size:0.9rem;font-weight:600;color:#2d3748;margin-bottom:14px">Workforce (12mo)</div>
        <?php
        $wfRows = [
            ['New Hires',      $turnoverSummary['new_hires']         ?? 0, '#276749'],
            ['Rehires',        $turnoverSummary['rehires']           ?? 0, '#2b6cb0'],
            ['Terminations',   $turnoverSummary['total_terminations'] ?? 0, '#c53030'],
            ['Transfers (90d)', $movSummary['transfers']             ?? 0, '#6b46c1'],
        ];
        foreach ($wfRows as [$label, $val, $color]):
        ?>
        <div style="display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid #f7fafc">
            <span style="font-size:0.85rem;color:#555"><?= $label ?></span>
            <span style="font-weight:700;font-size:1rem;color:<?= $color ?>"><?= number_format((int)$val) ?></span>
        </div>
        <?php endforeach; ?>
        <div style="margin-top:10px">
            <a href="/reports/turnover" style="font-size:0.8rem;color:#3182ce;text-decoration:none">View Turnover Report &rsaquo;</a>
        </div>
    </div>

    <!-- HR Compliance -->
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px">
        <div style="font-size:0.9rem;font-weight:600;color:#2d3748;margin-bottom:14px">HR Compliance</div>
        <?php
        $hrRows = [
            ['No Job Codes',     $complianceSummary['no_job_codes']      ?? 0, '#d69e2e'],
            ['No Prox Card',     $complianceSummary['no_prox_card']      ?? 0, '#d69e2e'],
            ['No Department',    $complianceSummary['no_department']      ?? 0, '#d69e2e'],
            ['Out of Compliance',$complianceSummary['out_of_compliance']  ?? 0, '#c53030'],
            ['Never Started',    $complianceSummary['never_started']      ?? 0, '#c53030'],
        ];
        foreach ($hrRows as [$label, $val, $color]):
            $isOk = (int)$val === 0;
        ?>
        <div style="display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid #f7fafc">
            <span style="font-size:0.85rem;color:#555"><?= $label ?></span>
            <span style="font-weight:700;font-size:1rem;color:<?= $isOk ? '#38a169' : $color ?>"><?= number_format((int)$val) ?></span>
        </div>
        <?php endforeach; ?>
        <div style="margin-top:10px">
            <a href="/reports/hr-compliance" style="font-size:0.8rem;color:#3182ce;text-decoration:none">View HR Compliance &rsaquo;</a>
        </div>
    </div>

    <!-- Access / Ghost -->
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px">
        <div style="font-size:0.9rem;font-weight:600;color:#2d3748;margin-bottom:14px">Access Control</div>
        <?php
        $totalRecon = array_sum(array_column($reconSummary, 'total'));
        $totalMatched = array_sum(array_column($reconSummary, 'matched'));
        $accessRows = [
            ['Ghost Accounts',      $totalGhosts,                                          $totalGhosts > 0 ? '#c53030' : '#38a169'],
            ['Recon Records',       $totalRecon,                                            '#2d3748'],
            ['Term Compliance',     ($termMetrics['compliance_rate'] ?? 0) . '%',           (float)($termMetrics['compliance_rate'] ?? 0) >= 90 ? '#38a169' : '#c53030'],
            ['Manual Interventions',$termMetrics['manual_links']  ?? 0,                    '#718096'],
            ['Anniv. Next 30d',     $upcomingAnn['next_30'] ?? 0,                          (int)($upcomingAnn['next_30'] ?? 0) > 0 ? '#d69e2e' : '#38a169'],
        ];
        foreach ($accessRows as [$label, $val, $color]):
        ?>
        <div style="display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid #f7fafc">
            <span style="font-size:0.85rem;color:#555"><?= $label ?></span>
            <span style="font-weight:700;font-size:1rem;color:<?= $color ?>"><?= is_string($val) ? htmlspecialchars($val) : number_format((int)$val) ?></span>
        </div>
        <?php endforeach; ?>
        <div style="margin-top:10px;display:flex;gap:12px">
            <a href="/reports/ghost-access" style="font-size:0.8rem;color:#3182ce;text-decoration:none">Ghost Access &rsaquo;</a>
            <a href="/reports/reconciliation" style="font-size:0.8rem;color:#3182ce;text-decoration:none">Reconciliation &rsaquo;</a>
        </div>
    </div>

</div>

<!-- ── Reconciliation Snapshot ──────────────────────────────── -->
<?php if (!empty($reconSummary)): ?>
<div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px;margin-bottom:28px">
    <div style="font-size:0.9rem;font-weight:600;color:#2d3748;margin-bottom:14px">Reconciliation Snapshot by Source System</div>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>Source System</th>
                    <th style="text-align:right">Total</th>
                    <th style="text-align:right">Matched</th>
                    <th style="text-align:right">Correct</th>
                    <th style="text-align:right">Ghosts</th>
                    <th style="text-align:right">Issues</th>
                    <th style="text-align:right">Manual</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reconSummary as $row): ?>
                <tr>
                    <td><strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', $row['source_system']))) ?></strong></td>
                    <td style="text-align:right"><?= number_format((int)$row['total']) ?></td>
                    <td style="text-align:right"><?= number_format((int)$row['matched']) ?></td>
                    <td style="text-align:right"><span class="badge badge-success"><?= number_format((int)$row['correct']) ?></span></td>
                    <td style="text-align:right">
                        <?php if ((int)$row['ghost'] > 0): ?>
                        <span class="badge badge-danger"><?= number_format((int)$row['ghost']) ?></span>
                        <?php else: ?><span style="color:#ccc">0</span><?php endif; ?>
                    </td>
                    <td style="text-align:right">
                        <?php if ((int)$row['access_issues'] > 0): ?>
                        <span class="badge badge-warning"><?= number_format((int)$row['access_issues']) ?></span>
                        <?php else: ?><span style="color:#ccc">0</span><?php endif; ?>
                    </td>
                    <td style="text-align:right"><?= number_format((int)$row['manually_linked']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- ── Quick Links ──────────────────────────────────────────── -->
<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px 20px">
    <div style="font-size:0.82rem;font-weight:600;color:#718096;text-transform:uppercase;letter-spacing:0.05em;margin-bottom:12px">Jump to Full Reports</div>
    <div style="display:flex;flex-wrap:wrap;gap:8px">
        <?php
        $quickLinks = [
            ['/reports/turnover',         'Turnover'],
            ['/reports/hr-activity',      'HR Activity'],
            ['/reports/hr-compliance',    'HR Compliance'],
            ['/reports/employee-movement','Employee Movement'],
            ['/reports/compliance',       'Ghost Compliance'],
            ['/reports/ghost-access',     'Ghost Access'],
            ['/reports/reconciliation',   'Reconciliation'],
            ['/reports/access-matrix',    'Access Matrix'],
            ['/reports/audit-trail',      'Audit Trail'],
        ];
        foreach ($quickLinks as [$url, $label]):
        ?>
        <a href="<?= $url ?>" style="padding:5px 14px;background:#fff;border:1px solid #ddd;border-radius:6px;font-size:0.83rem;color:#2b6cb0;text-decoration:none">
            <?= $label ?>
        </a>
        <?php endforeach; ?>
    </div>
</div>

<style>
.exec-kpi {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 16px;
    text-align: center;
}
.exec-kpi-label { font-size: 0.75rem; color: #718096; margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.04em; }
.exec-kpi-value { font-size: 1.8rem; font-weight: 700; line-height: 1; margin-bottom: 4px; }
.exec-kpi-sub   { font-size: 0.72rem; color: #a0aec0; }
</style>

<?php include __DIR__ . '/../layout/footer.php'; ?>

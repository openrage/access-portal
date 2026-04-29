<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
$riskMeta = [
    'critical' => ['#742a2a', '#fff5f5', '#fc8181', 'Critical'],
    'high'     => ['#7b341e', '#fffaf0', '#f6ad55', 'High'],
    'medium'   => ['#744210', '#fffff0', '#f6e05e', 'Medium'],
    'low'      => ['#276749', '#f0fff4', '#9ae6b4', 'Low'],
];
$totalGhosts    = (int)($ghostSummary['total_ghosts']     ?? 0);
$avgDays        = (int)($ghostSummary['avg_days_overdue'] ?? 0);
$maxDays        = (int)($ghostSummary['max_days_overdue'] ?? 0);
$byConnector    = $ghostSummary['by_connector'] ?? [];
$compRate       = $metrics['compliance_rate']        ?? null;
$completionRate = $metrics['completion_rate']        ?? 0;
$overdueCount   = (int)($metrics['overdue']          ?? 0);
$totalTerms     = (int)($metrics['total_terminations'] ?? 0);
$manualRate     = $metrics['manual_intervention_rate'] ?? 0;
$periodDays     = (int)($metrics['period_days']        ?? 90);
$criticalCount  = count(array_filter($ghosts, fn($r) => $r['risk_level'] === 'critical'));
$highCount      = count(array_filter($ghosts, fn($r) => $r['risk_level'] === 'high'));
?>

<div style="display:flex;align-items:center;gap:12px;margin-bottom:8px">
    <a href="/reports" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; Reports</a>
</div>
<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <div>
        <h2 style="margin:0">Ghost Access &amp; Compliance Dashboard</h2>
        <p style="margin:4px 0 0;color:#888;font-size:0.88rem">
            Terminated employees with active system logins — compliance metrics and remediation tracking.
        </p>
    </div>
    <a href="/reports/compliance/export?<?= htmlspecialchars(http_build_query($filters)) ?>"
       class="btn btn-export">Export CSV</a>
</div>

<!-- ── Priority Banner ─────────────────────────────────────── -->
<?php if ($totalGhosts > 0): ?>
<div style="background:#fff5f5;border:1px solid #feb2b2;border-left:5px solid #e53e3e;border-radius:8px;padding:14px 18px;margin-bottom:24px;display:flex;align-items:center;gap:14px">
    <span style="font-size:1.6rem">&#9888;</span>
    <div>
        <strong style="color:#c53030;font-size:1rem">
            <?= $totalGhosts ?> terminated employee<?= $totalGhosts !== 1 ? 's' : '' ?> with active system access
        </strong>
        <?php if ($criticalCount > 0): ?>
        <span style="display:inline-block;background:#e53e3e;color:#fff;font-size:0.75rem;font-weight:700;padding:1px 8px;border-radius:10px;margin-left:10px">
            <?= $criticalCount ?> CRITICAL
        </span>
        <?php endif; ?>
        <div style="color:#742a2a;font-size:0.85rem;margin-top:3px">
            These accounts must be reviewed and revoked immediately to maintain compliance.
        </div>
    </div>
</div>
<?php else: ?>
<div style="background:#f0fff4;border:1px solid #9ae6b4;border-radius:8px;padding:14px 18px;margin-bottom:24px;display:flex;align-items:center;gap:12px">
    <span style="font-size:1.4rem">&#10003;</span>
    <strong style="color:#276749">No ghost access detected — all terminated employees have been fully deprovisioned.</strong>
</div>
<?php endif; ?>

<!-- ── Section: Ghost Access Summary ──────────────────────── -->
<h3 style="font-size:0.95rem;font-weight:700;color:#2d3748;text-transform:uppercase;letter-spacing:0.05em;margin:0 0 12px">
    Ghost Access Summary
</h3>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-bottom:28px">

    <!-- Total Ghosts -->
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px 20px;border-left:4px solid <?= $totalGhosts > 0 ? '#e53e3e' : '#38a169' ?>">
        <div style="font-size:0.78rem;font-weight:600;color:#718096;text-transform:uppercase;letter-spacing:0.05em;margin-bottom:6px">Total Ghosts</div>
        <div style="font-size:2.2rem;font-weight:700;color:<?= $totalGhosts > 0 ? '#c53030' : '#276749' ?>;line-height:1"><?= $totalGhosts ?></div>
        <?php if ($totalGhosts > 0): ?>
        <div style="font-size:0.78rem;color:#a0aec0;margin-top:6px">
            <?php if ($criticalCount > 0): ?><span style="color:#c53030;font-weight:600"><?= $criticalCount ?> critical</span><?php endif; ?>
            <?php if ($highCount > 0): ?><span style="color:#dd6b20;font-weight:600;<?= $criticalCount > 0 ? 'margin-left:6px' : '' ?>"><?= $highCount ?> high</span><?php endif; ?>
            <?php if ($criticalCount === 0 && $highCount === 0): ?><span style="color:#d69e2e">Review recommended</span><?php endif; ?>
        </div>
        <?php else: ?>
        <div style="font-size:0.78rem;color:#68d391;margin-top:6px">All clear</div>
        <?php endif; ?>
    </div>

    <!-- Avg Days Since Termination -->
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px 20px;border-left:4px solid <?= $avgDays >= 30 ? '#e53e3e' : ($avgDays >= 7 ? '#dd6b20' : '#e2e8f0') ?>">
        <div style="font-size:0.78rem;font-weight:600;color:#718096;text-transform:uppercase;letter-spacing:0.05em;margin-bottom:6px">Avg Days Overdue</div>
        <div style="font-size:2.2rem;font-weight:700;color:<?= $avgDays >= 30 ? '#c53030' : ($avgDays >= 7 ? '#c05621' : '#4a5568') ?>;line-height:1">
            <?= $totalGhosts > 0 ? $avgDays : '—' ?>
        </div>
        <div style="font-size:0.78rem;color:#a0aec0;margin-top:6px">days since termination</div>
    </div>

    <!-- Max Days Since Termination -->
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px 20px;border-left:4px solid <?= $maxDays >= 90 ? '#742a2a' : ($maxDays >= 30 ? '#e53e3e' : '#e2e8f0') ?>">
        <div style="font-size:0.78rem;font-weight:600;color:#718096;text-transform:uppercase;letter-spacing:0.05em;margin-bottom:6px">Max Days Overdue</div>
        <div style="font-size:2.2rem;font-weight:700;color:<?= $maxDays >= 90 ? '#742a2a' : ($maxDays >= 30 ? '#c53030' : '#4a5568') ?>;line-height:1">
            <?= $totalGhosts > 0 ? $maxDays : '—' ?>
        </div>
        <div style="font-size:0.78rem;color:#a0aec0;margin-top:6px">longest outstanding</div>
    </div>

    <!-- Breakdown by Connector -->
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px 20px;grid-column:span 1">
        <div style="font-size:0.78rem;font-weight:600;color:#718096;text-transform:uppercase;letter-spacing:0.05em;margin-bottom:10px">By Connector</div>
        <?php if (!empty($byConnector)): ?>
        <div style="display:flex;flex-direction:column;gap:6px">
            <?php foreach ($byConnector as $c): ?>
            <div style="display:flex;justify-content:space-between;align-items:center">
                <span style="font-size:0.82rem;color:#4a5568">
                    <?= htmlspecialchars(ucwords(str_replace('_', ' ', $c['source_system']))) ?>
                </span>
                <span style="background:#fff5f5;color:#c53030;border:1px solid #feb2b2;border-radius:10px;font-size:0.75rem;font-weight:700;padding:1px 8px">
                    <?= $c['ghost_count'] ?>
                </span>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div style="font-size:0.85rem;color:#a0aec0">No connectors affected</div>
        <?php endif; ?>
    </div>
</div>

<!-- ── Section: Compliance Metrics ────────────────────────── -->
<h3 style="font-size:0.95rem;font-weight:700;color:#2d3748;text-transform:uppercase;letter-spacing:0.05em;margin:0 0 12px">
    Compliance Metrics
    <span style="font-size:0.75rem;font-weight:400;color:#a0aec0;text-transform:none;letter-spacing:0">
        — last <?= $periodDays ?> days, <?= $totalTerms ?> termination<?= $totalTerms !== 1 ? 's' : '' ?> processed
    </span>
</h3>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin-bottom:28px">

    <!-- Termination Compliance Rate -->
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px 20px">
        <div style="font-size:0.78rem;font-weight:600;color:#718096;text-transform:uppercase;letter-spacing:0.05em;margin-bottom:6px">
            Completed On-Time Rate
        </div>
        <?php
            $cr = $compRate;
            $crColor = $cr === null ? '#a0aec0' : ($cr >= 90 ? '#276749' : ($cr >= 70 ? '#c05621' : '#c53030'));
        ?>
        <div style="font-size:2.2rem;font-weight:700;color:<?= $crColor ?>;line-height:1">
            <?= $cr !== null ? $cr . '%' : '—' ?>
        </div>
        <div style="font-size:0.78rem;color:#a0aec0;margin-top:6px">
            of completed terminations finished before deadline
        </div>
        <!-- Mini progress bar -->
        <?php if ($cr !== null): ?>
        <div style="margin-top:10px;height:5px;background:#e2e8f0;border-radius:3px;overflow:hidden">
            <div style="height:100%;width:<?= min(100, $cr) ?>%;background:<?= $crColor ?>;border-radius:3px;transition:width 0.3s"></div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Overdue Terminations -->
    <div style="background:#fff;border:1px solid <?= $overdueCount > 0 ? '#fed7d7' : '#e2e8f0' ?>;border-radius:10px;padding:18px 20px;border-left:4px solid <?= $overdueCount > 0 ? '#e53e3e' : '#e2e8f0' ?>">
        <div style="font-size:0.78rem;font-weight:600;color:#718096;text-transform:uppercase;letter-spacing:0.05em;margin-bottom:6px">Overdue Terminations</div>
        <div style="font-size:2.2rem;font-weight:700;color:<?= $overdueCount > 0 ? '#c53030' : '#276749' ?>;line-height:1"><?= $overdueCount ?></div>
        <div style="font-size:0.78rem;color:#a0aec0;margin-top:6px">
            <?= (int)($metrics['out_of_compliance'] ?? 0) ?> out of compliance
            &middot; <?= (int)($metrics['never_started'] ?? 0) ?> never started
        </div>
        <?php if ($overdueCount > 0): ?>
        <a href="/reports/hr-compliance?tab=out_of_compliance" style="display:inline-block;margin-top:8px;font-size:0.8rem;color:#c53030;font-weight:600">
            View in HR Compliance &#8594;
        </a>
        <?php endif; ?>
    </div>

    <!-- Manual Intervention Rate -->
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px 20px">
        <div style="font-size:0.78rem;font-weight:600;color:#718096;text-transform:uppercase;letter-spacing:0.05em;margin-bottom:6px">Manual Intervention Rate</div>
        <div style="font-size:2.2rem;font-weight:700;color:<?= $manualRate >= 30 ? '#c05621' : '#4a5568' ?>;line-height:1">
            <?= $manualRate ?>%
        </div>
        <div style="font-size:0.78rem;color:#a0aec0;margin-top:6px">
            <?= (int)($metrics['manual_links'] ?? 0) ?> of <?= (int)($metrics['total_links'] ?? 0) ?> terminated accounts manually linked
        </div>
    </div>

    <!-- Completion Rate -->
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px 20px">
        <div style="font-size:0.78rem;font-weight:600;color:#718096;text-transform:uppercase;letter-spacing:0.05em;margin-bottom:6px">Termination Completion Rate</div>
        <?php $compColor = $completionRate >= 90 ? '#276749' : ($completionRate >= 70 ? '#c05621' : '#c53030'); ?>
        <div style="font-size:2.2rem;font-weight:700;color:<?= $compColor ?>;line-height:1"><?= $completionRate ?>%</div>
        <div style="font-size:0.78rem;color:#a0aec0;margin-top:6px">
            <?= (int)($metrics['completed'] ?? 0) ?> of <?= $totalTerms ?> completed
        </div>
        <div style="margin-top:10px;height:5px;background:#e2e8f0;border-radius:3px;overflow:hidden">
            <div style="height:100%;width:<?= min(100, $completionRate) ?>%;background:<?= $compColor ?>;border-radius:3px"></div>
        </div>
    </div>
</div>

<!-- ── Section: Ghost Access Detail Table ─────────────────── -->
<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:12px">
    <h3 style="font-size:0.95rem;font-weight:700;color:#2d3748;text-transform:uppercase;letter-spacing:0.05em;margin:0">
        Terminated Employees with Active Access
        <?php if (!empty($ghosts)): ?>
        <span style="font-size:0.8rem;font-weight:400;color:#a0aec0;text-transform:none;letter-spacing:0;margin-left:6px"><?= count($ghosts) ?> record<?= count($ghosts) !== 1 ? 's' : '' ?></span>
        <?php endif; ?>
    </h3>
</div>

<!-- ── Source Filter Chips ─────────────────────────────────── -->
<?php if (!empty($systems)): ?>
<div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px">
    <a href="/reports/compliance?<?= htmlspecialchars(http_build_query(array_diff_key($filters, ['source_system' => '']))) ?>"
       class="compliance-chip <?= empty($filters['source_system']) ? 'active' : '' ?>">
        All Systems <strong><?= count($ghosts) + (empty($filters['source_system']) ? 0 : 0) ?></strong>
    </a>
    <?php foreach ($byConnector as $c): ?>
    <a href="/reports/compliance?<?= htmlspecialchars(http_build_query(array_merge($filters, ['source_system' => $c['source_system']]))) ?>"
       class="compliance-chip <?= ($filters['source_system'] ?? '') === $c['source_system'] ? 'active' : '' ?>">
        <?= htmlspecialchars(ucwords(str_replace('_', ' ', $c['source_system']))) ?>
        <strong><?= $c['ghost_count'] ?></strong>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ── Filter Bar ──────────────────────────────────────────── -->
<form method="GET" action="/reports/compliance" style="margin-bottom:16px">
    <?php if (!empty($filters['source_system'])): ?>
    <input type="hidden" name="source_system" value="<?= htmlspecialchars($filters['source_system']) ?>">
    <?php endif; ?>
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end">
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">Search</label>
            <input type="text" name="search" value="<?= htmlspecialchars($filters['search'] ?? '') ?>"
                   placeholder="Name or badge…"
                   style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem;width:200px">
        </div>
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">Min Days Overdue</label>
            <select name="min_days" style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem">
                <option value="">Any</option>
                <option value="1"   <?= ($filters['min_days'] ?? '') == 1   ? 'selected' : '' ?>>1+ day</option>
                <option value="8"   <?= ($filters['min_days'] ?? '') == 8   ? 'selected' : '' ?>>8+ days (medium+)</option>
                <option value="31"  <?= ($filters['min_days'] ?? '') == 31  ? 'selected' : '' ?>>31+ days (high+)</option>
                <option value="90"  <?= ($filters['min_days'] ?? '') == 90  ? 'selected' : '' ?>>90+ days (critical)</option>
            </select>
        </div>
        <button type="submit" class="btn btn-transfer" style="padding:7px 16px">Filter</button>
        <?php if (!empty(array_filter($filters))): ?>
        <a href="/reports/compliance" class="btn btn-secondary" style="padding:7px 16px">Clear</a>
        <?php endif; ?>
    </div>
</form>

<!-- ── Results Table ──────────────────────────────────────── -->
<?php if (!empty($ghosts)): ?>
<div class="table-wrapper">
    <table style="min-width:800px">
        <thead>
            <tr>
                <th>Person</th>
                <th style="width:110px">Badge #</th>
                <th style="width:130px">Termination Date</th>
                <th>Active Systems</th>
                <th style="width:110px;text-align:right">Days Overdue</th>
                <th style="width:100px;text-align:center">Risk Level</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($ghosts as $r):
                $risk        = $r['risk_level'];
                [$textColor, $bgColor, $borderColor, $riskLabel] = $riskMeta[$risk];
                $rowBg = $risk === 'critical' ? '#fff5f5' : ($risk === 'high' ? '#fffaf0' : '#fff');
            ?>
            <tr style="background:<?= $rowBg ?>">
                <td>
                    <div style="font-weight:600;font-size:0.9rem">
                        <?= htmlspecialchars($r['last_name'] . ', ' . $r['first_name']) ?>
                    </div>
                </td>
                <td style="font-size:0.85rem;color:#555;font-family:monospace">
                    <?= htmlspecialchars($r['badge_number']) ?>
                </td>
                <td style="font-size:0.85rem;color:#555;white-space:nowrap">
                    <?= htmlspecialchars((string)($r['termination_date'] ?? '—')) ?>
                </td>
                <td>
                    <div style="display:flex;flex-wrap:wrap;gap:5px">
                        <?php foreach ($r['active_systems'] as $sys): ?>
                        <span style="background:#ebf4ff;color:#2b6cb0;border:1px solid #bee3f8;border-radius:10px;font-size:0.72rem;padding:1px 8px;white-space:nowrap">
                            <?= htmlspecialchars(ucwords(str_replace('_', ' ', $sys))) ?>
                        </span>
                        <?php endforeach; ?>
                    </div>
                </td>
                <td style="text-align:right;font-weight:700;font-size:0.9rem;color:<?= $textColor ?>">
                    <?= (int)($r['days_overdue'] ?? 0) ?>
                </td>
                <td style="text-align:center">
                    <span style="background:<?= $bgColor ?>;color:<?= $textColor ?>;border:1px solid <?= $borderColor ?>;border-radius:10px;font-size:0.72rem;font-weight:700;padding:2px 10px;white-space:nowrap;text-transform:uppercase;letter-spacing:0.03em">
                        <?= $riskLabel ?>
                    </span>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php elseif (!empty(array_filter($filters))): ?>
<div style="text-align:center;padding:60px 20px;color:#999;background:#fff;border:1px solid #e2e8f0;border-radius:8px">
    No records match the current filters.
    <a href="/reports/compliance" style="display:inline-block;margin-top:10px;color:#3182ce">Clear filters</a>
</div>
<?php else: ?>
<div style="text-align:center;padding:60px 20px;background:#f0fff4;border:1px solid #9ae6b4;border-radius:8px">
    <div style="font-size:2rem;margin-bottom:8px">&#10003;</div>
    <strong style="color:#276749">No terminated employees with active access found.</strong>
</div>
<?php endif; ?>

<style>
.compliance-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 12px;
    border-radius: 20px;
    border: 1px solid #e2e8f0;
    background: #f7fafc;
    font-size: 0.83rem;
    color: #4a5568;
    text-decoration: none;
    transition: background 0.1s, border-color 0.1s;
}
.compliance-chip:hover {
    background: #edf2f7;
    border-color: #cbd5e0;
    color: #2d3748;
    text-decoration: none;
}
.compliance-chip.active {
    background: #e53e3e;
    border-color: #c53030;
    color: #fff;
}
.compliance-chip.active strong { color: #fff; }
</style>

<?php include __DIR__ . '/../layout/footer.php'; ?>

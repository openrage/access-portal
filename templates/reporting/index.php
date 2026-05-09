<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
$user    = \App\Security\Session::user();
$isAdmin = in_array('admin', $user['roles'] ?? [], true);
$isHr    = in_array('hr', $user['roles'] ?? [], true);

$totalReconRecords = array_sum(array_column($reconSummary, 'total'));
$totalGhostCount   = array_sum(array_column($reconSummary, 'ghost'));
$totalIssues       = array_sum(array_column($reconSummary, 'access_issues'));
$hires = (int)($turnoverSummary['total_hires'] ?? 0);
$terms = (int)($turnoverSummary['total_terminations'] ?? 0);
?>

<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <h2 style="margin:0">Reports</h2>
    <span style="color:#888;font-size:0.88rem">Select a report to view details and export</span>
</div>

<!-- Executive Summary shortcut -->
<a href="/reports/executive" style="display:flex;align-items:center;gap:14px;background:linear-gradient(135deg,#2b6cb0,#2c5282);border-radius:10px;padding:18px 22px;text-decoration:none;color:#fff;margin-bottom:28px">
    <span style="font-size:1.8rem">&#9733;</span>
    <div style="flex:1">
        <div style="font-size:1rem;font-weight:700;margin-bottom:2px">Executive Summary Dashboard</div>
        <div style="font-size:0.83rem;opacity:0.85">One-page overview with charts: headcount, turnover, compliance, and access control KPIs</div>
    </div>
    <span style="font-size:1.4rem;opacity:0.7">&#8250;</span>
</a>

<!-- ============================================================
     SECTION 1 — HR REPORTS
     ============================================================ -->
<div class="report-section">
    <div class="report-section-header">
        <span class="report-section-icon" style="background:#ebf4ff;color:#2b6cb0">&#128101;</span>
        <div>
            <div class="report-section-title">HR Reports</div>
            <div class="report-section-desc">Workforce analytics, turnover trends, and employee milestones</div>
        </div>
    </div>

    <div class="report-cards">

        <!-- Turnover -->
        <a href="/reports/turnover" class="report-card">
            <div class="report-card-icon report-card-icon--blue">&#128202;</div>
            <div class="report-card-body">
                <div class="report-card-title">Turnover Report</div>
                <div class="report-card-desc">
                    Hires, terminations, and net change by period and department.
                    Last 12 months, YTD, or custom date range.
                </div>
                <div class="report-card-stats">
                    <span class="report-stat report-stat--success"><?= $hires ?> hires</span>
                    <?php if ($terms > 0): ?>
                    <span class="report-stat report-stat--danger"><?= $terms ?> terminations</span>
                    <?php endif; ?>
                    <?php if (($turnoverSummary['turnover_pct'] ?? 0) > 0): ?>
                    <span class="report-stat report-stat--muted"><?= $turnoverSummary['turnover_pct'] ?>% turnover rate</span>
                    <?php endif; ?>
                    <span class="report-stat report-stat--muted">Last 12 months</span>
                </div>
            </div>
            <div class="report-card-arrow">&#8250;</div>
        </a>

        <!-- Anniversaries -->
        <a href="/reports/anniversaries" class="report-card">
            <div class="report-card-icon report-card-icon--gold">&#127881;</div>
            <div class="report-card-body">
                <div class="report-card-title">Service Anniversaries</div>
                <div class="report-card-desc">
                    Employees by years of service with upcoming anniversary highlights.
                    Filter by milestone (5, 10, 15, 20+ years) or window (30/60/90 days).
                </div>
                <div class="report-card-stats">
                    <span class="report-stat"><?= number_format($activeHeadcount) ?> active employees</span>
                    <?php if ((int)$upcomingAnn['next_30'] > 0): ?>
                    <span class="report-stat report-stat--danger"><?= $upcomingAnn['next_30'] ?> in next 30 days</span>
                    <?php elseif ((int)$upcomingAnn['next_90'] > 0): ?>
                    <span class="report-stat report-stat--warning"><?= $upcomingAnn['next_90'] ?> in next 90 days</span>
                    <?php else: ?>
                    <span class="report-stat report-stat--muted">No upcoming anniversaries</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="report-card-arrow">&#8250;</div>
        </a>

        <!-- HR Activity -->
        <a href="/reports/hr-activity" class="report-card">
            <div class="report-card-icon report-card-icon--blue">&#128203;</div>
            <div class="report-card-body">
                <div class="report-card-title">HR Activity</div>
                <div class="report-card-desc">
                    Request counts by type and status, monthly trend, average lead time,
                    and a live pending request queue.
                </div>
                <div class="report-card-stats">
                    <?php if ((int)($complianceSummary['pending_requests'] ?? 0) > 0): ?>
                    <span class="report-stat report-stat--danger"><?= $complianceSummary['pending_requests'] ?> pending</span>
                    <?php else: ?>
                    <span class="report-stat report-stat--success">Queue clear</span>
                    <?php endif; ?>
                    <span class="report-stat report-stat--muted">Last 12 months</span>
                </div>
            </div>
            <div class="report-card-arrow">&#8250;</div>
        </a>

        <!-- Employee Movement -->
        <a href="/reports/employee-movement" class="report-card">
            <div class="report-card-icon report-card-icon--purple">&#128260;</div>
            <div class="report-card-body">
                <div class="report-card-title">Employee Movement</div>
                <div class="report-card-desc">
                    Recent transfers, terminations, and rehires. Filter by type, department,
                    date range, or name.
                </div>
                <div class="report-card-stats">
                    <?php if ((int)($movSummary['terminations'] ?? 0) > 0): ?>
                    <span class="report-stat report-stat--danger"><?= $movSummary['terminations'] ?> terms</span>
                    <?php endif; ?>
                    <?php if ((int)($movSummary['transfers'] ?? 0) > 0): ?>
                    <span class="report-stat"><?= $movSummary['transfers'] ?> transfers</span>
                    <?php endif; ?>
                    <span class="report-stat report-stat--muted">Last 90 days</span>
                </div>
            </div>
            <div class="report-card-arrow">&#8250;</div>
        </a>

        <!-- HR Compliance -->
        <a href="/reports/hr-compliance" class="report-card <?= (int)($complianceSummary['total_issues'] ?? 0) > 0 ? 'report-card--priority' : '' ?>"
           style="<?= (int)($complianceSummary['total_issues'] ?? 0) > 0 ? 'border-left-color:#d69e2e' : '' ?>">
            <div class="report-card-icon" style="background:#fffff0;color:#975a16">&#9888;</div>
            <div class="report-card-body">
                <div class="report-card-title">HR Compliance</div>
                <div class="report-card-desc">
                    Active employees with missing job codes, prox cards, or department assignments.
                </div>
                <div class="report-card-stats">
                    <?php if ((int)($complianceSummary['no_job_codes'] ?? 0) > 0): ?>
                    <span class="report-stat report-stat--warning"><?= $complianceSummary['no_job_codes'] ?> no job code</span>
                    <?php endif; ?>
                    <?php if ((int)($complianceSummary['no_prox_card'] ?? 0) > 0): ?>
                    <span class="report-stat report-stat--warning"><?= $complianceSummary['no_prox_card'] ?> no prox card</span>
                    <?php endif; ?>
                    <?php if ((int)($complianceSummary['total_issues'] ?? 0) === 0): ?>
                    <span class="report-stat report-stat--success">All records complete</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="report-card-arrow">&#8250;</div>
        </a>

    </div>
</div>

<!-- ============================================================
     SECTION 2 — COMPLIANCE REPORTS
     ============================================================ -->
<div class="report-section">
    <div class="report-section-header">
        <span class="report-section-icon" style="background:#fff5f5;color:#c53030">&#9876;</span>
        <div>
            <div class="report-section-title">Compliance Reports</div>
            <div class="report-section-desc">Access reconciliation, ghost account detection, and system health</div>
        </div>
    </div>

    <div class="report-cards">

        <!-- Ghost Access -->
        <a href="/reports/ghost-access" class="report-card <?= $totalGhosts > 0 ? 'report-card--priority' : '' ?>">
            <div class="report-card-icon report-card-icon--red">&#9888;</div>
            <div class="report-card-body">
                <div class="report-card-title">Ghost Access Report</div>
                <div class="report-card-desc">
                    High-priority: terminated or unmatched employees with active logins in any connected system.
                </div>
                <div class="report-card-stats">
                    <?php if ($totalGhosts > 0): ?>
                    <span class="report-stat report-stat--danger"><?= $totalGhosts ?> unresolved ghosts</span>
                    <?php foreach ($ghostSummary as $gs): ?>
                    <span class="report-stat report-stat--muted"><?= htmlspecialchars($gs['source_system']) ?>: <?= $gs['ghost_count'] ?></span>
                    <?php endforeach; ?>
                    <?php else: ?>
                    <span class="report-stat report-stat--success">All clear — no ghosts</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="report-card-arrow">&#8250;</div>
        </a>

        <!-- Reconciliation -->
        <a href="/reports/reconciliation" class="report-card">
            <div class="report-card-icon report-card-icon--blue">&#9878;</div>
            <div class="report-card-body">
                <div class="report-card-title">Reconciliation Report</div>
                <div class="report-card-desc">
                    Detailed connector-to-person matching results. Filter by source system,
                    issue type, link status, or free-text search.
                </div>
                <div class="report-card-stats">
                    <span class="report-stat"><?= number_format($totalReconRecords) ?> records</span>
                    <?php if ($totalGhostCount > 0): ?>
                    <span class="report-stat report-stat--danger"><?= $totalGhostCount ?> ghosts</span>
                    <?php endif; ?>
                    <?php if ($totalIssues > 0): ?>
                    <span class="report-stat report-stat--warning"><?= $totalIssues ?> access issues</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="report-card-arrow">&#8250;</div>
        </a>

    </div>
</div>

<!-- ============================================================
     SECTION 3 — SYSTEM REPORTS
     ============================================================ -->
<div class="report-section">
    <div class="report-section-header">
        <span class="report-section-icon" style="background:#f0fff4;color:#276749">&#9881;</span>
        <div>
            <div class="report-section-title">System Reports</div>
            <div class="report-section-desc">Access matrix configuration, job code coverage, and full audit trail</div>
        </div>
    </div>

    <div class="report-cards">

        <!-- Access Matrix Compliance -->
        <a href="/reports/access-matrix" class="report-card">
            <div class="report-card-icon report-card-icon--green">&#9635;</div>
            <div class="report-card-body">
                <div class="report-card-title">Access Matrix Compliance</div>
                <div class="report-card-desc">
                    Job code coverage, system utilization, and per-department compliance scores.
                    Flags unused systems and unconfigured departments.
                </div>
            </div>
            <div class="report-card-arrow">&#8250;</div>
        </a>

        <!-- Audit Trail -->
        <a href="/reports/audit-trail" class="report-card">
            <div class="report-card-icon report-card-icon--gray">&#128196;</div>
            <div class="report-card-body">
                <div class="report-card-title">Audit Trail</div>
                <div class="report-card-desc">
                    Full filterable log of all HR actions, reconciliation events, and admin changes.
                    Filter by user, action, date range, or badge number.
                </div>
            </div>
            <div class="report-card-arrow">&#8250;</div>
        </a>

    </div>
</div>

<!-- ============================================================
     Reconciliation Snapshot (if data exists)
     ============================================================ -->
<?php if (!empty($reconSummary)): ?>
<div style="margin-top:12px">
    <h3 style="font-size:0.95rem;color:#4a5568;margin-bottom:12px;font-weight:600;text-transform:uppercase;letter-spacing:0.05em">
        Reconciliation Snapshot
    </h3>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>Source System</th>
                    <th style="text-align:right">Total</th>
                    <th style="text-align:right">Matched</th>
                    <th style="text-align:right">Correct</th>
                    <th style="text-align:right">Ghosts</th>
                    <th style="text-align:right">Access Issues</th>
                    <th style="text-align:right">Manual</th>
                    <th style="text-align:right">Svc Accounts</th>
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
                    <td style="text-align:right"><?= number_format((int)$row['service_accounts']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<style>
/* ── Section chrome ─── */
.report-section {
    margin-bottom: 32px;
}
.report-section-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 14px;
    padding-bottom: 10px;
    border-bottom: 2px solid #e2e8f0;
}
.report-section-icon {
    font-size: 1.1rem;
    padding: 8px 10px;
    border-radius: 8px;
    flex-shrink: 0;
}
.report-section-title {
    font-size: 1rem;
    font-weight: 700;
    color: #2d3748;
}
.report-section-desc {
    font-size: 0.82rem;
    color: #718096;
    margin-top: 2px;
}

/* ── Report cards ─── */
.report-cards {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
    gap: 12px;
}
.report-card {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 18px;
    text-decoration: none;
    color: inherit;
    transition: box-shadow 0.15s, border-color 0.15s;
}
.report-card:hover {
    box-shadow: 0 4px 14px rgba(0,0,0,0.08);
    border-color: #bbb;
    text-decoration: none;
    color: inherit;
}
.report-card--priority { border-left: 4px solid #e53e3e; }

.report-card-icon {
    font-size: 1.4rem;
    padding: 9px;
    border-radius: 8px;
    flex-shrink: 0;
    line-height: 1;
}
.report-card-icon--blue  { background: #ebf4ff; color: #2b6cb0; }
.report-card-icon--red   { background: #fff5f5; color: #c53030; }
.report-card-icon--green { background: #f0fff4; color: #276749; }
.report-card-icon--gray  { background: #f7fafc; color: #4a5568; }
.report-card-icon--gold   { background: #fffff0; color: #975a16; }
.report-card-icon--purple { background: #faf5ff; color: #6b46c1; }

.report-card-body { flex: 1; min-width: 0; }
.report-card-title {
    font-size: 0.95rem;
    font-weight: 600;
    margin-bottom: 5px;
    color: #1a202c;
}
.report-card-desc {
    font-size: 0.83rem;
    color: #718096;
    line-height: 1.5;
    margin-bottom: 8px;
}
.report-card-stats {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}
.report-stat {
    font-size: 0.76rem;
    padding: 2px 8px;
    border-radius: 10px;
    background: #edf2f7;
    color: #4a5568;
}
.report-stat--danger  { background: #fff5f5; color: #c53030; }
.report-stat--warning { background: #fffff0; color: #975a16; }
.report-stat--success { background: #f0fff4; color: #276749; }
.report-stat--muted   { background: #f7fafc; color: #718096; }

.report-card-arrow {
    font-size: 1.4rem;
    color: #cbd5e0;
    align-self: center;
    flex-shrink: 0;
}
</style>

<?php include __DIR__ . '/../layout/footer.php'; ?>

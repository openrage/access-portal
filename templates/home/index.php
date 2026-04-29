<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
/* ── Helpers ─────────────────────────────────────────────────────────── */
function timeAgo(?string $ts): string {
    if (!$ts) return 'Never';
    $diff = max(0, time() - strtotime($ts));
    if ($diff < 60)     return 'Just now';
    if ($diff < 3600)   return round($diff / 60) . 'm ago';
    if ($diff < 86400)  return round($diff / 3600) . 'h ago';
    if ($diff < 604800) return round($diff / 86400) . 'd ago';
    return date('M j', strtotime($ts));
}

$requestTypeLabels = [
    'new_hire'    => 'New Hire',
    'transfer'    => 'Transfer',
    'termination' => 'Termination',
    'rehire'      => 'Rehire',
];

$auditActionLabels = [
    'new_hire'                              => ['New Hire',           'action-hr'],
    'transfer'                              => ['Transfer',            'action-hr'],
    'termination'                           => ['Termination',         'action-hr'],
    'rehire'                                => ['Rehire',              'action-hr'],
    'update_access_matrix'                  => ['Matrix Updated',      'action-admin'],
    'create_system'                         => ['System Created',       'action-system'],
    'update_system'                         => ['System Updated',       'action-system'],
    'delete_system'                         => ['System Deleted',       'action-system'],
    'create_job_code'                       => ['Job Code Created',     'action-system'],
    'update_job_code'                       => ['Job Code Updated',     'action-system'],
    'delete_job_code'                       => ['Job Code Deleted',     'action-system'],
    'create_department'                     => ['Dept Created',         'action-system'],
    'update_department'                     => ['Dept Updated',         'action-system'],
    'delete_department'                     => ['Dept Deleted',         'action-system'],
    'reconciliation_link_manual'            => ['Manual Link',          'action-recon'],
    'reconciliation_bulk_link_manual'       => ['Bulk Link',            'action-recon'],
    'reconciliation_unlink_manual'          => ['Unlink',               'action-recon'],
    'reconciliation_mark_service_account'   => ['Mark Svc Acct',        'action-recon'],
    'reconciliation_unmark_service_account' => ['Unmark Svc Acct',      'action-recon'],
    'reconciliation_started'                => ['Recon Started',         'action-recon'],
    'reconciliation_completed'              => ['Recon Completed',       'action-recon'],
    'run_connector'                         => ['Connector Run',         'action-admin'],
];
?>

<!-- ── Welcome header ─────────────────────────────────────────────────── -->
<div class="dash-welcome">
    Welcome back, <?= htmlspecialchars($user['displayname'] ?? $user['username'] ?? 'User') ?>!
    <?php if ($isAdmin): ?>
        <span class="role-badge role-badge-admin">Admin</span>
    <?php elseif ($isHr): ?>
        <span class="role-badge role-badge-hr">HR</span>
    <?php endif; ?>
</div>

<!-- ── Module Widgets ─────────────────────────────────────────────────── -->
<?php
$moduleWidgets = class_exists('\\App\\Core\\ModuleEngine')
    ? \App\Core\ModuleEngine::registry()->getWidgets('home', $user['roles'] ?? [])
    : [];
if (!empty($moduleWidgets)):
?>
<section class="dash-section">
    <h3 class="dash-section-title">Modules</h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:14px">
    <?php foreach ($moduleWidgets as $w): ?>
        <?php
        try {
            $html = (string) call_user_func($w['render']);
        } catch (\Throwable $e) {
            error_log("Widget {$w['key']} from module {$w['module']} failed: " . $e->getMessage());
            $html = '<div style="color:#c53030;font-size:0.82rem">Widget &quot;' . htmlspecialchars($w['key']) . '&quot; failed to render.</div>';
        }
        ?>
        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:14px"><?= $html ?></div>
    <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- ── People overview (all users) ───────────────────────────────────── -->
<section class="dash-section">
    <h3 class="dash-section-title">People</h3>
    <div class="kpi-grid" style="grid-template-columns: repeat(auto-fill, minmax(160px, 1fr))">
        <a href="/people" class="kpi-card kpi-success">
            <div class="kpi-value"><?= number_format($activePeopleCount) ?></div>
            <div class="kpi-label">Active Employees</div>
        </a>
        <a href="/hr/terminated-people" class="kpi-card kpi-muted">
            <div class="kpi-value"><?= number_format($terminatedCount) ?></div>
            <div class="kpi-label">Terminated</div>
        </a>
        <?php if ($isHr): ?>
        <a href="/hr/new-hire" class="kpi-card">
            <div class="kpi-value"><?= $requestTypeCounts['new_hire'] ?></div>
            <div class="kpi-label">New Hires (30d)</div>
        </a>
        <a href="/hr/requests" class="kpi-card">
            <div class="kpi-value"><?= $requestTypeCounts['transfer'] ?></div>
            <div class="kpi-label">Transfers (30d)</div>
        </a>
        <a href="/hr/requests" class="kpi-card">
            <div class="kpi-value"><?= $requestTypeCounts['termination'] ?></div>
            <div class="kpi-label">Terminations (30d)</div>
        </a>
        <?php if ($requestTypeCounts['rehire'] > 0): ?>
        <a href="/hr/requests" class="kpi-card kpi-info">
            <div class="kpi-value"><?= $requestTypeCounts['rehire'] ?></div>
            <div class="kpi-label">Rehires (30d)</div>
        </a>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php if ($isHr && !empty($departmentBreakdown)): ?>
    <div style="margin-top:16px">
        <div style="font-size:0.8rem;font-weight:600;color:#6c757d;text-transform:uppercase;letter-spacing:0.05em;margin-bottom:8px">
            Active Employees by Department
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
            <?php foreach ($departmentBreakdown as $drow):
                $isUnassigned = ($drow['department_name'] === '(Unassigned)');
            ?>
            <a href="<?= $isUnassigned ? '/people' : '/admin/departments' ?>"
               style="background:white;border-radius:6px;padding:7px 14px;box-shadow:0 1px 4px rgba(0,0,0,0.07);
                      text-decoration:none;color:inherit;display:flex;align-items:center;gap:10px;
                      border-left:3px solid <?= $isUnassigned ? '#adb5bd' : '#1a3c6e' ?>">
                <span style="font-weight:700;font-size:1.05rem;color:<?= $isUnassigned ? '#6c757d' : '#1a3c6e' ?>">
                    <?= (int)$drow['people_count'] ?>
                </span>
                <span style="font-size:0.85rem;color:#555"><?= htmlspecialchars($drow['department_name']) ?></span>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</section>

<!-- ── HR Activity ────────────────────────────────────────────────────── -->
<?php if ($isHr): ?>
<section class="dash-section">
    <h3 class="dash-section-title">
        Recent HR Activity
        <a href="/hr/requests" class="section-link">View all requests →</a>
    </h3>

    <?php if (!empty($recentRequests)): ?>
    <div class="table-wrapper" style="margin-bottom:0">
        <table class="table-compact">
            <thead>
                <tr>
                    <th style="width:50px">#</th>
                    <th style="width:110px">Type</th>
                    <th>Name</th>
                    <th style="width:100px">Badge</th>
                    <th style="width:110px">Date</th>
                    <th style="width:90px">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentRequests as $r): ?>
                    <tr>
                        <td style="color:#aaa"><?= (int)$r['request_id'] ?></td>
                        <td>
                            <?php
                            $rt = $r['request_type'] ?? '';
                            $rtClass = match($rt) {
                                'new_hire'    => 'badge-success',
                                'transfer'    => 'badge-info',
                                'termination' => 'badge-danger',
                                'rehire'      => 'badge-purple',
                                default       => 'badge-secondary',
                            };
                            ?>
                            <span class="badge <?= $rtClass ?>">
                                <?= htmlspecialchars($requestTypeLabels[$rt] ?? $rt) ?>
                            </span>
                        </td>
                        <td><strong><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></strong></td>
                        <td style="color:#555"><?= htmlspecialchars((string)($r['badge_number'] ?? '')) ?></td>
                        <td style="color:#555"><?= htmlspecialchars((string)($r['start_or_effective_date'] ?? '')) ?></td>
                        <td>
                            <?php $status = $r['status'] ?? ''; ?>
                            <span class="badge <?= $status === 'submitted' ? 'badge-warning' : 'badge-secondary' ?>">
                                <?= htmlspecialchars(ucfirst($status)) ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
        <div style="background:white;border-radius:8px;padding:28px;text-align:center;color:#aaa;font-size:0.9rem;box-shadow:0 1px 6px rgba(0,0,0,0.06)">
            No HR requests yet.
            <a href="/hr/new-hire" class="action-link" style="margin-left:6px">Submit a new hire →</a>
        </div>
    <?php endif; ?>

    <div class="quick-link-row" style="margin-top:12px">
        <a href="/hr/new-hire"   class="btn btn-transfer">+ New Hire</a>
        <a href="/people"        class="btn btn-transfer">People Directory</a>
        <a href="/hr/requests"   class="btn btn-secondary">All HR Requests</a>
    </div>
</section>
<?php endif; ?>

<!-- ── Admin sections ─────────────────────────────────────────────────── -->
<?php if ($isAdmin): ?>

<!-- ── Compliance Alerts Widget ───────────────────────────────────────── -->
<?php if (isset($unreadAlerts) && $unreadAlerts > 0): ?>
<section class="dash-section">
    <h3 class="dash-section-title">
        Compliance Alerts
        <a href="/admin/alerts" class="section-link">View all →</a>
    </h3>
    <a href="/admin/alerts?is_acknowledged=0"
       style="display:flex;align-items:center;gap:18px;background:#fff5f5;border:1px solid #feb2b2;border-left:5px solid #e53e3e;border-radius:8px;padding:14px 20px;text-decoration:none;color:inherit">
        <span style="font-size:2rem;line-height:1">&#9888;</span>
        <div>
            <div style="font-weight:700;font-size:1.05rem;color:#c53030">
                <?= $unreadAlerts ?> unread compliance alert<?= $unreadAlerts !== 1 ? 's' : '' ?>
            </div>
            <div style="font-size:0.84rem;color:#742a2a;margin-top:2px">
                Review and acknowledge open compliance findings.
            </div>
        </div>
    </a>
</section>
<?php elseif (isset($unreadAlerts)): ?>
<section class="dash-section">
    <h3 class="dash-section-title">
        Compliance Alerts
        <a href="/admin/alerts" class="section-link">View all →</a>
    </h3>
    <div style="display:flex;align-items:center;gap:14px;background:#f0fff4;border:1px solid #9ae6b4;border-radius:8px;padding:12px 18px">
        <span style="font-size:1.3rem;color:#276749">&#10003;</span>
        <span style="font-size:0.9rem;color:#276749;font-weight:600">No unread compliance alerts.</span>
        <a href="/admin/alerts/run" style="display:none"></a>
        <form method="POST" action="/admin/alerts/run" style="margin-left:auto">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="btn btn-secondary" style="font-size:0.82rem;padding:4px 12px">Run Detection</button>
        </form>
    </div>
</section>
<?php endif; ?>

<!-- ── Reconciliation Health ──────────────────────────────────────────── -->
<section class="dash-section">
    <h3 class="dash-section-title">
        Reconciliation Health
        <a href="/admin/reconciliation" class="section-link">Full report →</a>
    </h3>

    <?php if (empty($reconSummary)): ?>
        <div style="background:white;border-radius:8px;padding:24px 20px;color:#666;font-size:0.9rem;box-shadow:0 1px 6px rgba(0,0,0,0.06);display:flex;align-items:center;gap:14px">
            <span style="font-size:1.8rem">⚡</span>
            <div>
                Reconciliation has not been run yet.
                <a href="/admin/reconciliation" class="action-link" style="margin-left:6px">Run now →</a>
            </div>
        </div>
    <?php else: ?>
        <!-- Global totals -->
        <div class="kpi-grid" style="margin-bottom:16px">
            <div class="kpi-card">
                <div class="kpi-value"><?= number_format($adminCounts['recon_total']) ?></div>
                <div class="kpi-label">Total Records</div>
            </div>
            <a href="/admin/reconciliation?issues=correct" class="kpi-card kpi-success">
                <div class="kpi-value"><?= number_format($adminCounts['recon_correct']) ?></div>
                <div class="kpi-label">Correct</div>
            </a>
            <a href="/admin/reconciliation?issues=ghost" class="kpi-card <?= $adminCounts['recon_ghost'] > 0 ? 'kpi-danger' : 'kpi-muted' ?>">
                <div class="kpi-value"><?= number_format($adminCounts['recon_ghost']) ?></div>
                <div class="kpi-label">Ghosts</div>
            </a>
            <a href="/admin/reconciliation?issues=missing_access" class="kpi-card <?= $adminCounts['recon_issues'] > 0 ? 'kpi-warning' : 'kpi-muted' ?>">
                <div class="kpi-value"><?= number_format($adminCounts['recon_issues']) ?></div>
                <div class="kpi-label">Access Issues</div>
            </a>
            <a href="/admin/reconciliation?issues=service_account" class="kpi-card kpi-muted">
                <div class="kpi-value"><?= number_format($adminCounts['recon_svc']) ?></div>
                <div class="kpi-label">Service Accounts</div>
            </a>
        </div>

        <!-- Per-source breakdown -->
        <?php if (count($reconSummary) > 1): ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:10px">
            <?php foreach ($reconSummary as $row):
                $src   = htmlspecialchars($row['source_system']);
                $ghost = (int)$row['ghost'];
                $issues = (int)$row['access_issues'];
                $health = ($ghost === 0 && $issues === 0) ? 'ok' : (($ghost > 0) ? 'error' : 'warn');
            ?>
            <a href="/admin/reconciliation?source_system=<?= urlencode($row['source_system']) ?>"
               style="background:white;border-radius:8px;padding:12px 14px;box-shadow:0 1px 6px rgba(0,0,0,0.06);
                      text-decoration:none;color:inherit;display:block;
                      border-left:3px solid <?= $health === 'ok' ? '#28a745' : ($health === 'error' ? '#dc3545' : '#ffc107') ?>">
                <div style="font-weight:700;font-size:0.88rem;color:#1a3c6e;margin-bottom:4px"><?= $src ?></div>
                <div style="font-size:0.8rem;color:#555;line-height:1.7">
                    <span><?= (int)$row['total'] ?> records</span>
                    &nbsp;·&nbsp;
                    <span style="color:#0f5132"><?= (int)$row['correct'] ?> correct</span>
                    <?php if ($ghost > 0): ?>
                        &nbsp;·&nbsp;<span style="color:#7a1a22"><?= $ghost ?> ghost</span>
                    <?php endif; ?>
                    <?php if ($issues > 0): ?>
                        &nbsp;·&nbsp;<span style="color:#7c5c00"><?= $issues ?> issues</span>
                    <?php endif; ?>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<!-- ── Connectors ─────────────────────────────────────────────────────── -->
<section class="dash-section">
    <h3 class="dash-section-title">
        Connectors
        <a href="/admin/connectors" class="section-link">Manage →</a>
    </h3>

    <?php if (empty($connectors)): ?>
        <div style="background:white;border-radius:8px;padding:24px 20px;color:#666;font-size:0.9rem;box-shadow:0 1px 6px rgba(0,0,0,0.06)">
            No connectors configured. Add a connector folder under <code>src/Connectors/</code>.
        </div>
    <?php else: ?>
        <div class="connector-grid">
            <?php foreach ($connectors as $connector):
                $lastRun    = $connector['last_run'] ?? null;
                $runStatus  = $lastRun['status'] ?? null;
                $runTime    = $lastRun['finished_at'] ?? null;
                $isActive   = (bool)($connector['active'] ?? false);

                if (!$isActive) {
                    $cardClass = 'status-never';
                } elseif ($runStatus === 'success') {
                    $cardClass = 'status-ok';
                } elseif ($runStatus !== null) {
                    $cardClass = 'status-error';
                } else {
                    $cardClass = 'status-never';
                }
            ?>
            <div class="connector-card <?= $cardClass ?>">
                <div class="connector-name"><?= htmlspecialchars($connector['name']) ?></div>
                <div class="connector-meta">
                    <?php if (!$isActive): ?>
                        <span class="badge badge-secondary">Disabled</span>
                    <?php elseif ($runStatus === 'success'): ?>
                        <span class="badge badge-success">&#10003; OK</span>
                        <span style="margin-left:6px;color:#6c757d"><?= timeAgo($runTime) ?></span>
                    <?php elseif ($runStatus !== null): ?>
                        <span class="badge badge-danger">&#10007; <?= htmlspecialchars($runStatus) ?></span>
                        <span style="margin-left:6px;color:#6c757d"><?= timeAgo($runTime) ?></span>
                    <?php else: ?>
                        <span class="badge badge-secondary">Never run</span>
                    <?php endif; ?>
                    <br>
                    <span style="font-size:0.77rem;color:#aaa"><?= htmlspecialchars($connector['key']) ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- ── Administration overview ────────────────────────────────────────── -->
<section class="dash-section">
    <h3 class="dash-section-title">Administration</h3>
    <div class="kpi-grid">
        <a href="/admin/systems" class="kpi-card">
            <div class="kpi-value"><?= $adminCounts['systems'] ?></div>
            <div class="kpi-label">Active Systems</div>
        </a>
        <a href="/admin/job-codes" class="kpi-card">
            <div class="kpi-value"><?= $adminCounts['job_codes'] ?></div>
            <div class="kpi-label">Job Codes</div>
        </a>
        <a href="/admin/departments" class="kpi-card">
            <div class="kpi-value"><?= $adminCounts['departments'] ?></div>
            <div class="kpi-label">Departments</div>
        </a>
        <a href="/admin/custom-fields" class="kpi-card">
            <div class="kpi-value"><?= $adminCounts['custom_fields'] ?></div>
            <div class="kpi-label">Custom Fields</div>
        </a>
    </div>
    <div class="quick-link-row">
        <a href="/admin/access-matrix"  class="btn btn-transfer">Access Matrix</a>
        <a href="/admin/reconciliation" class="btn btn-transfer">Reconciliation</a>
        <a href="/admin/connectors"     class="btn btn-transfer">Connectors</a>
        <a href="/admin/systems"        class="btn btn-secondary">Systems</a>
        <a href="/admin/job-codes"      class="btn btn-secondary">Job Codes</a>
        <a href="/admin/departments"    class="btn btn-secondary">Departments</a>
        <a href="/admin/custom-fields"  class="btn btn-secondary">Custom Fields</a>
        <a href="/hr/audit-log"         class="btn btn-secondary">Audit Log</a>
    </div>
</section>

<!-- ── Recent Audit Activity ──────────────────────────────────────────── -->
<section class="dash-section">
    <h3 class="dash-section-title">
        Recent Audit Activity
        <a href="/hr/audit-log" class="section-link">Full log →</a>
    </h3>

    <?php if (!empty($recentAudit)): ?>
    <div class="table-wrapper" style="margin-bottom:0">
        <table class="table-compact">
            <thead>
                <tr>
                    <th style="width:110px">When</th>
                    <th style="width:120px">User</th>
                    <th style="width:150px">Action</th>
                    <th style="width:90px">Badge</th>
                    <th>Summary</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentAudit as $log):
                    $action  = (string)$log['action'];
                    [$label, $cls] = $auditActionLabels[$action] ?? [ucwords(str_replace('_', ' ', $action)), 'action-admin'];
                    $decoded = json_decode((string)($log['details'] ?? '{}'), true) ?? [];
                    $summary = $decoded['summary'] ?? null;
                ?>
                <tr>
                    <td style="white-space:nowrap;color:#888"><?= timeAgo((string)$log['created_at']) ?></td>
                    <td style="font-weight:500"><?= htmlspecialchars((string)$log['username']) ?></td>
                    <td><span class="audit-action <?= $cls ?>"><?= htmlspecialchars($label) ?></span></td>
                    <td style="color:#555"><?= htmlspecialchars((string)($log['badge_number'] ?? '')) ?></td>
                    <td style="color:#555;font-size:0.82rem">
                        <?= $summary !== null ? htmlspecialchars($summary) : '' ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
        <div style="background:white;border-radius:8px;padding:24px;text-align:center;color:#aaa;font-size:0.9rem;box-shadow:0 1px 6px rgba(0,0,0,0.06)">
            No audit activity yet.
        </div>
    <?php endif; ?>
</section>

<?php endif; /* isAdmin */ ?>

<!-- ── HR-only quick actions (non-admin HR users) ─────────────────────── -->
<?php if ($isHr && !$isAdmin): ?>
<div class="quick-link-row">
    <a href="/hr/new-hire"    class="action-btn">+ New Hire</a>
    <a href="/people"         class="action-btn">People Directory</a>
    <a href="/hr/requests"    class="action-btn">All HR Requests</a>
    <a href="/hr/audit-log"   class="action-btn" style="background:#6c757d">Audit Log</a>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

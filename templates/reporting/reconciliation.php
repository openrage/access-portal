<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
function recon_report_issue_badge(string $issue): string {
    $map = [
        'ghost'           => ['badge-danger',    'Ghost'],
        'no_import'       => ['badge-info',      'No Import'],
        'no_job_code'     => ['badge-purple',    'No Job Code'],
        'extra_access'    => ['badge-orange',    'Extra Access'],
        'missing_access'  => ['badge-warning',   'Missing Access'],
        'correct'         => ['badge-success',   'Correct'],
        'service_account' => ['badge-secondary', 'Service Acct'],
    ];
    [$cls, $label] = $map[$issue] ?? ['badge-secondary', htmlspecialchars($issue)];
    return "<span class=\"badge {$cls}\" style=\"font-size:0.72rem\">{$label}</span>";
}
?>

<div style="display:flex;align-items:center;gap:12px;margin-bottom:8px">
    <a href="/reports" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; Reports</a>
</div>
<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <h2 style="margin:0">Reconciliation Report</h2>
    <a href="/reports/reconciliation/export?<?= htmlspecialchars(http_build_query($filters)) ?>"
       class="btn btn-export">Export CSV</a>
</div>

<!-- ── Summary Cards ────────────────────────────────────────── -->
<?php if (!empty($summary)): ?>
<div class="recon-summary-grid" style="margin-bottom:24px">
    <?php foreach ($summary as $row):
        $src      = $row['source_system'] ?? '';
        if ($src === '') continue;
        $isActive = ($filters['source_system'] ?? '') === $src;
        $qs       = http_build_query(array_merge($filters, ['source_system' => $src, 'page' => 1]));
        $clearQs  = http_build_query(array_diff_key(array_merge($filters, ['page' => 1]), ['source_system' => '']));
    ?>
    <a href="/reports/reconciliation?<?= $isActive ? htmlspecialchars($clearQs) : htmlspecialchars($qs) ?>"
       class="recon-card <?= $isActive ? 'active' : '' ?>">
        <div class="recon-card-title"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $src))) ?></div>
        <div class="recon-card-stats">
            <span><?= $row['total'] ?> total</span>
            <?php if ((int)$row['ghost'] > 0): ?><span class="rc-ghost"><?= $row['ghost'] ?> ghost</span><?php endif; ?>
            <?php if ((int)$row['access_issues'] > 0): ?><span class="rc-warn"><?= $row['access_issues'] ?> issues</span><?php endif; ?>
            <span class="rc-ok"><?= $row['correct'] ?> ok</span>
        </div>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ── Filters ─────────────────────────────────────────────── -->
<form method="GET" action="/reports/reconciliation" style="margin-bottom:20px">
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end">
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">Search</label>
            <input type="text" name="search" value="<?= htmlspecialchars($filters['search'] ?? '') ?>"
                   placeholder="Name, badge, external ID…"
                   style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem;width:200px">
        </div>
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">Source System</label>
            <select name="source_system" style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem">
                <option value="">All Systems</option>
                <?php foreach ($systems as $sys): ?>
                <option value="<?= htmlspecialchars($sys) ?>" <?= ($filters['source_system'] ?? '') === $sys ? 'selected' : '' ?>>
                    <?= htmlspecialchars(ucwords(str_replace('_', ' ', $sys))) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">Issue Type</label>
            <select name="issue" style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem">
                <option value="">All Issues</option>
                <option value="ghost"          <?= ($filters['issue'] ?? '') === 'ghost'          ? 'selected' : '' ?>>Ghost</option>
                <option value="missing_access" <?= ($filters['issue'] ?? '') === 'missing_access' ? 'selected' : '' ?>>Missing Access</option>
                <option value="extra_access"   <?= ($filters['issue'] ?? '') === 'extra_access'   ? 'selected' : '' ?>>Extra Access</option>
                <option value="correct"        <?= ($filters['issue'] ?? '') === 'correct'        ? 'selected' : '' ?>>Correct</option>
                <option value="no_job_code"    <?= ($filters['issue'] ?? '') === 'no_job_code'    ? 'selected' : '' ?>>No Job Code</option>
                <option value="service_account"<?= ($filters['issue'] ?? '') === 'service_account'? 'selected' : '' ?>>Service Account</option>
            </select>
        </div>
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">Link Status</label>
            <select name="link_status" style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem">
                <option value="">All Statuses</option>
                <option value="auto"     <?= ($filters['link_status'] ?? '') === 'auto'     ? 'selected' : '' ?>>Auto-linked</option>
                <option value="manual"   <?= ($filters['link_status'] ?? '') === 'manual'   ? 'selected' : '' ?>>Manual</option>
                <option value="unlinked" <?= ($filters['link_status'] ?? '') === 'unlinked' ? 'selected' : '' ?>>Unlinked</option>
            </select>
        </div>
        <button type="submit" class="btn btn-transfer" style="padding:7px 16px">Filter</button>
        <?php if (!empty(array_filter($filters))): ?>
        <a href="/reports/reconciliation" class="btn btn-secondary" style="padding:7px 16px">Clear</a>
        <?php endif; ?>
    </div>
</form>

<!-- ── Results ─────────────────────────────────────────────── -->
<div style="font-size:0.85rem;color:#888;margin-bottom:8px">
    Showing <?= number_format(count($results)) ?> of <?= number_format($total) ?> results
    <?php if (!empty(array_filter($filters))): ?>
    <span>(filtered)</span>
    <?php endif; ?>
</div>

<?php if (!empty($results)): ?>
<div class="table-wrapper">
    <table style="min-width:1000px">
        <thead>
            <tr>
                <th style="width:120px">Source</th>
                <th>Connector Record</th>
                <th>Matched Person</th>
                <th style="width:100px">Link Status</th>
                <th style="width:80px">Confidence</th>
                <th style="width:200px">Status</th>
                <th style="width:130px">Matched</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($results as $r):
                // Use enriched person_issues (reflects manual links, service accounts,
                // terminated employees) — fall back to raw issues only if not enriched.
                $issues       = $r['person_issues'] ?? (json_decode($r['issues'] ?? '[]', true) ?? []);
                $isGhost      = in_array('ghost', $issues);
                $hasIssues    = in_array('missing_access', $issues) || in_array('extra_access', $issues);
                $isCorrect    = in_array('correct', $issues);
                $isServiceAcc = (bool)$r['is_service_account'] || in_array('service_account', $issues);
                $rowStyle     = $isGhost ? 'background:#fff5f5'
                              : ($hasIssues ? 'background:#fffbf0'
                              : ($isServiceAcc ? 'background:#f5f5f5'
                              : ($isCorrect ? 'background:#f0fff4' : '')));

                // Prefer linked person (manual override), then auto-matched person
                $personName   = '';
                $personBadge  = '';
                $personStatus = '';
                if (!empty($r['linked_first_name'])) {
                    $personName   = htmlspecialchars($r['linked_first_name'] . ' ' . $r['linked_last_name']);
                    $personBadge  = htmlspecialchars($r['linked_badge'] ?? '');
                    $personStatus = $r['linked_person_status'] ?? '';
                } elseif (!empty($r['first_name'])) {
                    $personName   = htmlspecialchars($r['first_name'] . ' ' . $r['last_name']);
                    $personBadge  = htmlspecialchars($r['person_badge'] ?? '');
                    $personStatus = $r['person_status'] ?? '';
                }
            ?>
            <tr style="<?= $rowStyle ?>">
                <td style="font-size:0.82rem;color:#555">
                    <?= htmlspecialchars(ucwords(str_replace('_', ' ', $r['source_system'] ?? ''))) ?>
                </td>
                <td>
                    <div style="font-weight:500;font-size:0.9rem"><?= htmlspecialchars($r['connector_name'] ?? '—') ?></div>
                    <?php if ($r['external_id'] || $r['connector_badge']): ?>
                    <div style="font-size:0.78rem;color:#888">
                        <?php if ($r['external_id']): ?>ID: <?= htmlspecialchars($r['external_id']) ?><?php endif; ?>
                        <?php if ($r['connector_badge']): ?> &nbsp;Badge: <?= htmlspecialchars($r['connector_badge']) ?><?php endif; ?>
                    </div>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($personName): ?>
                    <div style="font-weight:500;font-size:0.9rem"><?= $personName ?></div>
                    <div style="font-size:0.78rem;color:#888">
                        <?php if ($personBadge): ?>Badge: <?= $personBadge ?><?php endif; ?>
                        <?php if ($personStatus === 'terminated'): ?>
                        <span class="badge badge-danger" style="font-size:0.7rem;margin-left:4px">Terminated</span>
                        <?php endif; ?>
                    </div>
                    <?php else: ?>
                    <span style="color:#aaa;font-size:0.85rem">—</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php
                    $lsMap = [
                        'auto'     => ['badge-info',      'Auto'],
                        'manual'   => ['badge-purple',    'Manual'],
                        'unlinked' => ['badge-secondary', 'Unlinked'],
                    ];
                    [$lsCls, $lsLabel] = $lsMap[$r['link_status']] ?? ['badge-secondary', $r['link_status']];
                    ?>
                    <span class="badge <?= $lsCls ?>" style="font-size:0.72rem"><?= $lsLabel ?></span>
                    <?php if ($isServiceAcc): ?>
                    <span class="badge badge-secondary" style="font-size:0.7rem;margin-top:2px;display:block;width:fit-content">Svc Acct</span>
                    <?php endif; ?>
                </td>
                <td style="text-align:center">
                    <span style="font-size:0.85rem;color:<?= (int)$r['confidence_score'] >= 80 ? '#38a169' : ((int)$r['confidence_score'] >= 50 ? '#d69e2e' : '#e53e3e') ?>">
                        <?= (int)$r['confidence_score'] ?>%
                    </span>
                </td>
                <td>
                    <?php foreach ($issues as $issue): ?>
                    <?= recon_report_issue_badge($issue) ?>
                    <?php endforeach; ?>
                </td>
                <td style="font-size:0.78rem;color:#888;white-space:nowrap">
                    <?= htmlspecialchars(substr((string)$r['matched_at'], 0, 16)) ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<div class="pagination" style="margin-top:16px">
    <?php
    $qs = array_merge($filters, ['page' => 1]);
    if ($page > 1): ?>
    <a class="page-link" href="/reports/reconciliation?<?= htmlspecialchars(http_build_query(array_merge($filters, ['page' => $page - 1]))) ?>">&#8249; Prev</a>
    <?php endif; ?>
    <?php for ($i = max(1, $page - 3); $i <= min($totalPages, $page + 3); $i++): ?>
    <a class="page-link <?= $i === $page ? 'active' : '' ?>"
       href="/reports/reconciliation?<?= htmlspecialchars(http_build_query(array_merge($filters, ['page' => $i]))) ?>">
        <?= $i ?>
    </a>
    <?php endfor; ?>
    <?php if ($page < $totalPages): ?>
    <a class="page-link" href="/reports/reconciliation?<?= htmlspecialchars(http_build_query(array_merge($filters, ['page' => $page + 1]))) ?>">Next &#8250;</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php else: ?>
<div style="text-align:center;padding:60px 20px;color:#999">
    <div style="font-size:2rem;margin-bottom:12px">&#128203;</div>
    <div>No results match the current filters.</div>
    <?php if (!empty(array_filter($filters))): ?>
    <a href="/reports/reconciliation" style="display:inline-block;margin-top:10px;color:#3182ce">Clear all filters</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

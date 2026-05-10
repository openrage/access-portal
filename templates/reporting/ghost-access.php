<?php include __DIR__ . '/../layout/header.php'; ?>

<div style="display:flex;align-items:center;gap:12px;margin-bottom:8px">
    <a href="/reports" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; Reports</a>
</div>
<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <div>
        <h2 style="margin:0">Ghost Access Report</h2>
        <p style="margin:4px 0 0;color:#888;font-size:0.88rem">
            Terminated or unmatched employees with active logins in connected systems — unresolved, non-service-account records.
        </p>
    </div>
    <a href="/reports/ghost-access/export?<?= htmlspecialchars(http_build_query($filters)) ?>"
       class="btn btn-export">Export CSV</a>
</div>

<!-- ── Priority Banner ─────────────────────────────────────── -->
<?php if (count($results) > 0): ?>
<div style="background:#fff5f5;border:1px solid #feb2b2;border-radius:8px;padding:14px 18px;margin-bottom:20px;display:flex;align-items:center;gap:12px">
    <span style="font-size:1.4rem">&#9888;</span>
    <div>
        <strong style="color:#c53030"><?= count($results) ?> unresolved ghost access record<?= count($results) !== 1 ? 's' : '' ?></strong>
        <span style="color:#744210;font-size:0.88rem;margin-left:8px">
            These accounts should be reviewed and terminated immediately.
        </span>
    </div>
</div>
<?php else: ?>
<div style="background:#f0fff4;border:1px solid #9ae6b4;border-radius:8px;padding:14px 18px;margin-bottom:20px;display:flex;align-items:center;gap:12px">
    <span style="font-size:1.4rem">&#10003;</span>
    <strong style="color:#276749">No ghost access detected — all clear!</strong>
</div>
<?php endif; ?>

<!-- ── Summary by Source ────────────────────────────────────── -->
<?php if (!empty($summary)): ?>
<div style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:20px">
    <a href="/reports/ghost-access" class="ghost-filter-chip <?= empty($filters['source_system']) ? 'active' : '' ?>">
        All Systems <strong><?= array_sum(array_column($summary, 'ghost_count')) ?></strong>
    </a>
    <?php foreach ($summary as $row): ?>
    <a href="/reports/ghost-access?<?= htmlspecialchars(http_build_query(array_merge($filters, ['source_system' => $row['source_system']]))) ?>"
       class="ghost-filter-chip <?= ($filters['source_system'] ?? '') === $row['source_system'] ? 'active' : '' ?>">
        <?= htmlspecialchars(ucwords(str_replace('_', ' ', $row['source_system']))) ?>
        <strong><?= $row['ghost_count'] ?></strong>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ── Filters ─────────────────────────────────────────────── -->
<form method="GET" action="/reports/ghost-access" style="margin-bottom:20px">
    <?php if (!empty($filters['source_system'])): ?>
    <input type="hidden" name="source_system" value="<?= htmlspecialchars($filters['source_system']) ?>">
    <?php endif; ?>
    <div style="display:flex;gap:10px;align-items:flex-end">
        <div>
            <label style="display:block;font-size:0.8rem;color:#666;margin-bottom:3px">Search</label>
            <input type="text" name="search" value="<?= htmlspecialchars($filters['search'] ?? '') ?>"
                   placeholder="Name, badge, external ID…"
                   style="padding:7px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.88rem;width:220px">
        </div>
        <button type="submit" class="btn btn-transfer" style="padding:7px 16px">Search</button>
        <?php if (!empty(array_filter($filters))): ?>
        <a href="/reports/ghost-access" class="btn btn-secondary" style="padding:7px 16px">Clear</a>
        <?php endif; ?>
    </div>
</form>

<!-- ── Results Table ──────────────────────────────────────── -->
<?php if (!empty($results)): ?>
<div class="table-wrapper">
    <table style="min-width:700px">
        <thead>
            <tr>
                <th style="width:130px">Source System</th>
                <th>Connector Record</th>
                <th style="width:120px">External ID</th>
                <th style="width:120px">Badge (Connector)</th>
                <th style="width:150px">Detected</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($results as $r): ?>
            <tr style="background:#fff5f5">
                <td>
                    <span class="badge badge-danger" style="font-size:0.75rem">
                        <?= htmlspecialchars(ucwords(str_replace('_', ' ', $r['source_system'] ?? ''))) ?>
                    </span>
                </td>
                <td>
                    <div style="font-weight:500;font-size:0.9rem"><?= htmlspecialchars($r['connector_name'] ?? '—') ?></div>
                </td>
                <td style="font-size:0.85rem;color:#555">
                    <?= htmlspecialchars($r['external_id'] ?? '—') ?>
                </td>
                <td style="font-size:0.85rem;color:#555">
                    <?= htmlspecialchars($r['connector_badge'] ?? '—') ?>
                </td>
                <td style="font-size:0.78rem;color:#888;white-space:nowrap">
                    <?= htmlspecialchars(substr((string)$r['matched_at'], 0, 16)) ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php elseif (!empty(array_filter($filters))): ?>
<div style="text-align:center;padding:60px 20px;color:#999">
    No ghost records match the current filters.
    <a href="/reports/ghost-access" style="display:inline-block;margin-top:10px;color:#3182ce">Clear filters</a>
</div>
<?php endif; ?>

<style>
.ghost-filter-chip {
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
.ghost-filter-chip:hover {
    background: #edf2f7;
    border-color: #cbd5e0;
    text-decoration: none;
    color: #2d3748;
}
.ghost-filter-chip.active {
    background: #e53e3e;
    border-color: #c53030;
    color: #fff;
}
.ghost-filter-chip.active strong { color: #fff; }
</style>

<?php include __DIR__ . '/../layout/footer.php'; ?>

<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
$severityMeta = [
    'critical' => ['#c53030', '#fff5f5', '#feb2b2', 'Critical'],
    'warning'  => ['#7c5c00', '#fffff0', '#f6e05e', 'Warning'],
    'info'     => ['#1a3c6e', '#ebf8ff', '#90cdf4', 'Info'],
];

$typeLabels = [
    'ghost_access'              => 'Ghost Access',
    'overdue_termination'       => 'Overdue Termination',
    'high_recon_drift'          => 'Recon Drift',
    'never_started_new_hires'   => 'Never-Started',
    'high_manual_interventions' => 'Manual Interventions',
];
?>

<!-- ── Page header ─────────────────────────────────────────────────── -->
<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:8px">
    <div>
        <h2 style="margin:0">
            Compliance Alerts
            <?php if ($unread > 0): ?>
                <span style="display:inline-flex;align-items:center;justify-content:center;background:#e53e3e;color:#fff;font-size:0.72rem;font-weight:700;border-radius:10px;min-width:22px;padding:0 6px;height:20px;margin-left:8px;vertical-align:middle">
                    <?= $unread ?>
                </span>
            <?php endif; ?>
        </h2>
        <p style="margin:4px 0 0;color:#888;font-size:0.88rem">
            Auto-detected compliance and operations conditions requiring review.
        </p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <form method="POST" action="/admin/alerts/run" style="display:inline">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="btn btn-transfer">&#9654; Run Detection</button>
        </form>
        <?php if ($unread > 0): ?>
        <form method="POST" action="/admin/alerts/acknowledge-all" style="display:inline">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="btn btn-secondary"
                    onclick="return confirm('Acknowledge all <?= $unread ?> unread alert(s)?')">
                &#10003; Acknowledge All
            </button>
        </form>
        <?php endif; ?>
    </div>
</div>

<!-- ── Config status strip ────────────────────────────────────────── -->
<div style="background:#f8f9fa;border:1px solid #dee2e6;border-radius:6px;padding:10px 16px;margin-bottom:20px;font-size:0.82rem;color:#555;display:flex;gap:16px;flex-wrap:wrap">
    <span style="font-weight:600;color:#333">Active rules:</span>
    <?php foreach ($alertCfg['rules'] as $key => $rule): ?>
        <?php $enabled = !empty($rule['enabled']); ?>
        <span style="color:<?= $enabled ? '#276749' : '#aaa' ?>">
            <?= $enabled ? '&#10003;' : '&#x25CB;' ?>
            <?= htmlspecialchars($typeLabels[$key] ?? $key) ?>
        </span>
    <?php endforeach; ?>
    <span style="margin-left:auto;color:#aaa">Dedup window: <?= (int)($alertCfg['dedup_hours'] ?? 24) ?>h</span>
</div>

<!-- ── Filters ───────────────────────────────────────────────────── -->
<form method="GET" action="/admin/alerts" style="background:white;border-radius:8px;padding:14px 16px;box-shadow:0 1px 6px rgba(0,0,0,0.07);margin-bottom:20px;display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div>
        <label style="display:block;font-size:0.78rem;font-weight:600;color:#555;margin-bottom:4px">Status</label>
        <select name="is_acknowledged" style="padding:6px 10px;border:1px solid #ced4da;border-radius:4px;font-size:0.88rem">
            <option value="" <?= !isset($filters['is_acknowledged']) ? 'selected' : '' ?>>All</option>
            <option value="0" <?= (isset($filters['is_acknowledged']) && $filters['is_acknowledged'] === false) ? 'selected' : '' ?>>Unread</option>
            <option value="1" <?= (isset($filters['is_acknowledged']) && $filters['is_acknowledged'] === true)  ? 'selected' : '' ?>>Acknowledged</option>
        </select>
    </div>
    <div>
        <label style="display:block;font-size:0.78rem;font-weight:600;color:#555;margin-bottom:4px">Type</label>
        <select name="alert_type" style="padding:6px 10px;border:1px solid #ced4da;border-radius:4px;font-size:0.88rem">
            <option value="">All Types</option>
            <?php foreach ($types as $t): ?>
                <option value="<?= htmlspecialchars($t) ?>" <?= ($filters['alert_type'] ?? '') === $t ? 'selected' : '' ?>>
                    <?= htmlspecialchars($typeLabels[$t] ?? $t) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label style="display:block;font-size:0.78rem;font-weight:600;color:#555;margin-bottom:4px">Severity</label>
        <select name="severity" style="padding:6px 10px;border:1px solid #ced4da;border-radius:4px;font-size:0.88rem">
            <option value="">All</option>
            <option value="critical" <?= ($filters['severity'] ?? '') === 'critical' ? 'selected' : '' ?>>Critical</option>
            <option value="warning"  <?= ($filters['severity'] ?? '') === 'warning'  ? 'selected' : '' ?>>Warning</option>
            <option value="info"     <?= ($filters['severity'] ?? '') === 'info'     ? 'selected' : '' ?>>Info</option>
        </select>
    </div>
    <div>
        <label style="display:block;font-size:0.78rem;font-weight:600;color:#555;margin-bottom:4px">From</label>
        <input type="date" name="date_from" value="<?= htmlspecialchars($filters['date_from'] ?? '') ?>"
               style="padding:6px 10px;border:1px solid #ced4da;border-radius:4px;font-size:0.88rem">
    </div>
    <div>
        <label style="display:block;font-size:0.78rem;font-weight:600;color:#555;margin-bottom:4px">To</label>
        <input type="date" name="date_to" value="<?= htmlspecialchars($filters['date_to'] ?? '') ?>"
               style="padding:6px 10px;border:1px solid #ced4da;border-radius:4px;font-size:0.88rem">
    </div>
    <button type="submit" class="btn btn-transfer">Filter</button>
    <a href="/admin/alerts" class="btn btn-secondary">Clear</a>
</form>

<!-- ── Results count ─────────────────────────────────────────────── -->
<div style="font-size:0.83rem;color:#888;margin-bottom:10px">
    <?= number_format($total) ?> alert<?= $total !== 1 ? 's' : '' ?> found
    <?php if ($unread > 0 && !isset($filters['is_acknowledged'])): ?>
        &nbsp;&mdash;&nbsp;
        <a href="/admin/alerts?is_acknowledged=0" style="color:#c53030;font-weight:600"><?= $unread ?> unread</a>
    <?php endif; ?>
</div>

<!-- ── Alert table ───────────────────────────────────────────────── -->
<?php if (!empty($alerts)): ?>
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th style="width:90px">Severity</th>
                <th style="width:150px">Type</th>
                <th>Alert</th>
                <th style="width:130px">Generated</th>
                <th style="width:130px">Acknowledged</th>
                <th style="width:100px">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($alerts as $alert):
                $sev  = $alert['severity'] ?? 'info';
                $meta = $severityMeta[$sev] ?? $severityMeta['info'];
                [$sevColor, $sevBg, $sevBorder, $sevLabel] = $meta;
                $isAcked = (bool)$alert['is_acknowledged'];
                $details = json_decode($alert['details'] ?? '{}', true) ?? [];
            ?>
            <tr id="alert-row-<?= (int)$alert['alert_id'] ?>"
                style="<?= !$isAcked ? 'background:' . $sevBg . ';' : '' ?>">
                <td>
                    <span style="display:inline-block;background:<?= $sevBg ?>;border:1px solid <?= $sevBorder ?>;color:<?= $sevColor ?>;font-size:0.73rem;font-weight:700;padding:2px 9px;border-radius:10px;white-space:nowrap">
                        <?= htmlspecialchars($sevLabel) ?>
                    </span>
                </td>
                <td style="font-size:0.85rem;color:#555">
                    <?= htmlspecialchars($typeLabels[$alert['alert_type']] ?? $alert['alert_type']) ?>
                </td>
                <td>
                    <div style="font-weight:<?= !$isAcked ? '600' : '400' ?>;color:<?= !$isAcked ? $sevColor : '#333' ?>">
                        <?= htmlspecialchars($alert['title']) ?>
                    </div>
                    <div style="font-size:0.82rem;color:#666;margin-top:2px">
                        <?= htmlspecialchars($alert['message']) ?>
                    </div>
                    <?php if (!empty($details)): ?>
                    <div style="font-size:0.77rem;color:#999;margin-top:3px">
                        <?php foreach ($details as $k => $v): ?>
                            <?php if (!is_array($v)): ?>
                                <span><?= htmlspecialchars((string)$k) ?>: <strong><?= htmlspecialchars((string)$v) ?></strong></span>&nbsp;&nbsp;
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </td>
                <td style="white-space:nowrap;font-size:0.83rem;color:#666">
                    <?= htmlspecialchars(substr($alert['created_at'] ?? '', 0, 16)) ?>
                    <?php if (!empty($alert['email_sent'])): ?>
                        <div style="font-size:0.73rem;color:#276749">&#9993; emailed</div>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.83rem;color:#666">
                    <?php if ($isAcked): ?>
                        <span style="color:#276749">&#10003;</span>
                        <?= htmlspecialchars($alert['acknowledged_by'] ?? '') ?>
                        <div style="font-size:0.73rem;color:#aaa"><?= htmlspecialchars(substr($alert['acknowledged_at'] ?? '', 0, 16)) ?></div>
                    <?php else: ?>
                        <span style="color:#aaa;font-style:italic;font-size:0.8rem">Pending</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if (!$isAcked): ?>
                    <button class="btn btn-secondary btn-ack"
                            data-alert-id="<?= (int)$alert['alert_id'] ?>"
                            data-csrf="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>"
                            style="font-size:0.8rem;padding:4px 10px">
                        Acknowledge
                    </button>
                    <?php else: ?>
                        <span style="color:#aaa;font-size:0.8rem">—</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- ── Pagination ────────────────────────────────────────────────── -->
<?php if ($totalPages > 1):
    $qs = http_build_query(array_filter(array_merge($filters, [
        'is_acknowledged' => isset($filters['is_acknowledged']) ? ($filters['is_acknowledged'] ? '1' : '0') : null,
    ]), fn($v) => $v !== null && $v !== ''));
?>
<div style="display:flex;justify-content:center;gap:6px;margin-top:20px">
    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
        <a href="/admin/alerts?<?= $qs ?>&page=<?= $p ?>"
           style="padding:5px 11px;border-radius:4px;text-decoration:none;font-size:0.88rem;
                  background:<?= $p === $page ? '#1a3c6e' : 'white' ?>;
                  color:<?= $p === $page ? '#fff' : '#333' ?>;
                  border:1px solid <?= $p === $page ? '#1a3c6e' : '#dee2e6' ?>;box-shadow:0 1px 3px rgba(0,0,0,0.05)">
            <?= $p ?>
        </a>
    <?php endfor; ?>
</div>
<?php endif; ?>

<?php else: ?>
<div style="background:white;border-radius:8px;padding:48px;text-align:center;color:#aaa;font-size:0.95rem;box-shadow:0 1px 6px rgba(0,0,0,0.06)">
    <?php if (!empty($filters)): ?>
        No alerts match the current filters. <a href="/admin/alerts" class="action-link">Clear filters</a>
    <?php else: ?>
        No alerts yet. Use <strong>Run Detection</strong> to check for compliance conditions.
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- ── Acknowledge AJAX ───────────────────────────────────────────── -->
<script>
(function () {
    // Propagate a fresh CSRF token to every place in the DOM that holds one.
    function refreshCsrf(token) {
        if (!token) return;
        // Hidden form inputs
        document.querySelectorAll('input[name="csrf_token"]').forEach(function (el) {
            el.value = token;
        });
        // data-csrf attributes on acknowledge buttons
        document.querySelectorAll('[data-csrf]').forEach(function (el) {
            el.dataset.csrf = token;
        });
    }

    function updateNavBadge(delta) {
        var badge = document.getElementById('alert-nav-badge');
        if (!badge) return;
        var cur = parseInt(badge.textContent, 10) + delta;
        if (cur <= 0) {
            badge.remove();
        } else {
            badge.textContent = cur;
        }
    }

    document.querySelectorAll('.btn-ack').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var alertId = btn.dataset.alertId;
            var csrf    = btn.dataset.csrf;
            btn.disabled    = true;
            btn.textContent = '…';

            var fd = new FormData();
            fd.append('csrf_token', csrf);
            fd.append('alert_id',   alertId);

            fetch('/admin/alerts/acknowledge', {method: 'POST', body: fd})
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    // Always refresh tokens from the response first
                    refreshCsrf(d.csrf_token);

                    if (d.ok) {
                        var row = document.getElementById('alert-row-' + alertId);
                        if (row) {
                            row.style.background = '';
                            var titleEl = row.querySelector('div');
                            if (titleEl) {
                                titleEl.style.fontWeight = '400';
                                titleEl.style.color      = '#333';
                            }
                        }
                        btn.closest('td').innerHTML =
                            '<span style="color:#276749">&#10003; Acknowledged</span>';
                        updateNavBadge(-1);
                    } else {
                        btn.disabled    = false;
                        btn.textContent = 'Acknowledge';
                        alert('Could not acknowledge — please try again.');
                    }
                })
                .catch(function () {
                    btn.disabled    = false;
                    btn.textContent = 'Acknowledge';
                    alert('Network error — please reload and try again.');
                });
        });
    });
}());
</script>

<?php include __DIR__ . '/../layout/footer.php'; ?>

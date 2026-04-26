<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
// Build a key → display-name map from discovered connectors
$connectorNames = [];
foreach ($connectors as $c) {
    $connectorNames[$c['key']] = $c['name'];
}

function recon_source_label(?string $key, array $names): string {
    if ($key === null || $key === '') return '—';
    return htmlspecialchars($names[$key] ?? ucwords(str_replace('_', ' ', $key)));
}

function recon_issue_badge(string $issue): string {
    $map = [
        'ghost'          => ['badge-danger',    'Ghost'],
        'no_import'      => ['badge-info',      'No Import'],
        'no_job_code'    => ['badge-purple',    'No Job Code'],
        'extra_access'   => ['badge-orange',    'Extra Access'],
        'missing_access' => ['badge-warning',   'Missing Access'],
        'correct'        => ['badge-success',   'Correct'],
    ];
    [$cls, $label] = $map[$issue] ?? ['badge-secondary', htmlspecialchars($issue)];
    return "<span class=\"badge {$cls}\">{$label}</span>";
}

function recon_row_style(array $result): string {
    $issues = json_decode($result['issues'] ?? '[]', true);
    if (in_array('ghost',          $issues)) return 'background:#fff5f5;';
    if (in_array('no_job_code',    $issues)) return 'background:#fdf5ff;';
    if (in_array('no_import',      $issues)) return 'background:#f0f8ff;';
    if (in_array('extra_access',   $issues)
     || in_array('missing_access', $issues)) return 'background:#fffbf0;';
    if (in_array('correct',        $issues)) return 'background:#f0fff4;';
    return '';
}

$activeSource = $filters['source_system'] ?? '';
?>

<h2>Access Reconciliation</h2>

<!-- ── Run Reconciliation ─────────────────────────────────────────── -->
<div class="recon-run-bar">

    <form method="post" action="/admin/run-reconciliation" style="display:inline">
        <input type="hidden" name="csrf_token"    value="<?= htmlspecialchars(\App\Security\Session::csrfToken()) ?>">
        <input type="hidden" name="source_system" value="">
        <button type="submit" class="btn btn-transfer">&#9654; Reconcile All</button>
    </form>

    <?php if (!empty($connectors)): ?>
        <span class="sep">or individually:</span>
        <?php foreach ($connectors as $connector): ?>
            <form method="post" action="/admin/run-reconciliation" style="display:inline">
                <input type="hidden" name="csrf_token"    value="<?= htmlspecialchars(\App\Security\Session::csrfToken()) ?>">
                <input type="hidden" name="source_system" value="<?= htmlspecialchars($connector['key']) ?>">
                <button type="submit" class="btn btn-transfer"
                        style="background:#2a5a9e;font-size:0.9rem;padding:7px 14px;">
                    <?= htmlspecialchars($connector['name']) ?>
                </button>
            </form>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- ── Per-source summary cards ──────────────────────────────────── -->
<?php if (!empty($summary)): ?>
<div class="recon-summary-grid">
    <?php foreach ($summary as $row):
        $src = $row['source_system'] ?? '';
        if ($src === '') continue;
        $isActive = ($activeSource === $src);
        $href   = '/admin/reconciliation?' . http_build_query(['source_system' => $src] + array_filter($filters, fn($k) => $k !== 'source_system', ARRAY_FILTER_USE_KEY));
        $clearHref = '/admin/reconciliation?' . http_build_query(array_filter($filters, fn($k) => $k !== 'source_system', ARRAY_FILTER_USE_KEY));
    ?>
    <a href="<?= $isActive ? htmlspecialchars($clearHref) : htmlspecialchars($href) ?>"
       class="recon-card <?= $isActive ? 'active' : '' ?>">
        <div class="recon-card-title">
            <?= recon_source_label($src, $connectorNames) ?>
            <?= $isActive ? ' <span class="badge badge-info" style="font-size:0.7rem">filtered</span>' : '' ?>
        </div>
        <div class="recon-card-total"><?= (int)$row['total'] ?></div>
        <div class="recon-card-stats">
            <span>Matched</span>       <span class="val"><?= (int)$row['matched'] ?></span>
            <span>Correct</span>       <span class="val green"><?= (int)$row['correct'] ?></span>
            <span>Access Issues</span> <span class="val yellow"><?= (int)$row['access_issues'] ?></span>
            <span>Ghost</span>         <span class="val red"><?= (int)$row['ghost'] ?></span>
        </div>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ── Filters ───────────────────────────────────────────────────── -->
<div class="recon-filter-bar">
    <form method="get" action="/admin/reconciliation"
          style="display:contents">

        <div class="filter-group">
            <label for="f-search">Search</label>
            <input type="text" id="f-search" name="search"
                   value="<?= htmlspecialchars($filters['search'] ?? '') ?>"
                   placeholder="Name, external ID…">
        </div>

        <div class="filter-group">
            <label for="f-source">Source</label>
            <select id="f-source" name="source_system">
                <option value="">All sources</option>
                <?php foreach ($sourceSystems as $sys): ?>
                    <?php if ($sys === null || $sys === '') continue; ?>
                    <option value="<?= htmlspecialchars($sys) ?>"
                            <?= $activeSource === $sys ? 'selected' : '' ?>>
                        <?= recon_source_label($sys, $connectorNames) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-group">
            <label for="f-issues">Status</label>
            <select id="f-issues" name="issues">
                <option value="">All statuses</option>
                <option value="ghost"          <?= ($filters['issues'] ?? '') === 'ghost'          ? 'selected' : '' ?>>Ghost</option>
                <option value="no_import"      <?= ($filters['issues'] ?? '') === 'no_import'      ? 'selected' : '' ?>>No Import</option>
                <option value="no_job_code"    <?= ($filters['issues'] ?? '') === 'no_job_code'    ? 'selected' : '' ?>>No Job Code</option>
                <option value="extra_access"   <?= ($filters['issues'] ?? '') === 'extra_access'   ? 'selected' : '' ?>>Extra Access</option>
                <option value="missing_access" <?= ($filters['issues'] ?? '') === 'missing_access' ? 'selected' : '' ?>>Missing Access</option>
                <option value="correct"        <?= ($filters['issues'] ?? '') === 'correct'        ? 'selected' : '' ?>>Correct</option>
            </select>
        </div>

        <div class="filter-group">
            <label for="f-conf">Min Confidence</label>
            <select id="f-conf" name="confidence_min">
                <option value="">Any</option>
                <option value="95" <?= ($filters['confidence_min'] ?? null) == 95 ? 'selected' : '' ?>>95%+ strong</option>
                <option value="60" <?= ($filters['confidence_min'] ?? null) == 60 ? 'selected' : '' ?>>60%+ fuzzy</option>
                <option value="0"  <?= ($filters['confidence_min'] ?? null) == 0  ? 'selected' : '' ?>>0% unmatched</option>
            </select>
        </div>

        <div class="filter-group">
            <label>&nbsp;</label>
            <button type="submit" class="btn btn-transfer" style="padding:7px 18px;font-size:0.9rem;">
                Filter
            </button>
        </div>

        <?php if (array_filter($filters)): ?>
            <a href="/admin/reconciliation" class="recon-clear">&#10005; Clear</a>
        <?php endif; ?>
    </form>
</div>

<!-- ── Results table ─────────────────────────────────────────────── -->
<p style="color:#555;font-size:0.9rem;margin:0 0 8px 0;">
    Showing <strong><?= count($results) ?></strong> result<?= count($results) !== 1 ? 's' : '' ?>
</p>

<?php if (empty($results)): ?>
    <p class="text-muted" style="padding:30px;text-align:center;background:white;border-radius:8px;">
        No reconciliation results yet &mdash; click <strong>Reconcile All</strong> above to run.
    </p>
<?php else: ?>
<div class="table-wrapper">
    <table style="min-width:900px">
        <thead>
            <tr>
                <th style="width:110px">Source</th>
                <th style="width:110px">External ID</th>
                <th style="width:160px">Imported Name</th>
                <th style="width:90px">Badge</th>
                <th style="width:90px">Confidence</th>
                <th style="width:180px">Status</th>
                <th style="width:160px">Matched Person</th>
                <th>Details</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($results as $result):
            $issues  = json_decode($result['issues'] ?? '[]', true);
            $details = json_decode($result['details'] ?? '{}', true);
            $source  = $result['source_system'] ?? '';
            $conf    = (int)$result['confidence_score'];
            $confColor = $conf >= 95 ? '#155724' : ($conf >= 60 ? '#856404' : '#721c24');
            $confBg    = $conf >= 95 ? '#d4edda' : ($conf >= 60 ? '#fff3cd' : '#f8d7da');
        ?>
        <tr style="<?= recon_row_style($result) ?>">

            <td style="font-size:0.82rem;font-family:monospace;color:#555">
                <?= recon_source_label($source, $connectorNames) ?>
            </td>

            <td style="font-size:0.88rem">
                <?= htmlspecialchars($result['external_id'] ?? '—') ?>
            </td>

            <td style="font-size:0.88rem">
                <?= htmlspecialchars($result['full_name'] ?? '') ?>
            </td>

            <td style="font-size:0.85rem;color:#555">
                <?= htmlspecialchars($result['badge_number'] ?? '') ?>
            </td>

            <td>
                <span class="badge"
                      style="background:<?= $confBg ?>;color:<?= $confColor ?>">
                    <?= $conf ?>%
                </span>
            </td>

            <td>
                <?php foreach ($issues as $issue): ?>
                    <?= recon_issue_badge($issue) ?>
                <?php endforeach; ?>
            </td>

            <td style="font-size:0.88rem">
                <?php if ($result['person_id']): ?>
                    <?= htmlspecialchars(trim(($result['first_name'] ?? '') . ' ' . ($result['last_name'] ?? ''))) ?>
                    <?php if (($result['person_status'] ?? '') === 'terminated'): ?>
                        <span class="badge badge-danger" style="font-size:0.72rem">terminated</span>
                    <?php endif; ?>
                <?php else: ?>
                    <span style="color:#aaa">&mdash;</span>
                <?php endif; ?>
            </td>

            <td style="font-size:0.82rem;color:#555;line-height:1.6">
                <?php if (!empty($details['job_codes'])): ?>
                    <strong>Job codes:</strong> <?= htmlspecialchars(implode(', ', $details['job_codes'])) ?><br>
                <?php endif; ?>
                <?php if (!empty($details['expected_systems'])): ?>
                    <strong>Expected:</strong> <?= htmlspecialchars(implode(', ', $details['expected_systems'])) ?><br>
                <?php endif; ?>
                <?php if (!empty($details['actual_systems'])): ?>
                    <strong>Actual:</strong> <?= htmlspecialchars(implode(', ', $details['actual_systems'])) ?><br>
                <?php endif; ?>
                <?php if (!empty($details['missing_systems'])): ?>
                    <strong style="color:#856404">Missing:</strong>
                    <?= htmlspecialchars(implode(', ', $details['missing_systems'])) ?><br>
                <?php endif; ?>
                <?php if (!empty($details['extra_systems'])): ?>
                    <strong style="color:#7d3000">Extra:</strong>
                    <?= htmlspecialchars(implode(', ', $details['extra_systems'])) ?><br>
                <?php endif; ?>
            </td>

        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

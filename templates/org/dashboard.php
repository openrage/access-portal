<?php

declare(strict_types=1);

/**
 * @var \App\Org\OrgContext                         $orgContext
 * @var array<string, \App\Org\OrgAggregations\DriftSummary> $drift
 * @var array<string, int>                          $alerts
 * @var array<string, int>                          $ghosts
 */

$h = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');

$totalGhosts = array_sum($ghosts);
$totalAlerts = array_sum($alerts);
$totalDriftMissing = 0;
$totalDriftExtra = 0;
$totalDriftOrphan = 0;
foreach ($drift as $d) {
    $totalDriftMissing += $d->missingCount;
    $totalDriftExtra += $d->extraCount;
    $totalDriftOrphan += $d->orphanCount;
}
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Org Dashboard</title>
    <style>
        body { font-family: system-ui, sans-serif; margin: 2rem; color: #1a1a1a; }
        h1 { margin-bottom: 0.25rem; }
        .meta { color: #555; margin-bottom: 2rem; }
        .kpis { display: flex; gap: 1rem; flex-wrap: wrap; margin-bottom: 2rem; }
        .kpi { border: 1px solid #ddd; border-radius: 6px; padding: 1rem; min-width: 9rem; }
        .kpi .label { font-size: 0.85rem; color: #555; }
        .kpi .value { font-size: 1.6rem; font-weight: 600; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border-bottom: 1px solid #eee; padding: 0.5rem 0.75rem; text-align: left; }
        th { background: #f6f6f6; font-weight: 600; }
        td.num { text-align: right; font-variant-numeric: tabular-nums; }
        a.drilldown { color: #0a58ca; text-decoration: none; }
        a.drilldown:hover { text-decoration: underline; }
        .note { font-size: 0.85rem; color: #777; margin-top: 1rem; }
    </style>
</head>
<body>
    <h1>Org Dashboard</h1>
    <div class="meta">
        Org <code><?= $h($orgContext->orgId) ?></code> &middot;
        Role <code><?= $h($orgContext->role) ?></code> &middot;
        Tenants visible: <?= $h(count($orgContext->accessibleTenantIds)) ?>
    </div>

    <section class="kpis" aria-label="Aggregated KPIs">
        <div class="kpi">
            <div class="label">Open alerts (sum across tenants)</div>
            <div class="value"><?= $h($totalAlerts) ?></div>
        </div>
        <div class="kpi">
            <div class="label">Ghost access findings</div>
            <div class="value"><?= $h($totalGhosts) ?></div>
        </div>
        <div class="kpi">
            <div class="label">Missing entitlements</div>
            <div class="value"><?= $h($totalDriftMissing) ?></div>
        </div>
        <div class="kpi">
            <div class="label">Extra entitlements</div>
            <div class="value"><?= $h($totalDriftExtra) ?></div>
        </div>
        <div class="kpi">
            <div class="label">Orphan accounts</div>
            <div class="value"><?= $h($totalDriftOrphan) ?></div>
        </div>
    </section>

    <h2>Per-tenant breakdown</h2>
    <table>
        <thead>
            <tr>
                <th>Tenant</th>
                <th class="num">Ghost</th>
                <th class="num">Missing</th>
                <th class="num">Extra</th>
                <th class="num">Orphan</th>
                <th class="num">Open alerts</th>
                <th>Last reconciled</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($orgContext->accessibleTenantIds as $tenantId): ?>
            <?php
                $d = $drift[$tenantId] ?? null;
                $ghost = $d?->ghostCount ?? ($ghosts[$tenantId] ?? 0);
                $missing = $d?->missingCount ?? 0;
                $extra = $d?->extraCount ?? 0;
                $orphan = $d?->orphanCount ?? 0;
                $alertCount = $alerts[$tenantId] ?? 0;
                $last = $d?->lastReconciledAt ?? null;
            ?>
            <tr>
                <td><code><?= $h($tenantId) ?></code></td>
                <td class="num"><?= $h($ghost) ?></td>
                <td class="num"><?= $h($missing) ?></td>
                <td class="num"><?= $h($extra) ?></td>
                <td class="num"><?= $h($orphan) ?></td>
                <td class="num"><?= $h($alertCount) ?></td>
                <td><?= $last === null ? '<span style="color:#999;">never</span>' : $h($last) ?></td>
                <td>
                    <a class="drilldown"
                       href="/org/tenants/<?= $h($tenantId) ?>/drilldown">
                        Drill down &rarr;
                    </a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <p class="note">
        KPI cards sum across tenants only as totals; per-tenant rows are the
        authoritative breakdown. No metric mixes data from multiple tenants in
        a single chart unless explicitly labeled by tenant.
    </p>
</body>
</html>

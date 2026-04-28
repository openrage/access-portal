<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
$activeTab = $_GET['tab'] ?? 'job_codes';
function matrix_tab_url(string $tab): string {
    return '/reports/access-matrix?' . http_build_query(['tab' => $tab]);
}
?>

<div style="display:flex;align-items:center;gap:12px;margin-bottom:8px">
    <a href="/reports" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; Reports</a>
</div>
<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <h2 style="margin:0">Access Matrix Compliance</h2>
    <a href="/reports/access-matrix/export?tab=<?= htmlspecialchars($activeTab) ?>" class="btn btn-export">Export CSV</a>
</div>

<!-- ── Tab Navigation ──────────────────────────────────────── -->
<div style="display:flex;gap:4px;margin-bottom:24px;border-bottom:2px solid #e2e8f0">
    <a href="<?= matrix_tab_url('job_codes') ?>"
       style="padding:8px 20px;font-size:0.9rem;text-decoration:none;border-radius:6px 6px 0 0;margin-bottom:-2px;
              <?= $activeTab === 'job_codes' ? 'background:#fff;border:2px solid #e2e8f0;border-bottom:2px solid #fff;color:#2b6cb0;font-weight:600' : 'color:#718096' ?>">
        Job Codes
    </a>
    <a href="<?= matrix_tab_url('systems') ?>"
       style="padding:8px 20px;font-size:0.9rem;text-decoration:none;border-radius:6px 6px 0 0;margin-bottom:-2px;
              <?= $activeTab === 'systems' ? 'background:#fff;border:2px solid #e2e8f0;border-bottom:2px solid #fff;color:#2b6cb0;font-weight:600' : 'color:#718096' ?>">
        Systems
    </a>
    <a href="<?= matrix_tab_url('departments') ?>"
       style="padding:8px 20px;font-size:0.9rem;text-decoration:none;border-radius:6px 6px 0 0;margin-bottom:-2px;
              <?= $activeTab === 'departments' ? 'background:#fff;border:2px solid #e2e8f0;border-bottom:2px solid #fff;color:#2b6cb0;font-weight:600' : 'color:#718096' ?>">
        Departments
    </a>
</div>

<!-- =========================================================
     TAB: Job Codes
     ======================================================= -->
<?php if ($activeTab === 'job_codes'): ?>

<?php
$noSystem   = array_filter($jobCodeCoverage, fn($r) => count(json_decode($r['systems'] ?? '[]', true) ?? []) === 0);
$noPeople   = array_filter($jobCodeCoverage, fn($r) => (int)$r['person_count'] === 0 && $r['active']);
$inactiveJc = array_filter($jobCodeCoverage, fn($r) => !$r['active']);
?>

<!-- Alert banners -->
<?php if (count($noSystem) > 0): ?>
<div style="background:#fffff0;border:1px solid #f6e05e;border-radius:8px;padding:12px 16px;margin-bottom:12px">
    <strong style="color:#975a16">&#9888; <?= count($noSystem) ?> job code<?= count($noSystem) !== 1 ? 's' : '' ?> have no systems mapped.</strong>
    <span style="font-size:0.88rem;color:#7b6616"> Assign systems in the Access Matrix to ensure proper provisioning.</span>
</div>
<?php endif; ?>
<?php if (count($noPeople) > 0): ?>
<div style="background:#ebf4ff;border:1px solid #bee3f8;border-radius:8px;padding:12px 16px;margin-bottom:16px">
    <strong style="color:#2b6cb0">&#8505; <?= count($noPeople) ?> active job code<?= count($noPeople) !== 1 ? 's' : '' ?> have no people assigned.</strong>
</div>
<?php endif; ?>

<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>Job Code</th>
                <th>Description</th>
                <th style="text-align:center;width:100px">Status</th>
                <th style="text-align:right;width:100px">People</th>
                <th>Systems Mapped</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($jobCodeCoverage as $row):
                $systems  = json_decode($row['systems'] ?? '[]', true) ?? [];
                $noSys    = empty($systems);
                $noPpl    = (int)$row['person_count'] === 0;
                $inactive = !$row['active'];
                $rowStyle = $inactive ? 'opacity:0.55' : ($noSys ? 'background:#fffff0' : '');
            ?>
            <tr style="<?= $rowStyle ?>">
                <td><strong style="font-family:monospace"><?= htmlspecialchars($row['job_code']) ?></strong></td>
                <td style="font-size:0.88rem;color:#555"><?= htmlspecialchars($row['description'] ?? '') ?></td>
                <td style="text-align:center">
                    <?php if ($inactive): ?>
                    <span class="badge badge-secondary" style="font-size:0.72rem">Inactive</span>
                    <?php else: ?>
                    <span class="badge badge-success" style="font-size:0.72rem">Active</span>
                    <?php endif; ?>
                </td>
                <td style="text-align:right">
                    <?php if ($noPpl && !$inactive): ?>
                    <span style="color:#d69e2e;font-weight:500">0</span>
                    <?php else: ?>
                    <?= number_format((int)$row['person_count']) ?>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($noSys): ?>
                    <span style="color:#d69e2e;font-size:0.83rem">&#9888; No systems mapped</span>
                    <?php else: ?>
                    <div style="display:flex;flex-wrap:wrap;gap:4px">
                        <?php foreach ($systems as $sys): ?>
                        <span style="font-size:0.78rem;background:#edf2f7;padding:2px 8px;border-radius:10px;color:#4a5568">
                            <?= htmlspecialchars($sys['system_name']) ?>
                        </span>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- =========================================================
     TAB: Systems
     ======================================================= -->
<?php elseif ($activeTab === 'systems'): ?>

<?php
$unusedCount = count($unusedSystems);
?>

<?php if ($unusedCount > 0): ?>
<div style="background:#fff5f5;border:1px solid #feb2b2;border-radius:8px;padding:12px 16px;margin-bottom:16px">
    <strong style="color:#c53030">&#9888; <?= $unusedCount ?> system<?= $unusedCount !== 1 ? 's' : '' ?> have no active job codes mapped.</strong>
    <span style="font-size:0.88rem;color:#742a2a"> These systems may be orphaned or not yet configured.</span>
</div>
<?php endif; ?>

<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>System Name</th>
                <th style="text-align:center;width:90px">Status</th>
                <th style="text-align:right;width:130px">Total Job Codes</th>
                <th style="text-align:right;width:150px">Active Job Codes</th>
                <th style="width:160px">Coverage</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($systemCoverage as $row):
                $total  = (int)$row['job_code_count'];
                $active = (int)$row['active_job_code_count'];
                $pct    = $total > 0 ? round($active / $total * 100) : 0;
                $isUnused = $active === 0 && $row['active'];
                $rowStyle = $isUnused ? 'background:#fff5f5' : (!$row['active'] ? 'opacity:0.55' : '');
            ?>
            <tr style="<?= $rowStyle ?>">
                <td>
                    <strong><?= htmlspecialchars($row['system_name']) ?></strong>
                    <?php if ($isUnused): ?>
                    <span class="badge badge-danger" style="font-size:0.7rem;margin-left:6px">No Job Codes</span>
                    <?php endif; ?>
                </td>
                <td style="text-align:center">
                    <?php if (!$row['active']): ?>
                    <span class="badge badge-secondary" style="font-size:0.72rem">Inactive</span>
                    <?php else: ?>
                    <span class="badge badge-success" style="font-size:0.72rem">Active</span>
                    <?php endif; ?>
                </td>
                <td style="text-align:right"><?= $total ?></td>
                <td style="text-align:right"><?= $active ?></td>
                <td>
                    <?php if ($total > 0): ?>
                    <div style="display:flex;align-items:center;gap:8px">
                        <div style="flex:1;height:6px;background:#e2e8f0;border-radius:3px;overflow:hidden">
                            <div style="width:<?= $pct ?>%;height:100%;background:<?= $pct >= 80 ? '#48bb78' : ($pct >= 40 ? '#ecc94b' : '#f56565') ?>;border-radius:3px"></div>
                        </div>
                        <span style="font-size:0.78rem;color:#718096;width:32px"><?= $pct ?>%</span>
                    </div>
                    <?php else: ?>
                    <span style="color:#ccc;font-size:0.82rem">n/a</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- =========================================================
     TAB: Departments
     ======================================================= -->
<?php elseif ($activeTab === 'departments'): ?>

<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>Department</th>
                <th style="text-align:center;width:90px">Status</th>
                <th style="text-align:right;width:110px">Active People</th>
                <th style="text-align:right;width:130px">Mapped Job Codes</th>
                <th style="text-align:right;width:130px">Covered People</th>
                <th style="width:160px">Coverage</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($departmentCompliance as $row):
                $people   = (int)$row['active_people'];
                $covered  = (int)$row['covered_people'];
                $jcMapped = (int)$row['mapped_job_codes'];
                $pct      = $people > 0 ? round($covered / $people * 100) : 0;
                $noCover  = $people > 0 && $jcMapped === 0;
                $rowStyle = $noCover ? 'background:#fffff0' : (!$row['active'] ? 'opacity:0.55' : '');
            ?>
            <tr style="<?= $rowStyle ?>">
                <td>
                    <strong><?= htmlspecialchars($row['department_name']) ?></strong>
                    <?php if ($noCover): ?>
                    <span class="badge badge-warning" style="font-size:0.7rem;margin-left:6px">No Job Codes Set</span>
                    <?php endif; ?>
                </td>
                <td style="text-align:center">
                    <?php if (!$row['active']): ?>
                    <span class="badge badge-secondary" style="font-size:0.72rem">Inactive</span>
                    <?php else: ?>
                    <span class="badge badge-success" style="font-size:0.72rem">Active</span>
                    <?php endif; ?>
                </td>
                <td style="text-align:right"><?= $people ?></td>
                <td style="text-align:right"><?= $jcMapped ?></td>
                <td style="text-align:right">
                    <?php if ($jcMapped === 0): ?>
                    <span style="color:#ccc">—</span>
                    <?php else: ?>
                    <?= $covered ?> / <?= $people ?>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($jcMapped > 0 && $people > 0): ?>
                    <div style="display:flex;align-items:center;gap:8px">
                        <div style="flex:1;height:6px;background:#e2e8f0;border-radius:3px;overflow:hidden">
                            <div style="width:<?= $pct ?>%;height:100%;background:<?= $pct >= 80 ? '#48bb78' : ($pct >= 40 ? '#ecc94b' : '#f56565') ?>;border-radius:3px"></div>
                        </div>
                        <span style="font-size:0.78rem;color:#718096;width:32px"><?= $pct ?>%</span>
                    </div>
                    <?php elseif ($people === 0): ?>
                    <span style="color:#ccc;font-size:0.82rem">No people</span>
                    <?php else: ?>
                    <span style="color:#d69e2e;font-size:0.82rem">Configure job codes</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

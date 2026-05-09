<?php include __DIR__ . '/../layout/header.php'; ?>

<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:16px">
    <h2 style="margin:0">Access Matrix &mdash; Full Overview</h2>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a href="/admin/access-matrix" class="btn btn-transfer">&larr; Back to Editor</a>
        <a href="/admin/edit-access-matrix" class="btn btn-secondary">Bulk Edit (Legacy)</a>
    </div>
</div>

<p style="color:#555;margin-bottom:20px">Read-only grid: which systems each job code grants access to.</p>

<?php if (!empty($jobCodes) && !empty($systems)): ?>
<div class="table-wrapper">
    <table class="data-table" data-table-id="access-matrix-full" style="min-width:600px">
        <thead>
            <tr>
                <th class="col-name">Job Code</th>
                <?php foreach ($systems as $system): ?>
                    <th data-no-filter style="text-align:center;min-width:90px"
                        title="<?= htmlspecialchars($system['description']) ?>">
                        <?= htmlspecialchars($system['system_name']) ?>
                    </th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($jobCodes as $jobCode): ?>
                <tr>
                    <td>
                        <strong><?= htmlspecialchars($jobCode['job_code']) ?></strong>
                        <?php if (!empty($jobCode['description'])): ?>
                            <br><span style="font-size:0.82rem;color:#6c757d"><?= htmlspecialchars($jobCode['description']) ?></span>
                        <?php endif; ?>
                    </td>
                    <?php foreach ($systems as $system): ?>
                        <td style="text-align:center">
                            <?php if (isset($matrix[$jobCode['job_code_id']][$system['system_id']])): ?>
                                <span class="badge badge-success" style="padding:4px 8px">&#10003;</span>
                            <?php else: ?>
                                <span style="color:#ccc">&#8212;</span>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
    <div style="background:white;border-radius:8px;padding:40px;text-align:center;color:#666;box-shadow:0 2px 8px rgba(0,0,0,0.06)">
        No job codes or systems defined yet.
        <a href="/admin/job-codes" class="action-link">Add job codes</a> and
        <a href="/admin/systems" class="action-link">add systems</a> first.
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

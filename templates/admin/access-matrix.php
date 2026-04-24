<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Access Control Matrix</h2>

<p>This matrix shows which systems are linked to each job code.</p>

<div class="mb-3">
    <a href="/admin/edit-access-matrix" class="btn btn-transfer">Edit Matrix</a>
    <a href="/admin/systems" class="btn btn-transfer">Manage Systems</a>
    <a href="/admin/job-codes" class="btn btn-transfer">Manage Job Codes</a>
</div>

<?php if (!empty($jobCodes) && !empty($systems)): ?>
    <div class="table-responsive">
        <table class="table table-bordered table-hover">
            <thead class="thead-light">
                <tr>
                    <th style="min-width: 200px;">Job Code</th>
                    <?php foreach ($systems as $system): ?>
                        <th class="text-center" style="min-width: 100px;" title="<?= htmlspecialchars($system['description']) ?>">
                            <?= htmlspecialchars($system['system_name']) ?>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($jobCodes as $jobCode): ?>
                    <tr>
                        <td>
                            <strong><?= htmlspecialchars($jobCode['job_code']) ?></strong><br>
                            <small class="text-muted"><?= htmlspecialchars($jobCode['description']) ?></small>
                        </td>
                        <?php foreach ($systems as $system): ?>
                            <td class="text-center">
                                <?php if (isset($matrix[$jobCode['job_code_id']][$system['system_id']])): ?>
                                    <span class="badge badge-success">✓</span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else: ?>
    <div class="alert alert-info">
        No job codes or systems found. Please <a href="/admin/job-codes">add job codes</a> and <a href="/admin/systems">add systems</a> first.
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>
<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Edit Access Control Matrix</h2>

<p>Check the boxes to link systems to job codes.</p>

<form method="POST" action="/admin/update-access-matrix">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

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
                                    <input type="checkbox"
                                        name="job_<?= $jobCode['job_code_id'] ?>[]"
                                        value="<?= $system['system_id'] ?>"
                                        <?php if (isset($matrix[$jobCode['job_code_id']][$system['system_id']])): ?>checked<?php endif; ?>>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="mt-3">
            <button type="submit" class="btn btn-transfer">Save Changes</button>
            <a href="/admin/access-matrix" class="btn btn-transfer">Cancel</a>
        </div>
    <?php else: ?>
        <div class="alert alert-info">
            No job codes or systems found. Please <a href="/admin/job-codes">add job codes</a> and <a href="/admin/systems">add systems</a> first.
        </div>
    <?php endif; ?>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>
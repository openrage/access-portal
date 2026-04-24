<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Job Codes Management</h2>

<p>Manage job codes that can be linked to systems.</p>

<div class="mb-3">
    <a href="/admin/new-job-code" class="btn btn-transfer">Add New Job Code</a>
    <a href="/admin/access-matrix" class="btn btn-transfer">Access Matrix</a>
    <a href="/admin/systems" class="btn btn-transfer">Systems</a>
</div>

<?php if (!empty($jobCodes)): ?>
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Job Code</th>
                <th>Description</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($jobCodes as $jobCode): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($jobCode['job_code']) ?></strong></td>
                    <td><?= htmlspecialchars($jobCode['description']) ?></td>
                    <td>
                        <?php if ($jobCode['active']): ?>
                            <span class="badge badge-success">Active</span>
                        <?php else: ?>
                            <span class="badge badge-secondary">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td class="actions-col">
                        <a href="/admin/edit-job-code?job_code_id=<?= $jobCode['job_code_id'] ?>" class="btn btn-transfer">Edit</a>
                        <form method="POST" action="/admin/delete-job-code" style="display: inline;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="job_code_id" value="<?= $jobCode['job_code_id'] ?>">
                            <button type="submit" class="btn btn-terminate" onclick="return confirm('Are you sure you want to delete this job code?')">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php else: ?>
    <p class="text-muted">No job codes found. <a href="/admin/new-job-code">Add one</a>.</p>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>
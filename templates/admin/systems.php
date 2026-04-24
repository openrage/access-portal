<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Systems Management</h2>

<p>Manage systems that can be linked to job codes.</p>

<div class="mb-3">
    <a href="/admin/new-system" class="btn btn-transfer">Add New System</a>
    <a href="/admin/access-matrix" class="btn btn-transfer">Access Matrix</a>
    <a href="/admin/job-codes" class="btn btn-transfer">Job Codes</a>
</div>

<?php if (!empty($systems)): ?>
    <table class="table table-striped">
        <thead>
            <tr>
                <th>System Name</th>
                <th>Description</th>
                <th>Status</th>
                <th>Linked Job Codes</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($systems as $system): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($system['system_name']) ?></strong></td>
                    <td><?= htmlspecialchars($system['description']) ?></td>
                    <td>
                        <?php if ($system['active']): ?>
                            <span class="badge badge-success">Active</span>
                        <?php else: ?>
                            <span class="badge badge-secondary">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td><?= (int)$system['link_count'] ?></td>
                    <td class="actions-col">
                        <a href="/admin/edit-system?system_id=<?= $system['system_id'] ?>" class="btn btn-transfer">Edit</a>
                        <form method="POST" action="/admin/delete-system" style="display: inline;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="system_id" value="<?= $system['system_id'] ?>">
                            <button type="submit" class="btn btn-terminate" onclick="return confirm('Are you sure you want to delete this system?')">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php else: ?>
    <p class="text-muted">No systems found. <a href="/admin/new-system">Add one</a>.</p>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>
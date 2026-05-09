<?php include __DIR__ . '/../layout/header.php'; ?>

<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <h2 style="margin:0">Departments</h2>
    <a href="/admin/new-department" class="btn btn-transfer">+ Add Department</a>
</div>

<p style="color:#555;margin-bottom:20px">Departments are assigned to people and help organize your workforce.</p>

<?php if (!empty($departments)): ?>
<div class="table-wrapper">
    <table class="data-table" data-table-id="admin-departments">
        <thead>
            <tr>
                <th>Department Name</th>
                <th>Description</th>
                <th style="width:90px">Status</th>
                <th data-no-sort>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($departments as $dept): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($dept['department_name']) ?></strong></td>
                    <td style="color:#555;font-size:0.9rem"><?= htmlspecialchars((string)($dept['description'] ?? '')) ?></td>
                    <td>
                        <?php if ($dept['active']): ?>
                            <span class="badge badge-success">Active</span>
                        <?php else: ?>
                            <span class="badge badge-secondary">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td class="actions-col">
                        <a href="/admin/edit-department?department_id=<?= $dept['department_id'] ?>" class="btn btn-transfer">Edit</a>
                        <form method="POST" action="/admin/delete-department" style="display:inline">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="department_id" value="<?= $dept['department_id'] ?>">
                            <button type="submit" class="btn btn-terminate"
                                    onclick="return confirm('Delete this department? People currently assigned to it will lose their department assignment.')">
                                Delete
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
    <div style="background:white;border-radius:8px;padding:40px;text-align:center;color:#666;box-shadow:0 2px 8px rgba(0,0,0,0.06)">
        No departments found. <a href="/admin/new-department" class="action-link">Add one</a>.
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

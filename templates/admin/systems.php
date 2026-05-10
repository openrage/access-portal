<?php include __DIR__ . '/../layout/header.php'; ?>

<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <h2 style="margin:0">Systems</h2>
    <a href="/admin/new-system" class="btn btn-transfer">+ Add System</a>
</div>

<p style="color:#555;margin-bottom:20px">Systems are the external tools and platforms that can be linked to job codes in the access matrix.</p>


<?php if (!empty($systems)): ?>
<div class="table-wrapper">
    <table class="data-table" data-table-id="admin-systems">
        <thead>
            <tr>
                <th>System Name</th>
                <th>Description</th>
                <th style="width:90px">Status</th>
                <th style="width:120px" data-sort-type="number">Job Codes</th>
                <th data-no-sort>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($systems as $system): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($system['system_name']) ?></strong></td>
                    <td style="color:#555;font-size:0.9rem"><?= htmlspecialchars($system['description']) ?></td>
                    <td>
                        <?php if ($system['active']): ?>
                            <span class="badge badge-success">Active</span>
                        <?php else: ?>
                            <span class="badge badge-secondary">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:center">
                        <span class="badge badge-info"><?= (int)$system['link_count'] ?></span>
                    </td>
                    <td class="actions-col">
                        <a href="/admin/edit-system?system_id=<?= $system['system_id'] ?>" class="btn btn-transfer">Edit</a>
                        <form method="POST" action="/admin/delete-system" style="display:inline">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="system_id" value="<?= $system['system_id'] ?>">
                            <button type="submit" class="btn btn-terminate"
                                    onclick="return confirm('Delete this system? This cannot be undone.')">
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
        No systems found. <a href="/admin/new-system" class="action-link">Add one</a>.
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

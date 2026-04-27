<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Custom Fields</h2>

<p>Define custom fields that appear on person profiles. Fields marked "Show in List" appear as columns in the People directory.</p>

<div class="mb-3">
    <a href="/admin/new-custom-field" class="btn btn-transfer">Add New Field</a>
</div>

<?php if (!empty($fields)): ?>
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Order</th>
                <th>Label</th>
                <th>Key</th>
                <th>Type</th>
                <th>Required</th>
                <th>Show in List</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($fields as $f): ?>
                <tr>
                    <td><?= (int)$f['sort_order'] ?></td>
                    <td><strong><?= htmlspecialchars($f['field_label']) ?></strong></td>
                    <td><code><?= htmlspecialchars($f['field_name']) ?></code></td>
                    <td><?= htmlspecialchars($f['field_type']) ?></td>
                    <td><?= $f['is_required'] ? '<span class="badge badge-success">Yes</span>' : '<span class="badge badge-secondary">No</span>' ?></td>
                    <td><?= $f['show_in_list'] ? '<span class="badge badge-success">Yes</span>' : '<span class="badge badge-secondary">No</span>' ?></td>
                    <td><?= $f['active'] ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-secondary">Inactive</span>' ?></td>
                    <td class="actions-col">
                        <a href="/admin/edit-custom-field?field_id=<?= (int)$f['field_id'] ?>" class="btn btn-transfer">Edit</a>
                        <form method="POST" action="/admin/delete-custom-field" style="display:inline;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="field_id" value="<?= (int)$f['field_id'] ?>">
                            <button type="submit" class="btn btn-terminate"
                                onclick="return confirm('Delete custom field &quot;<?= htmlspecialchars(addslashes($f['field_label'])) ?>&quot;? All stored values will also be deleted.')">
                                Delete
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php else: ?>
    <p class="text-muted">No custom fields defined yet. <a href="/admin/new-custom-field">Add one</a>.</p>
<?php endif; ?>

<div class="quick-actions">
    <a href="/admin" class="action-btn">← Back to Admin</a>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>

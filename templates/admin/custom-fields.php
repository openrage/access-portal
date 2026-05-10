<?php include __DIR__ . '/../layout/header.php'; ?>

<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <h2 style="margin:0">Custom Fields</h2>
    <a href="/admin/new-custom-field" class="btn btn-transfer">+ Add Field</a>
</div>

<p style="color:#555;margin-bottom:20px">Define custom fields that appear on person profiles. Fields marked <strong>Show in List</strong> appear as columns in the People directory.</p>

<?php if (!empty($fields)): ?>
<div class="table-wrapper">
    <table class="data-table" data-table-id="admin-custom-fields">
        <thead>
            <tr>
                <th style="width:50px" data-sort-type="number">Order</th>
                <th>Label</th>
                <th>Key</th>
                <th style="width:90px">Type</th>
                <th style="width:90px">Required</th>
                <th style="width:100px">Show in List</th>
                <th style="width:90px">Status</th>
                <th data-no-sort>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($fields as $f): ?>
                <tr>
                    <td style="text-align:center;color:#888"><?= (int)$f['sort_order'] ?></td>
                    <td><strong><?= htmlspecialchars($f['field_label']) ?></strong></td>
                    <td><code><?= htmlspecialchars($f['field_name']) ?></code></td>
                    <td>
                        <span class="badge badge-info" style="text-transform:capitalize">
                            <?= htmlspecialchars($f['field_type']) ?>
                        </span>
                    </td>
                    <td>
                        <?= $f['is_required']
                            ? '<span class="badge badge-warning">Required</span>'
                            : '<span class="badge badge-secondary">Optional</span>' ?>
                    </td>
                    <td>
                        <?= $f['show_in_list']
                            ? '<span class="badge badge-success">Yes</span>'
                            : '<span class="badge badge-secondary">No</span>' ?>
                    </td>
                    <td>
                        <?= $f['active']
                            ? '<span class="badge badge-success">Active</span>'
                            : '<span class="badge badge-secondary">Inactive</span>' ?>
                    </td>
                    <td class="actions-col">
                        <a href="/admin/edit-custom-field?field_id=<?= (int)$f['field_id'] ?>" class="btn btn-transfer">Edit</a>
                        <form method="POST" action="/admin/delete-custom-field" style="display:inline">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="field_id" value="<?= (int)$f['field_id'] ?>">
                            <button type="submit" class="btn btn-terminate"
                                onclick="return confirm('Delete custom field &quot;<?= htmlspecialchars(addslashes($f['field_label'])) ?>&quot;?\n\nAll stored values will also be deleted.')">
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
        No custom fields defined yet. <a href="/admin/new-custom-field" class="action-link">Add one now</a>.
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

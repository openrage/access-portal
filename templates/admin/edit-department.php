<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Edit Department</h2>

<form method="POST" action="/admin/update-department" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="department_id" value="<?= $department['department_id'] ?>">

    <div class="form-group">
        <label>Department Name:</label>
        <input name="department_name" value="<?= htmlspecialchars($old['department_name'] ?? $department['department_name']) ?>" required>
        <?php if (!empty($errors['department_name'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['department_name'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label>Description:</label>
        <textarea name="description" rows="3"><?= htmlspecialchars($old['description'] ?? $department['description']) ?></textarea>
    </div>

    <div class="form-group">
        <label>
            <input type="hidden" name="active" value="0">
            <input type="checkbox" name="active" value="1" <?= ($old['active'] ?? $department['active']) ? 'checked' : '' ?>> Active
        </label>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Update Department</button>
        <a href="/admin/departments" class="btn btn-transfer">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>

<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Add New Department</h2>

<form method="POST" action="/admin/create-department" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

    <div class="form-group">
        <label>Department Name:</label>
        <input name="department_name" value="<?= htmlspecialchars($old['department_name'] ?? '') ?>" required>
        <?php if (!empty($errors['department_name'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['department_name'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label>Description:</label>
        <textarea name="description" rows="3"><?= htmlspecialchars($old['description'] ?? '') ?></textarea>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Create Department</button>
        <a href="/admin/departments" class="btn">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>

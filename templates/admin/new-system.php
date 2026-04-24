<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Add New System</h2>

<form method="POST" action="/admin/create-system" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

    <div class="form-group">
        <label>System Name:</label>
        <input name="system_name" value="<?= htmlspecialchars($old['system_name'] ?? '') ?>" required>
        <?php if (!empty($errors['system_name'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['system_name'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label>Description:</label>
        <textarea name="description" rows="3"><?= htmlspecialchars($old['description'] ?? '') ?></textarea>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Create System</button>
        <a href="/admin/systems" class="btn">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>
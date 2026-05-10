<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Edit System</h2>

<form method="POST" action="/admin/update-system" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="system_id" value="<?= $system['system_id'] ?>">

    <div class="form-group">
        <label>System Name:</label>
        <input name="system_name" value="<?= htmlspecialchars($old['system_name'] ?? $system['system_name']) ?>" required>
        <?php if (!empty($errors['system_name'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['system_name'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label>Description:</label>
        <textarea name="description" rows="3"><?= htmlspecialchars($old['description'] ?? $system['description']) ?></textarea>
    </div>

    <div class="form-group">
        <label>
            <input type="hidden" name="active" value="0">
            <input type="checkbox" name="active" value="1" <?= ($old['active'] ?? $system['active']) ? 'checked' : '' ?>> Active
        </label>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Update System</button>
        <a href="/admin/systems" class="btn btn-transfer">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>
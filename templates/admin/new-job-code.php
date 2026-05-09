<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Add New Job Code</h2>

<form method="POST" action="/admin/create-job-code" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

    <div class="form-group">
        <label>Job Code:</label>
        <input name="job_code" value="<?= htmlspecialchars($old['job_code'] ?? '') ?>" required>
        <?php if (!empty($errors['job_code'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['job_code'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label>Description:</label>
        <textarea name="description" rows="3"><?= htmlspecialchars($old['description'] ?? '') ?></textarea>
    </div>

    <div class="form-group">
        <label>
            <input type="hidden" name="is_management" value="0">
            <input type="checkbox" name="is_management" value="1"
                   <?= (!empty($old['is_management']) && $old['is_management'] === '1') ? 'checked' : '' ?>>
            Management role — eligible to appear in the Manager dropdown
        </label>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Create Job Code</button>
        <a href="/admin/job-codes" class="btn">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>
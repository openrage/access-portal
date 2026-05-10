<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Edit Job Code</h2>

<form method="POST" action="/admin/update-job-code" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="job_code_id" value="<?= $jobCode['job_code_id'] ?>">

    <div class="form-group">
        <label>Job Code:</label>
        <input name="job_code" value="<?= htmlspecialchars($old['job_code'] ?? $jobCode['job_code']) ?>" required>
        <?php if (!empty($errors['job_code'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['job_code'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label>Description:</label>
        <textarea name="description" rows="3"><?= htmlspecialchars($old['description'] ?? $jobCode['description']) ?></textarea>
    </div>

    <div class="form-group">
        <label>
            <input type="hidden" name="active" value="0">
            <input type="checkbox" name="active" value="1" <?= ($old['active'] ?? $jobCode['active']) ? 'checked' : '' ?>> Active
        </label>
    </div>

    <div class="form-group">
        <label>
            <input type="hidden" name="is_management" value="0">
            <input type="checkbox" name="is_management" value="1"
                   <?= (array_key_exists('is_management', $old)
                        ? $old['is_management'] === '1'
                        : !empty($jobCode['is_management'])) ? 'checked' : '' ?>>
            Management role — eligible to appear in the Manager dropdown
        </label>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Update Job Code</button>
        <a href="/admin/job-codes" class="btn btn-transfer">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>
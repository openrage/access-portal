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

    <div class="form-section-header">Job Codes</div>
    <p style="color:#555;margin:0 0 16px;font-size:0.9rem">
        Check the job codes that belong to this department. When a user selects this department
        on a New Hire or Transfer form, only these codes will be shown (or all codes if none are assigned).
    </p>

    <?php if (!empty($allJobCodes)): ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:8px 24px;margin-bottom:20px">
        <?php foreach ($allJobCodes as $jc):
            $jcId     = (int)$jc['job_code_id'];
            $checked  = in_array($jcId, $assignedJobCodeIds, true) ? 'checked' : '';
            $inactive = !$jc['active'] ? ' <span style="color:#aaa;font-size:0.8rem">(inactive)</span>' : '';
        ?>
        <label style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;padding:6px 8px;border-radius:4px;border:1px solid #e5e9f0;background:#fafbfc">
            <input type="checkbox" name="job_code_ids[]" value="<?= $jcId ?>" <?= $checked ?> style="margin-top:3px;flex-shrink:0">
            <span>
                <strong><?= htmlspecialchars($jc['job_code']) ?></strong><?= $inactive ?>
                <?php if (!empty($jc['description'])): ?>
                    <br><span style="color:#666;font-size:0.85rem"><?= htmlspecialchars($jc['description']) ?></span>
                <?php endif; ?>
            </span>
        </label>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
        <p style="color:#888;font-style:italic">No job codes exist yet. <a href="/admin/new-job-code">Add a job code</a> first.</p>
    <?php endif; ?>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Update Department</button>
        <a href="/admin/departments" class="btn btn-transfer">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>

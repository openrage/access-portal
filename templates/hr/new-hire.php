<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>New Hire Request</h2>

<form method="POST" action="/hr/new-hire" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

    <div class="form-section-header">Employee Information</div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0 24px">
        <div class="form-group">
            <label>First Name <span style="color:#dc3545">*</span></label>
            <input type="text" name="first_name" value="<?= htmlspecialchars($old['first_name'] ?? '') ?>" required>
            <?php if (!empty($errors['first_name'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['first_name'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Last Name <span style="color:#dc3545">*</span></label>
            <input type="text" name="last_name" value="<?= htmlspecialchars($old['last_name'] ?? '') ?>" required>
            <?php if (!empty($errors['last_name'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['last_name'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Badge Number <span style="color:#dc3545">*</span></label>
            <input type="text" name="badge_number" inputmode="numeric"
                   value="<?= htmlspecialchars($old['badge_number'] ?? '') ?>"
                   required pattern="\d{7}" maxlength="7" placeholder="7 digits">
            <?php if (!empty($errors['badge_number'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['badge_number'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Prox Card Number <span style="color:#dc3545">*</span></label>
            <input type="text" name="prox_card_number" inputmode="numeric"
                   value="<?= htmlspecialchars($old['prox_card_number'] ?? '') ?>"
                   required pattern="\d{8}" maxlength="8" placeholder="8 digits">
            <?php if (!empty($errors['prox_card_number'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['prox_card_number'])) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="form-group">
        <label>Start Date <span style="color:#dc3545">*</span></label>
        <input type="date" name="effective_date" value="<?= htmlspecialchars($old['effective_date'] ?? '') ?>" required>
        <?php if (!empty($errors['effective_date'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['effective_date'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-section-header">Department &amp; Position</div>

    <div class="form-group">
        <label>Department</label>
        <?php $selectedDeptId = (int)($old['department_id'] ?? 0); ?>
        <select name="department_id">
            <option value="">— none —</option>
            <?php foreach ($departments as $dept): ?>
                <option value="<?= $dept['department_id'] ?>"
                    <?= $selectedDeptId === (int)$dept['department_id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($dept['department_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="form-section-header" style="margin-top:0">Position Assignment</div>

    <div class="form-group">
        <label>Position(s) <span style="color:#dc3545">*</span></label>
        <select name="job_codes[]" multiple required class="multi-select">
            <?php foreach ($jobCodes as $jc):
                $id = (int)$jc['job_code_id'];
                $selected = in_array($id, array_map('intval', $old['job_codes'] ?? []), true) ? ' selected' : '';
                $label = htmlspecialchars($jc['job_code'] . ' — ' . $jc['description']);
            ?>
                <option value="<?= $id ?>"<?= $selected ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['job_codes'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['job_codes'])) ?></div>
        <?php endif; ?>
        <div class="help-text">Hold Ctrl (Windows) or Cmd (Mac) to select multiple. Up to 3 positions.</div>
    </div>

    <div class="form-group">
        <label>Notes</label>
        <textarea name="notes" rows="3"><?= htmlspecialchars($old['notes'] ?? '') ?></textarea>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Submit New Hire Request</button>
        <a href="/hr/requests" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>

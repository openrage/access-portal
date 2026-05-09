<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Rehire Request</h2>

<!-- Person context -->
<div class="info-strip" style="margin-bottom:24px">
    <div class="info-strip-item">
        <div class="info-label">Employee</div>
        <strong><?= htmlspecialchars($person['first_name'] . ' ' . $person['last_name']) ?></strong>
    </div>
    <div class="info-strip-item">
        <div class="info-label">Badge</div>
        <strong><?= htmlspecialchars($badge) ?></strong>
    </div>
    <div class="info-strip-item">
        <div class="info-label">Previous Positions</div>
        <span style="color:#555"><?= htmlspecialchars(implode(', ', $curDesc) ?: 'None') ?></span>
    </div>
</div>

<form method="POST" action="/hr/rehire" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="badge_number" value="<?= htmlspecialchars($old['badge_number'] ?? $badge) ?>">

    <div class="form-section-header">Employee Information</div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0 24px">
        <div class="form-group">
            <label>First Name <span style="color:#dc3545">*</span></label>
            <input type="text" name="first_name"
                   value="<?= htmlspecialchars($old['first_name'] ?? $person['first_name'] ?? '') ?>" required>
            <?php if (!empty($errors['first_name'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['first_name'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Last Name <span style="color:#dc3545">*</span></label>
            <input type="text" name="last_name"
                   value="<?= htmlspecialchars($old['last_name'] ?? $person['last_name'] ?? '') ?>" required>
            <?php if (!empty($errors['last_name'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['last_name'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Prox Card Number <span style="color:#dc3545">*</span></label>
            <input type="text" name="prox_card_number" inputmode="numeric"
                   pattern="\d{8}" maxlength="8" placeholder="8 digits"
                   value="<?= htmlspecialchars($old['prox_card_number'] ?? '') ?>" required>
            <?php if (!empty($errors['prox_card_number'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['prox_card_number'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label style="font-weight:700">&#128197; Rehire / Start Date <span style="color:#dc3545">*</span></label>
            <input type="date" name="effective_date"
                   value="<?= htmlspecialchars($old['effective_date'] ?? '') ?>" required
                   style="font-size:1rem;font-weight:600">
            <?php if (!empty($errors['effective_date'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['effective_date'])) ?></div>
            <?php endif; ?>
            <div style="font-size:0.78rem;color:#718096;margin-top:4px">
                Date the employee resumes work and access should be restored.
            </div>
        </div>
    </div>

    <div class="form-section-header">Position Assignment</div>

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

    <?php include __DIR__ . '/_custom_fields.php'; ?>

    <div class="form-group">
        <label>Notes</label>
        <textarea name="notes" rows="3"><?= htmlspecialchars($old['notes'] ?? '') ?></textarea>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-rehire">Submit Rehire Request</button>
        <a href="/hr/terminated-people" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>

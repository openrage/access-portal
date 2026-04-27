<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Transfer Request</h2>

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
        <div class="info-label">Current Department</div>
        <span style="color:#555"><?= htmlspecialchars($person['department_name'] ?? '—') ?></span>
    </div>
    <div class="info-strip-item">
        <div class="info-label">Current Positions</div>
        <span style="color:#555"><?= htmlspecialchars(implode(', ', $curDesc) ?: '—') ?></span>
    </div>
</div>

<form method="POST" action="/hr/transfer" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="badge_number" value="<?= htmlspecialchars($old['badge_number'] ?? $badge) ?>">

    <div class="form-section-header">Transfer Details</div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0 24px">
        <div class="form-group">
            <label>Effective Date <span style="color:#dc3545">*</span></label>
            <input type="date" name="effective_date"
                   value="<?= htmlspecialchars($old['effective_date'] ?? '') ?>" required>
            <?php if (!empty($errors['effective_date'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['effective_date'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Prox Card Number <span style="color:#dc3545">*</span></label>
            <input type="text" name="prox_card_number" inputmode="numeric"
                   pattern="\d{8}" maxlength="8" placeholder="8 digits"
                   value="<?= htmlspecialchars($old['prox_card_number'] ?? $proxCard) ?>" required>
            <?php if (!empty($errors['prox_card_number'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['prox_card_number'])) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="form-section-header">New Department &amp; Position(s)</div>

    <div class="form-group">
        <label>New Department</label>
        <?php $selectedDeptId = (int)($old['department_id'] ?? 0); ?>
        <select name="department_id">
            <option value="">— unchanged —</option>
            <?php foreach ($departments as $dept): ?>
                <option value="<?= $dept['department_id'] ?>"
                    <?= $selectedDeptId === (int)$dept['department_id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($dept['department_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <div class="help-text">Leave blank to keep the current department.</div>
    </div>

    <div class="form-section-header" style="margin-top:0">New Position(s)</div>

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
        <button type="submit" class="btn btn-transfer">Submit Transfer Request</button>
        <a href="/people" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>

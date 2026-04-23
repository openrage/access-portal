<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>New Hire Request</h2>

<form method="POST" action="/hr/new-hire" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <div class="form-group">
        <label>First Name:</label>
        <input name="first_name" value="<?= htmlspecialchars($old['first_name'] ?? '') ?>" required>
        <?php if (!empty($errors['first_name'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['first_name'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label>Last Name:</label>
        <input name="last_name" value="<?= htmlspecialchars($old['last_name'] ?? '') ?>" required>
        <?php if (!empty($errors['last_name'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['last_name'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label>Badge Number:</label>
        <input name="badge_number" value="<?= htmlspecialchars($old['badge_number'] ?? '') ?>" required pattern="\d{7}" maxlength="7">
        <?php if (!empty($errors['badge_number'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['badge_number'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label>Prox Card Number:</label>
        <input name="prox_card_number" value="<?= htmlspecialchars($old['prox_card_number'] ?? '') ?>" required pattern="\d{8}" maxlength="8">
        <?php if (!empty($errors['prox_card_number'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['prox_card_number'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label>Start Date:</label>
        <input name="effective_date" type="date" value="<?= htmlspecialchars($old['effective_date'] ?? '') ?>" required>
        <?php if (!empty($errors['effective_date'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['effective_date'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label>Position(s) (select up to 3):</label>
        <select name="job_codes[]" multiple size="10" required>
            <?php foreach ($jobCodes as $jc): 
                $id = (int)$jc['job_code_id'];
                $selected = in_array($id, array_map('intval', $old['job_codes'] ?? []), true) ? ' selected' : '';
                $label = htmlspecialchars($jc['job_code'] . ' ' . $jc['description']);
            ?>
                <option value="<?= $id ?>"<?= $selected ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['job_codes'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['job_codes'])) ?></div>
        <?php endif; ?>
        <p class="help-text">Hold Ctrl (Windows) or Cmd (Mac) to select multiple.</p>
    </div>

    <div class="form-group">
        <label>Notes:</label>
        <textarea name="notes" rows="4"><?= htmlspecialchars($old['notes'] ?? '') ?></textarea>
    </div>

    <button type="submit" class="submit-btn">Submit New Hire Request</button>
</form>

<div class="quick-actions">
    <a href="/hr/requests" class="action-btn">← Back to HR Requests</a>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>

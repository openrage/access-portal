<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Termination Request</h2>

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
        <div class="info-label">Department</div>
        <span style="color:#555"><?= htmlspecialchars($person['department_name'] ?? '—') ?></span>
    </div>
    <div class="info-strip-item">
        <div class="info-label">Positions to be Removed</div>
        <span style="color:#7a1a22"><?= htmlspecialchars(implode(', ', $curDesc) ?: '—') ?></span>
    </div>
</div>

<div class="callout callout-danger" style="margin-bottom:24px">
    This will mark the employee as <strong>terminated</strong> and remove all position assignments.
    This action is logged and can be reviewed in the Audit Log.
</div>

<form method="POST" action="/hr/termination" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="badge_number" value="<?= htmlspecialchars($old['badge_number'] ?? $badge) ?>">

    <div class="form-section-header">Termination Details</div>

    <div class="callout callout-danger">
        <div class="callout-title">&#9888; Compliance Window</div>
        <div class="text-sm">
            IT must remove all system access within <strong><?= (int)($complianceHours ?? 72) ?> hours</strong> of the
            termination effective date. Requests not completed within this window are automatically flagged
            <strong>Out of Compliance</strong>.
        </div>
    </div>

    <div class="form-grid-2">
        <div class="form-group">
            <label style="font-weight:700">Last Day / Effective Date <span class="required">*</span></label>
            <input type="date" name="effective_date"
                   value="<?= htmlspecialchars($old['effective_date'] ?? '') ?>" required
                   style="font-size:1rem;font-weight:600">
            <?php if (!empty($errors['effective_date'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['effective_date'])) ?></div>
            <?php endif; ?>
            <div class="help-text">
                IT deadline = this date + <?= (int)($complianceHours ?? 72) ?>h
            </div>
        </div>

        <div class="form-group">
            <label>Prox Card Number <span class="text-muted" style="font-weight:400">(optional)</span></label>
            <input type="text" name="prox_card_number" inputmode="numeric"
                   pattern="\d{8}" maxlength="8" placeholder="8 digits"
                   value="<?= htmlspecialchars($old['prox_card_number'] ?? $proxCard) ?>">
            <?php if (!empty($errors['prox_card_number'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['prox_card_number'])) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <?php include __DIR__ . '/_custom_fields.php'; ?>

    <div class="form-group">
        <label>Notes</label>
        <textarea name="notes" rows="3"><?= htmlspecialchars($old['notes'] ?? '') ?></textarea>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-terminate">Submit Termination Request</button>
        <a href="/people" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>

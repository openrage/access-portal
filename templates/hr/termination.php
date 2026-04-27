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

<!-- Warning notice -->
<div style="background:#fde8ea;border:1px solid #f5c6cb;border-left:4px solid #dc3545;
            border-radius:6px;padding:12px 16px;margin-bottom:24px;
            font-size:0.92rem;color:#721c24">
    This will mark the employee as <strong>terminated</strong> and remove all position assignments.
    This action is logged and can be reviewed in the Audit Log.
</div>

<form method="POST" action="/hr/termination" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="badge_number" value="<?= htmlspecialchars($old['badge_number'] ?? $badge) ?>">

    <div class="form-section-header">Termination Details</div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0 24px">
        <div class="form-group">
            <label>Termination Date <span style="color:#dc3545">*</span></label>
            <input type="date" name="effective_date"
                   value="<?= htmlspecialchars($old['effective_date'] ?? '') ?>" required>
            <?php if (!empty($errors['effective_date'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['effective_date'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Prox Card Number <span style="color:#888;font-weight:400">(optional)</span></label>
            <input type="text" name="prox_card_number" inputmode="numeric"
                   pattern="\d{8}" maxlength="8" placeholder="8 digits"
                   value="<?= htmlspecialchars($old['prox_card_number'] ?? $proxCard) ?>">
            <?php if (!empty($errors['prox_card_number'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['prox_card_number'])) ?></div>
            <?php endif; ?>
        </div>
    </div>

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

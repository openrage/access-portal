<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Termination Request</h2>

<p><strong><?= htmlspecialchars($person["first_name"] . " " . $person["last_name"]) ?></strong>
    (Badge <?= htmlspecialchars($badge) ?>)</p>

<p><strong>Current positions (will be removed):</strong> <?= htmlspecialchars(implode(", ", $curDesc)) ?></p>

<form method="POST" action="/hr/termination" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="badge_number" value="<?= htmlspecialchars($old['badge_number'] ?? $badge) ?>" />

    <div class="form-group">
        <label>Termination Date:</label>
        <input name="effective_date" type="date" value="<?= htmlspecialchars($old['effective_date'] ?? '') ?>" required>
        <?php if (!empty($errors['effective_date'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['effective_date'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label>Prox Card Number (optional):</label>
        <input name="prox_card_number" pattern="\d{8}" maxlength="8" value="<?= htmlspecialchars($old['prox_card_number'] ?? $proxCard) ?>">
        <?php if (!empty($errors['prox_card_number'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['prox_card_number'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label>Notes:</label>
        <textarea name="notes" rows="5"><?= htmlspecialchars($old['notes'] ?? '') ?></textarea>
    </div>

    <button type="submit" class="submit-btn">Submit Termination Request</button>
</form>

<div class="quick-actions">
    <a href="/people" class="action-btn">← Back to People</a>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>
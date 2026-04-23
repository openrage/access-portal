<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Transfer Request</h2>

<p><strong><?= htmlspecialchars($person["first_name"] . " " . $person["last_name"]) ?></strong> 
   (Badge <?= $badgeEsc ?>)</p>

<p><strong>Current positions:</strong> <?= htmlspecialchars(implode(", ", $curDesc)) ?></p>

<form method="POST" action="/hr/transfer" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="badge_number" value="<?= $badgeEsc ?>"/>

    <div class="form-group">
        <label>Effective Date:</label>
        <input name="effective_date" type="date" required>
    </div>

    <div class="form-group">
        <label>Prox Card Number:</label>
        <input name="prox_card_number" required pattern="\d{8}" maxlength="8" value="<?= $proxPrefill ?>">
    </div>

    <div class="form-group">
        <label>New Position(s) (select up to 3):</label>
        <select name="job_codes[]" multiple size="10" required>
            <?= $options ?>
        </select>
        <p class="help-text">Hold Ctrl (Windows) or Cmd (Mac) to select multiple.</p>
    </div>

    <div class="form-group">
        <label>Notes:</label>
        <textarea name="notes" rows="4"></textarea>
    </div>

    <button type="submit" class="submit-btn">Submit Transfer Request</button>
</form>

<div class="quick-actions">
    <a href="/people" class="action-btn">← Back to People</a>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>

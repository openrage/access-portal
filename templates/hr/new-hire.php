<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>New Hire Request</h2>

<form method="POST" action="/hr/new-hire" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <div class="form-group">
        <label>First Name:</label>
        <input name="first_name" required>
    </div>

    <div class="form-group">
        <label>Last Name:</label>
        <input name="last_name" required>
    </div>

    <div class="form-group">
        <label>Badge Number:</label>
        <input name="badge_number" required pattern="\d{7}" maxlength="7">
    </div>

    <div class="form-group">
        <label>Prox Card Number:</label>
        <input name="prox_card_number" required pattern="\d{8}" maxlength="8">
    </div>

    <div class="form-group">
        <label>Start Date:</label>
        <input name="effective_date" type="date" required>
    </div>

    <div class="form-group">
        <label>Position(s) (select up to 3):</label>
        <select name="job_codes[]" multiple size="10" required>
            <?php foreach ($jobCodes as $jc): 
                $label = htmlspecialchars($jc["job_code"] . " " . $jc["description"]);
            ?>
                <option value="<?= (int)$jc["job_code_id"] ?>"><?= $label ?></option>
            <?php endforeach; ?>
        </select>
        <p class="help-text">Hold Ctrl (Windows) or Cmd (Mac) to select multiple.</p>
    </div>

    <div class="form-group">
        <label>Notes:</label>
        <textarea name="notes" rows="4"></textarea>
    </div>

    <button type="submit" class="submit-btn">Submit New Hire Request</button>
</form>

<div class="quick-actions">
    <a href="/hr/requests" class="action-btn">← Back to HR Requests</a>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>

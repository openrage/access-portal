<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
// Merge DB values with POST repopulation for core fields
$v = function(string $key) use ($person, $old): string {
    return htmlspecialchars((string)(array_key_exists($key, $old) ? ($old[$key] ?? '') : ($person[$key] ?? '')));
};
$statusLabel = ($person['status'] === 'active') ? 'Active' : 'Terminated';
$hireDate    = !empty($person['hire_date'])
    ? date('F j, Y', strtotime((string)$person['hire_date']))
    : '—';
?>

<h2>Edit Person — <?= htmlspecialchars($person['first_name'] . ' ' . $person['last_name']) ?></h2>

<form method="POST" action="/people/edit" class="form-container">
    <input type="hidden" name="csrf_token"  value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="person_id"   value="<?= (int)$person['person_id'] ?>">

    <!-- ══════════════════════════════════════
         SECTION 1 — CORE INFORMATION
    ══════════════════════════════════════ -->
    <h3 style="margin-top:0; border-bottom:1px solid #ddd; padding-bottom:8px;">Core Information</h3>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:0 24px;">

        <div class="form-group">
            <label>First Name <span style="color:red">*</span></label>
            <input type="text" name="first_name" value="<?= $v('first_name') ?>" required>
            <?php if (!empty($errors['first_name'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['first_name'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Last Name <span style="color:red">*</span></label>
            <input type="text" name="last_name" value="<?= $v('last_name') ?>" required>
            <?php if (!empty($errors['last_name'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['last_name'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Prox Card Number</label>
            <input type="text" name="prox_card_number" value="<?= $v('prox_card_number') ?>"
                   inputmode="numeric" pattern="\d{8}" maxlength="8" placeholder="8 digits, optional">
            <?php if (!empty($errors['prox_card_number'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['prox_card_number'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Department</label>
            <input type="text" name="department" value="<?= $v('department') ?>">
            <?php if (!empty($errors['department'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['department'])) ?></div>
            <?php endif; ?>
        </div>

    </div>

    <!-- Read-only info row -->
    <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:0 24px; background:#f8f9fa; border:1px solid #e9ecef; border-radius:4px; padding:12px 16px; margin-bottom:20px;">
        <div>
            <div style="font-size:11px; text-transform:uppercase; color:#6c757d; letter-spacing:.05em; margin-bottom:2px;">Badge Number</div>
            <strong><?= htmlspecialchars((string)$person['badge_number']) ?></strong>
            <div style="font-size:11px; color:#6c757d; margin-top:2px;">Not editable — use HR workflows to change</div>
        </div>
        <div>
            <div style="font-size:11px; text-transform:uppercase; color:#6c757d; letter-spacing:.05em; margin-bottom:2px;">Status</div>
            <?php if ($person['status'] === 'active'): ?>
                <span class="badge badge-success"><?= $statusLabel ?></span>
            <?php else: ?>
                <span class="badge badge-secondary"><?= $statusLabel ?></span>
            <?php endif; ?>
            <div style="font-size:11px; color:#6c757d; margin-top:2px;">Use Transfer / Terminate / Rehire workflows to change</div>
        </div>
        <div>
            <div style="font-size:11px; text-transform:uppercase; color:#6c757d; letter-spacing:.05em; margin-bottom:2px;">Hire Date</div>
            <strong><?= htmlspecialchars($hireDate) ?></strong>
            <div style="font-size:11px; color:#6c757d; margin-top:2px;">Derived from HR requests — not editable here</div>
        </div>
    </div>

    <?php if (!empty($fields)): ?>
    <!-- ══════════════════════════════════════
         SECTION 2 — CUSTOM FIELDS
    ══════════════════════════════════════ -->
    <h3 style="border-bottom:1px solid #ddd; padding-bottom:8px;">Custom Fields</h3>

    <?php foreach ($fields as $f):
        $fid      = (int)$f['field_id'];
        $key      = 'cf_' . $fid;
        $label    = $f['field_label'];
        $required = (bool)$f['is_required'];
        $type     = $f['field_type'];
        $value    = array_key_exists($key, $old) ? ($old[$key] ?? '') : ($f['field_value'] ?? '');
    ?>
        <div class="form-group">
            <label>
                <?= htmlspecialchars($label) ?>
                <?php if ($required): ?><span style="color:red">*</span><?php endif; ?>
            </label>

            <?php if ($type === 'text'): ?>
                <input type="text" name="<?= $key ?>" value="<?= htmlspecialchars((string)$value) ?>"
                       <?= $required ? 'required' : '' ?>>

            <?php elseif ($type === 'number'): ?>
                <input type="number" step="any" name="<?= $key ?>" value="<?= htmlspecialchars((string)$value) ?>"
                       <?= $required ? 'required' : '' ?>>

            <?php elseif ($type === 'date'): ?>
                <?php $dateVal = strlen((string)$value) >= 10 ? substr((string)$value, 0, 10) : (string)$value; ?>
                <input type="date" name="<?= $key ?>" value="<?= htmlspecialchars($dateVal) ?>"
                       <?= $required ? 'required' : '' ?>>

            <?php elseif ($type === 'boolean'): ?>
                <select name="<?= $key ?>" <?= $required ? 'required' : '' ?>>
                    <option value="">— select —</option>
                    <option value="1" <?= $value === '1' ? 'selected' : '' ?>>Yes</option>
                    <option value="0" <?= $value === '0' ? 'selected' : '' ?>>No</option>
                </select>

            <?php elseif ($type === 'select'):
                $options = [];
                if (!empty($f['field_options'])) {
                    $decoded = json_decode($f['field_options'], true);
                    if (is_array($decoded)) $options = $decoded;
                }
            ?>
                <select name="<?= $key ?>" <?= $required ? 'required' : '' ?>>
                    <option value="">— select —</option>
                    <?php foreach ($options as $opt): ?>
                        <option value="<?= htmlspecialchars($opt) ?>"
                            <?= $value === $opt ? 'selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <?php if (!empty($errors[$key])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors[$key])) ?></div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <?php endif; ?>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Save Changes</button>
        <a href="/people" class="btn">Cancel</a>
    </div>
</form>

<div class="quick-actions">
    <a href="/people" class="action-btn">← Back to People</a>
    <?php if ($person['status'] === 'active'): ?>
        <a href="/hr/transfer?badge=<?= htmlspecialchars((string)$person['badge_number']) ?>" class="action-btn">Transfer</a>
        <a href="/hr/termination?badge=<?= htmlspecialchars((string)$person['badge_number']) ?>" class="action-btn">Terminate</a>
    <?php else: ?>
        <a href="/hr/rehire?badge=<?= htmlspecialchars((string)$person['badge_number']) ?>" class="action-btn">Rehire</a>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>

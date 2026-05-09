<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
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
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="person_id"  value="<?= (int)$person['person_id'] ?>">

    <!-- Read-only identity strip -->
    <div class="info-strip" style="margin-bottom:24px">
        <div class="info-strip-item">
            <div class="info-label">Badge Number</div>
            <strong><?= htmlspecialchars((string)$person['badge_number']) ?></strong>
            <div class="info-note">Use HR workflows to change</div>
        </div>
        <div class="info-strip-item">
            <div class="info-label">Status</div>
            <?php if ($person['status'] === 'active'): ?>
                <span class="badge badge-success"><?= $statusLabel ?></span>
            <?php else: ?>
                <span class="badge badge-secondary"><?= $statusLabel ?></span>
            <?php endif; ?>
            <div class="info-note">Transfer / Terminate / Rehire to change</div>
        </div>
        <div class="info-strip-item">
            <div class="info-label">Hire Date</div>
            <strong><?= htmlspecialchars($hireDate) ?></strong>
            <div class="info-note">Derived from HR requests</div>
        </div>
        <div class="info-strip-item">
            <div class="info-label">Current Positions</div>
            <?php if (!empty($currentPositions)): ?>
                <span><?= htmlspecialchars(implode(', ', $currentPositions)) ?></span>
            <?php else: ?>
                <span style="color:#aaa">None assigned</span>
            <?php endif; ?>
            <div class="info-note">Use <a href="/hr/transfer?badge=<?= htmlspecialchars((string)$person['badge_number']) ?>">Transfer</a> to change</div>
        </div>
    </div>

    <!-- Core fields -->
    <div class="form-section-header">Core Information</div>

    <div class="form-grid-2">
        <div class="form-group">
            <label>First Name <span class="required">*</span></label>
            <input type="text" name="first_name" value="<?= $v('first_name') ?>" required>
            <?php if (!empty($errors['first_name'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['first_name'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Last Name <span class="required">*</span></label>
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
            <?php $selectedDeptId = (int)(array_key_exists('department_id', $old) ? ($old['department_id'] ?? 0) : ($person['department_id'] ?? 0)); ?>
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
    </div>

    <?php if (!empty($fields)): ?>
    <!-- Custom fields -->
    <div class="form-section-header">Custom Fields</div>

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
                <?php if ($required): ?><span class="required">*</span><?php endif; ?>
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

            <?php elseif ($type === 'person'):
                // The `manager` field is scoped to people who currently hold
                // an active management job code. Every other person-type
                // custom field still gets the full active-people list.
                $isManagerField = (($f['field_name'] ?? '') === 'manager');
                $personPool     = $isManagerField ? ($managementPeople ?? []) : $activePeople;
            ?>
                <select name="<?= $key ?>" <?= $required ? 'required' : '' ?>>
                    <option value="">— none —</option>
                    <?php foreach ($personPool as $ap):
                        $apId = (int)$ap['person_id'];
                        $apLabel = htmlspecialchars($ap['last_name'] . ', ' . $ap['first_name'] . ' (' . $ap['badge_number'] . ')');
                        $selected = (string)$apId === (string)$value ? ' selected' : '';
                    ?>
                        <option value="<?= $apId ?>"<?= $selected ?>><?= $apLabel ?></option>
                    <?php endforeach; ?>
                    <?php if ($isManagerField && empty($personPool)): ?>
                        <option value="" disabled>(no employees currently hold a management job code)</option>
                    <?php endif; ?>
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
        <a href="/people" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<div class="quick-actions">
    <a href="/people" class="action-btn">&#8592; Back to People</a>
    <?php if ($person['status'] === 'active'): ?>
        <a href="/hr/transfer?badge=<?= htmlspecialchars((string)$person['badge_number']) ?>" class="action-btn">Transfer</a>
        <a href="/hr/termination?badge=<?= htmlspecialchars((string)$person['badge_number']) ?>" class="action-btn" style="background:#9f2a2a">Terminate</a>
    <?php else: ?>
        <a href="/hr/rehire?badge=<?= htmlspecialchars((string)$person['badge_number']) ?>" class="action-btn" style="background:#198754">Rehire</a>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>

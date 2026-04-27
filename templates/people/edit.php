<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Edit Custom Fields — <?= htmlspecialchars($person['first_name'] . ' ' . $person['last_name']) ?></h2>

<p style="color:#666; margin-bottom:20px;">
    Badge: <strong><?= htmlspecialchars((string)$person['badge_number']) ?></strong>
    <?php if (!empty($person['prox_card_number'])): ?>
        &nbsp;|&nbsp; Prox Card: <strong><?= htmlspecialchars((string)$person['prox_card_number']) ?></strong>
    <?php endif; ?>
</p>

<?php if (empty($fields)): ?>
    <p>No custom fields have been defined yet. <a href="/admin/custom-fields">Manage custom fields</a>.</p>
<?php else: ?>

<form method="POST" action="/people/edit" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="person_id" value="<?= (int)$person['person_id'] ?>">

    <?php foreach ($fields as $f):
        $fid      = (int)$f['field_id'];
        $key      = 'cf_' . $fid;
        $label    = htmlspecialchars($f['field_label']);
        $required = (bool)$f['is_required'];
        $type     = $f['field_type'];

        // Determine current value: prefer POST (error repopulation), then DB value
        $value = $old[$key] ?? $f['field_value'] ?? '';
    ?>
        <div class="form-group">
            <label>
                <?= $label ?>
                <?php if ($required): ?><span style="color:red">*</span><?php endif; ?>
            </label>

            <?php if ($type === 'text'): ?>
                <input type="text" name="<?= $key ?>" value="<?= htmlspecialchars((string)$value) ?>"
                       <?= $required ? 'required' : '' ?>>

            <?php elseif ($type === 'number'): ?>
                <input type="number" step="any" name="<?= $key ?>" value="<?= htmlspecialchars((string)$value) ?>"
                       <?= $required ? 'required' : '' ?>>

            <?php elseif ($type === 'date'): ?>
                <input type="date" name="<?= $key ?>"
                       value="<?= htmlspecialchars((string)(strlen((string)$value) >= 10 ? substr((string)$value, 0, 10) : $value)) ?>"
                       <?= $required ? 'required' : '' ?>>

            <?php elseif ($type === 'boolean'): ?>
                <select name="<?= $key ?>" <?= $required ? 'required' : '' ?>>
                    <option value="">— select —</option>
                    <option value="1" <?= $value === '1' ? 'selected' : '' ?>>Yes</option>
                    <option value="0" <?= $value === '0' ? 'selected' : '' ?>>No</option>
                </select>

            <?php elseif ($type === 'select'): ?>
                <?php
                $options = [];
                if (!empty($f['field_options'])) {
                    $decoded = json_decode($f['field_options'], true);
                    if (is_array($decoded)) {
                        $options = $decoded;
                    }
                }
                ?>
                <select name="<?= $key ?>" <?= $required ? 'required' : '' ?>>
                    <option value="">— select —</option>
                    <?php foreach ($options as $opt): ?>
                        <option value="<?= htmlspecialchars($opt) ?>"
                            <?= $value === $opt ? 'selected' : '' ?>>
                            <?= htmlspecialchars($opt) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

            <?php endif; ?>

            <?php if (!empty($errors[$key])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors[$key])) ?></div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Save Custom Fields</button>
        <a href="/people" class="btn">Cancel</a>
    </div>
</form>

<?php endif; ?>

<div class="quick-actions">
    <a href="/people" class="action-btn">← Back to People</a>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>

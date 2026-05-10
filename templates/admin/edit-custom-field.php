<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Edit Custom Field</h2>

<?php
$current = array_merge($field, $old);
$currentType = $current['field_type'] ?? 'text';

// Decode stored options into textarea text
$storedOptionsText = '';
if (!empty($current['field_options'])) {
    $decoded = json_decode($current['field_options'], true);
    if (is_array($decoded)) {
        $storedOptionsText = implode("\n", $decoded);
    }
}
// If user just submitted, prefer the raw posted value
if (!empty($old['field_options'])) {
    $storedOptionsText = $old['field_options'];
}
?>

<form method="POST" action="/admin/update-custom-field" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="field_id" value="<?= (int)$field['field_id'] ?>">

    <div class="form-group">
        <label>Label <span style="color:red">*</span></label>
        <input name="field_label" value="<?= htmlspecialchars($current['field_label'] ?? '') ?>" required>
        <?php if (!empty($errors['field_label'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['field_label'])) ?></div>
        <?php endif; ?>
        <small class="form-hint">Internal key: <code><?= htmlspecialchars($field['field_name']) ?></code>
            (auto-generated from original label, not editable).</small>
    </div>

    <div class="form-group">
        <label>Field Type <span style="color:red">*</span></label>
        <select name="field_type" id="field_type" onchange="toggleOptions()" required>
            <?php
            $typeOptions = ['text' => 'Text', 'number' => 'Number', 'date' => 'Date', 'select' => 'Dropdown (select)', 'boolean' => 'Yes / No', 'person' => 'Person (link to another person)'];
            foreach ($typeOptions as $val => $lbl):
                $sel = $currentType === $val ? ' selected' : '';
            ?>
                <option value="<?= $val ?>"<?= $sel ?>><?= $lbl ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['field_type'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['field_type'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group" id="options_group" style="display:none;">
        <label>Options (one per line) <span style="color:red">*</span></label>
        <textarea name="field_options" rows="6"
                  placeholder="Option A&#10;Option B&#10;Option C"><?= htmlspecialchars($storedOptionsText) ?></textarea>
        <?php if (!empty($errors['field_options'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['field_options'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label>
            <input type="checkbox" name="is_required" value="1"
                <?= !empty($current['is_required']) && $current['is_required'] !== '0' && $current['is_required'] !== false ? 'checked' : '' ?>>
            Required
        </label>
    </div>

    <div class="form-group">
        <label>
            <input type="checkbox" name="show_in_list" value="1"
                <?= !empty($current['show_in_list']) && $current['show_in_list'] !== '0' && $current['show_in_list'] !== false ? 'checked' : '' ?>>
            Show as column in People list
        </label>
    </div>

    <div class="form-group">
        <label>Sort Order</label>
        <input type="number" name="sort_order" value="<?= (int)($current['sort_order'] ?? 0) ?>"
               min="0" max="999" style="width:100px;">
    </div>

    <div class="form-group">
        <label>
            <input type="checkbox" name="active" value="1"
                <?= !empty($current['active']) && $current['active'] !== '0' && $current['active'] !== false ? 'checked' : '' ?>>
            Active
        </label>
        <small class="form-hint">Inactive fields are hidden from person forms and the People list.</small>
    </div>

    <div class="form-group">
        <label style="font-weight:600">Show on HR forms</label>
        <small class="form-hint" style="display:block;margin:4px 0 8px">
            Untick to hide this field from a specific HR form.
        </small>
        <?php
        // On resubmit (validation re-render), honor what the operator just
        // posted; otherwise read the stored boolean from the row. Treat
        // any "truthy non-zero" value as checked so PG bool / 't' / true
        // / '1' all work.
        $isResubmit = !empty($old) && array_key_exists('field_label', (array)$old);
        $cfShowChecked = function (string $name) use ($isResubmit, $old, $field): bool {
            if ($isResubmit) {
                return (($old[$name] ?? '0') === '1');
            }
            $v = $field[$name] ?? true;
            return !($v === false || $v === '0' || $v === 'f' || $v === 0);
        };
        $forms = [
            'show_on_new_hire'    => 'New Hire',
            'show_on_transfer'    => 'Transfer',
            'show_on_termination' => 'Termination',
            'show_on_rehire'      => 'Rehire',
        ];
        foreach ($forms as $name => $label): ?>
            <label style="display:inline-block;margin-right:18px">
                <input type="checkbox" name="<?= $name ?>" value="1" <?= $cfShowChecked($name) ? 'checked' : '' ?>>
                <?= $label ?>
            </label>
        <?php endforeach; ?>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Save Changes</button>
        <a href="/admin/custom-fields" class="btn">Cancel</a>
    </div>
</form>

<script>
function toggleOptions() {
    var type = document.getElementById('field_type').value;
    document.getElementById('options_group').style.display = (type === 'select') ? '' : 'none';
}
toggleOptions();
</script>

<?php include __DIR__ . '/../layout/footer.php'; ?>

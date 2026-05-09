<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Add Custom Field</h2>

<form method="POST" action="/admin/create-custom-field" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

    <div class="form-group">
        <label>Label <span style="color:red">*</span></label>
        <input name="field_label" value="<?= htmlspecialchars($old['field_label'] ?? '') ?>"
               placeholder="e.g. Emergency Contact" required>
        <?php if (!empty($errors['field_label'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['field_label'])) ?></div>
        <?php endif; ?>
        <small class="form-hint">The label shown on the person form and in column headers.</small>
    </div>

    <div class="form-group">
        <label>Field Type <span style="color:red">*</span></label>
        <select name="field_type" id="field_type" onchange="toggleOptions()" required>
            <?php
            $typeOptions = ['text' => 'Text', 'number' => 'Number', 'date' => 'Date', 'select' => 'Dropdown (select)', 'boolean' => 'Yes / No', 'person' => 'Person (link to another person)'];
            foreach ($typeOptions as $val => $lbl):
                $sel = ($old['field_type'] ?? 'text') === $val ? ' selected' : '';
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
                  placeholder="Option A&#10;Option B&#10;Option C"><?= htmlspecialchars($old['field_options'] ?? '') ?></textarea>
        <?php if (!empty($errors['field_options'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['field_options'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-group">
        <label>
            <input type="checkbox" name="is_required" value="1"
                <?= !empty($old['is_required']) && $old['is_required'] === '1' ? 'checked' : '' ?>>
            Required
        </label>
        <small class="form-hint">Person cannot be saved without a value for this field.</small>
    </div>

    <div class="form-group">
        <label>
            <input type="checkbox" name="show_in_list" value="1"
                <?= !empty($old['show_in_list']) && $old['show_in_list'] === '1' ? 'checked' : '' ?>>
            Show as column in People list
        </label>
    </div>

    <div class="form-group">
        <label>Sort Order</label>
        <input type="number" name="sort_order" value="<?= (int)($old['sort_order'] ?? 0) ?>"
               min="0" max="999" style="width:100px;">
        <small class="form-hint">Lower numbers appear first. Fields with the same order are sorted alphabetically.</small>
    </div>

    <div class="form-group">
        <label style="font-weight:600">Show on HR forms</label>
        <small class="form-hint" style="display:block;margin:4px 0 8px">
            Untick to hide this field from a specific HR form. New fields default to visible everywhere.
        </small>
        <?php
        // Treat first-render (no $old) as "all four checked"; on validation
        // re-render, honor whatever the operator submitted.
        $isResubmit = !empty($old) && array_key_exists('field_label', (array)$old);
        $forms = [
            'show_on_new_hire'    => 'New Hire',
            'show_on_transfer'    => 'Transfer',
            'show_on_termination' => 'Termination',
            'show_on_rehire'      => 'Rehire',
        ];
        foreach ($forms as $name => $label):
            $checked = $isResubmit ? (($old[$name] ?? '0') === '1') : true;
        ?>
            <label style="display:inline-block;margin-right:18px">
                <input type="checkbox" name="<?= $name ?>" value="1" <?= $checked ? 'checked' : '' ?>>
                <?= $label ?>
            </label>
        <?php endforeach; ?>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Create Field</button>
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

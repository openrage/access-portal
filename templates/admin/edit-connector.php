<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Configure Connector</h2>

<?php if (!empty($errors)): ?>
    <div class="error">
        <p>Please fix the highlighted errors before saving.</p>
    </div>
<?php endif; ?>

<form method="POST" action="/admin/save-connector-config">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="connector_key" value="<?= htmlspecialchars($connector['key']) ?>">

    <div class="form-group">
        <label><strong><?= htmlspecialchars($connector['name']) ?></strong></label>
        <p><?= htmlspecialchars($connector['description']) ?></p>
    </div>

    <div class="form-group">
        <label>Status</label>
        <select name="active">
            <option value="1" <?= $connector['active'] ? 'selected' : '' ?>>Active</option>
            <option value="0" <?= !$connector['active'] ? 'selected' : '' ?>>Disabled</option>
        </select>
    </div>

    <?php foreach ($schema as $field => $meta): ?>
        <?php
        $value = $config[$field] ?? ($meta['type'] === 'multiselect' ? [] : '');
        $errorMessages = $errors[$field] ?? [];
        $fieldId = 'field_' . $field;
        ?>
        <div class="form-group<?= !empty($errorMessages) ? ' has-error' : '' ?>">
            <label for="<?= htmlspecialchars($fieldId) ?>"><?= htmlspecialchars($meta['label'] ?? $field) ?>
                <?php if (!empty($meta['required'])): ?>*<?php endif; ?>
            </label>

            <?php if ($meta['type'] === 'multiselect'): ?>
                <?php
                $availableSystems = $systems ?? []; // Passed from controller
                $selected = is_array($value) ? $value : [];
                ?>
                <select id="<?= htmlspecialchars($fieldId) ?>" name="<?= htmlspecialchars($field) ?>[]" multiple size="6" style="width: 100%; min-height: 180px;">
                    <?php foreach ($availableSystems as $sys): ?>
                        <option value="<?= htmlspecialchars($sys['system_name']) ?>"
                            <?= in_array($sys['system_name'], $selected) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sys['system_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small class="help-text">Hold Ctrl (or Cmd) to select multiple systems.</small>

            <?php elseif ($meta['type'] === 'textarea'): ?>
                <textarea id="<?= htmlspecialchars($fieldId) ?>" name="<?= htmlspecialchars($field) ?>"><?= htmlspecialchars($value) ?></textarea>

            <?php elseif ($meta['type'] === 'select' && !empty($meta['options'])): ?>
                <select id="<?= htmlspecialchars($fieldId) ?>" name="<?= htmlspecialchars($field) ?>">
                    <?php foreach ($meta['options'] as $optionValue => $optionLabel): ?>
                        <option value="<?= htmlspecialchars($optionValue) ?>" <?= $optionValue === $value ? 'selected' : '' ?>>
                            <?= htmlspecialchars($optionLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

            <?php else: ?>
                <input
                    id="<?= htmlspecialchars($fieldId) ?>"
                    type="<?= htmlspecialchars($meta['type'] === 'password' ? 'password' : 'text') ?>"
                    name="<?= htmlspecialchars($field) ?>"
                    value="<?= $meta['type'] === 'password' ? '' : htmlspecialchars($value) ?>"
                    <?= !empty($meta['required']) ? 'required' : '' ?>>
            <?php endif; ?>

            <?php if (!empty($meta['help'])): ?>
                <p class="help-text"><?= htmlspecialchars($meta['help']) ?></p>
            <?php endif; ?>

            <?php if (!empty($errorMessages)): ?>
                <div class="error">
                    <?php foreach ($errorMessages as $message): ?>
                        <p><?= htmlspecialchars($message) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <button type="submit" class="btn btn-transfer">Save Configuration</button>
    <a href="/admin/connectors" class="btn btn-transfer">Cancel</a>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>
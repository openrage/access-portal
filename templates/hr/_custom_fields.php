<?php
/**
 * Renders the active custom fields for a given HR form (new_hire,
 * transfer, termination, rehire). Variables expected from the caller:
 *
 *   $customFields      — array<int,array> from PeopleCustomFieldRepository::listForForm()
 *   $cfValues          — array<int,string|null> keyed by field_id (existing values, may be empty)
 *   $activePeople      — array, used by person-type fields (default [])
 *   $managementPeople  — array, used by the "manager" person field (default [])
 *   $errors            — keyed by 'cf_<field_id>' (may be empty)
 *
 * No-op when $customFields is empty so the parent form stays clean.
 */
$customFields     = $customFields     ?? [];
$cfValues         = $cfValues         ?? [];
$activePeople     = $activePeople     ?? [];
$managementPeople = $managementPeople ?? [];
$errors           = $errors           ?? [];

if (empty($customFields)) {
    return;
}
?>

<div class="form-section-header">Additional Information</div>

<div class="form-grid-2">
<?php foreach ($customFields as $f):
    $fid      = (int)$f['field_id'];
    $key      = 'cf_' . $fid;
    $type     = $f['field_type'] ?? 'text';
    $required = !empty($f['is_required']);
    // Preserve the just-submitted value on validation re-render; otherwise
    // fall back to the stored value loaded by the controller.
    $value    = $_POST[$key] ?? ($cfValues[$fid] ?? '');
    $hasError = !empty($errors[$key]);
?>
    <div class="form-group">
        <label>
            <?= htmlspecialchars($f['field_label']) ?>
            <?php if ($required): ?> <span class="required">*</span><?php endif; ?>
        </label>

        <?php if ($type === 'text'): ?>
            <input type="text" name="<?= $key ?>"
                   value="<?= htmlspecialchars((string)$value) ?>"
                   <?= $required ? 'required' : '' ?>>

        <?php elseif ($type === 'number'): ?>
            <input type="number" name="<?= $key ?>" step="any"
                   value="<?= htmlspecialchars((string)$value) ?>"
                   <?= $required ? 'required' : '' ?>>

        <?php elseif ($type === 'date'): ?>
            <input type="date" name="<?= $key ?>"
                   value="<?= htmlspecialchars((string)$value) ?>"
                   <?= $required ? 'required' : '' ?>>

        <?php elseif ($type === 'boolean'): ?>
            <select name="<?= $key ?>" <?= $required ? 'required' : '' ?>>
                <option value=""<?=  (string)$value === ''  ? ' selected' : '' ?>>—</option>
                <option value="1"<?= (string)$value === '1' ? ' selected' : '' ?>>Yes</option>
                <option value="0"<?= (string)$value === '0' ? ' selected' : '' ?>>No</option>
            </select>

        <?php elseif ($type === 'select'):
            $options = [];
            if (!empty($f['field_options'])) {
                $decoded = json_decode((string)$f['field_options'], true);
                if (is_array($decoded)) $options = $decoded;
            }
        ?>
            <select name="<?= $key ?>" <?= $required ? 'required' : '' ?>>
                <option value="">— select —</option>
                <?php foreach ($options as $opt): ?>
                    <option value="<?= htmlspecialchars($opt) ?>"<?= (string)$value === $opt ? ' selected' : '' ?>>
                        <?= htmlspecialchars($opt) ?>
                    </option>
                <?php endforeach; ?>
            </select>

        <?php elseif ($type === 'person'):
            // Match the people/edit.php convention: a field named "manager"
            // is filtered to people who currently hold a management JC.
            $isManagerField = (($f['field_name'] ?? '') === 'manager');
            $personPool     = $isManagerField ? $managementPeople : $activePeople;
        ?>
            <select name="<?= $key ?>" <?= $required ? 'required' : '' ?>>
                <option value="">— none —</option>
                <?php foreach ($personPool as $ap):
                    $apId = (int)$ap['person_id'];
                    $apLabel = htmlspecialchars(
                        $ap['last_name'] . ', ' . $ap['first_name']
                        . ' (' . $ap['badge_number'] . ')'
                    );
                ?>
                    <option value="<?= $apId ?>"<?= (string)$apId === (string)$value ? ' selected' : '' ?>>
                        <?= $apLabel ?>
                    </option>
                <?php endforeach; ?>
                <?php if ($isManagerField && empty($personPool)): ?>
                    <option value="" disabled>(no employees currently hold a management job code)</option>
                <?php endif; ?>
            </select>
        <?php endif; ?>

        <?php if ($hasError): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors[$key])) ?></div>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
</div>

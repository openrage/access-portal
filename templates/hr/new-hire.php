<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
$allJobCodesJs = array_map(fn($jc) => [
    'id'   => (int)$jc['job_code_id'],
    'code' => $jc['job_code'],
    'desc' => $jc['description'],
], $jobCodes);

// department_id => [job_code_id, ...] mapping for JS
$deptJcIdsJs = [];
foreach ($jobCodesByDept as $deptId => $codes) {
    $deptJcIdsJs[(int)$deptId] = array_column($codes, 'job_code_id');
}

$checkedDeptIds = array_map('intval', $old['department_ids'] ?? []);
$preselectedJcIds = array_map('intval', $old['job_codes'] ?? []);
?>

<h2>New Hire Request</h2>

<form method="POST" action="/hr/new-hire" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

    <div class="form-section-header">Employee Information</div>

    <div class="form-grid-2">
        <div class="form-group">
            <label>First Name <span class="required">*</span></label>
            <input type="text" name="first_name" value="<?= htmlspecialchars($old['first_name'] ?? '') ?>" required>
            <?php if (!empty($errors['first_name'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['first_name'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Last Name <span class="required">*</span></label>
            <input type="text" name="last_name" value="<?= htmlspecialchars($old['last_name'] ?? '') ?>" required>
            <?php if (!empty($errors['last_name'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['last_name'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Badge Number <span class="required">*</span></label>
            <input type="text" name="badge_number" inputmode="numeric"
                   value="<?= htmlspecialchars($old['badge_number'] ?? '') ?>"
                   required pattern="\d{7}" maxlength="7" placeholder="7 digits">
            <?php if (!empty($errors['badge_number'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['badge_number'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Prox Card Number <span class="required">*</span></label>
            <input type="text" name="prox_card_number" inputmode="numeric"
                   value="<?= htmlspecialchars($old['prox_card_number'] ?? '') ?>"
                   required pattern="\d{8}" maxlength="8" placeholder="8 digits">
            <?php if (!empty($errors['prox_card_number'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['prox_card_number'])) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="callout callout-info">
        <div class="callout-title">&#128197; Start / Effective Date</div>
        <div class="form-group" style="margin-bottom:0">
            <label style="font-weight:700">Start Date <span class="required">*</span></label>
            <input type="date" name="effective_date" value="<?= htmlspecialchars($old['effective_date'] ?? '') ?>" required
                   style="max-width:220px;font-size:1rem;font-weight:600">
            <?php if (!empty($errors['effective_date'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['effective_date'])) ?></div>
            <?php endif; ?>
        </div>
        <div class="text-sm" style="margin-top:8px">
            Access provisioning should be completed by this date. HR can mark the request
            <strong>Never Started</strong> from the request detail page if the employee does not report.
        </div>
    </div>

    <div class="form-section-header">Department &amp; Position</div>

    <div class="form-group">
        <label>Department(s)</label>
        <div class="help-text" style="margin-bottom:10px">
            Select one or more departments to filter the job code list. The first selected department will be assigned to the employee.
        </div>
        <?php if (!empty($departments)): ?>
        <div class="form-grid-auto">
            <?php foreach ($departments as $dept): ?>
            <label class="check-tile">
                <input type="checkbox" name="department_ids[]" class="dept-check"
                       value="<?= $dept['department_id'] ?>"
                       <?= in_array((int)$dept['department_id'], $checkedDeptIds, true) ? 'checked' : '' ?>>
                <span><?= htmlspecialchars($dept['department_name']) ?></span>
            </label>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
            <p class="text-muted" style="margin:0;font-style:italic">No departments configured yet.</p>
        <?php endif; ?>
    </div>

    <div class="form-section-header" style="margin-top:0">Position Assignment</div>

    <div class="form-group">
        <label>Position(s) <span class="required">*</span></label>
        <select name="job_codes[]" id="jc_select" multiple required class="multi-select">
            <?php foreach ($jobCodes as $jc):
                $id       = (int)$jc['job_code_id'];
                $selected = in_array($id, $preselectedJcIds, true) ? ' selected' : '';
                $label    = htmlspecialchars($jc['job_code'] . ' — ' . $jc['description']);
            ?>
                <option value="<?= $id ?>"<?= $selected ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['job_codes'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['job_codes'])) ?></div>
        <?php endif; ?>
        <div class="help-text" id="jc_hint">Hold Ctrl (Windows) or Cmd (Mac) to select multiple. Up to 3 positions.</div>
    </div>

    <?php include __DIR__ . '/_custom_fields.php'; ?>

    <div class="form-group">
        <label>Notes</label>
        <textarea name="notes" rows="3"><?= htmlspecialchars($old['notes'] ?? '') ?></textarea>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Submit New Hire Request</button>
        <a href="/hr/requests" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<script>
(function () {
    const allCodes  = <?= json_encode($allJobCodesJs, JSON_HEX_TAG) ?>;
    const deptIndex = <?= json_encode($deptJcIdsJs,   JSON_HEX_TAG) ?>;

    const jcSel  = document.getElementById('jc_select');
    const hint   = document.getElementById('jc_hint');
    const checks = document.querySelectorAll('.dept-check');

    function getCheckedIds() {
        return Array.from(checks).filter(c => c.checked).map(c => +c.value);
    }

    function rebuildOptions() {
        const checkedIds = getCheckedIds();
        const prevSelected = new Set(
            Array.from(jcSel.options).filter(o => o.selected).map(o => +o.value)
        );

        // Build union of job code IDs across all checked departments
        let unionIds = new Set();
        let anyHasCodes = false;
        checkedIds.forEach(deptId => {
            const codes = deptIndex[deptId];
            if (codes && codes.length) {
                anyHasCodes = true;
                codes.forEach(id => unionIds.add(id));
            }
        });

        let visible;
        if (checkedIds.length === 0) {
            visible = allCodes;
            hint.textContent = 'No department selected — showing all job codes. Hold Ctrl/Cmd to select multiple. Up to 3.';
        } else if (!anyHasCodes) {
            visible = allCodes;
            hint.textContent = 'No job codes configured for selected department(s) — showing all. Hold Ctrl/Cmd to select multiple.';
        } else {
            visible = allCodes.filter(c => unionIds.has(c.id));
            hint.textContent = visible.length + ' job code(s) across ' + checkedIds.length + ' department(s). Hold Ctrl/Cmd to select multiple. Up to 3.';
        }

        jcSel.innerHTML = '';
        visible.forEach(c => {
            const opt  = new Option(c.code + (c.desc ? ' — ' + c.desc : ''), c.id);
            opt.selected = prevSelected.has(c.id);
            jcSel.appendChild(opt);
        });
    }

    checks.forEach(cb => cb.addEventListener('change', rebuildOptions));

    // Apply filter on page load (e.g. after validation error restores checked state)
    if (getCheckedIds().length) rebuildOptions();
}());
</script>

<?php include __DIR__ . '/../layout/footer.php'; ?>

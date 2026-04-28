<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
$allJobCodesJs = array_map(fn($jc) => [
    'id'   => (int)$jc['job_code_id'],
    'code' => $jc['job_code'],
    'desc' => $jc['description'],
], $jobCodes);

$deptJcIdsJs = [];
foreach ($jobCodesByDept as $deptId => $codes) {
    $deptJcIdsJs[(int)$deptId] = array_column($codes, 'job_code_id');
}

$checkedDeptIds   = array_map('intval', $old['department_ids'] ?? []);
$preselectedJcIds = array_map('intval', $old['job_codes'] ?? []);
?>

<h2>Transfer Request</h2>

<!-- Person context -->
<div class="info-strip" style="margin-bottom:24px">
    <div class="info-strip-item">
        <div class="info-label">Employee</div>
        <strong><?= htmlspecialchars($person['first_name'] . ' ' . $person['last_name']) ?></strong>
    </div>
    <div class="info-strip-item">
        <div class="info-label">Badge</div>
        <strong><?= htmlspecialchars($badge) ?></strong>
    </div>
    <div class="info-strip-item">
        <div class="info-label">Current Department</div>
        <span style="color:#555"><?= htmlspecialchars($person['department_name'] ?? '—') ?></span>
    </div>
    <div class="info-strip-item">
        <div class="info-label">Current Positions</div>
        <span style="color:#555"><?= htmlspecialchars(implode(', ', $curDesc) ?: '—') ?></span>
    </div>
</div>

<form method="POST" action="/hr/transfer" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="badge_number" value="<?= htmlspecialchars($old['badge_number'] ?? $badge) ?>">

    <div class="form-section-header">Transfer Details</div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0 24px">
        <div class="form-group">
            <label style="font-weight:700">&#128197; Effective Date <span style="color:#dc3545">*</span></label>
            <input type="date" name="effective_date"
                   value="<?= htmlspecialchars($old['effective_date'] ?? '') ?>" required
                   style="font-size:1rem;font-weight:600">
            <?php if (!empty($errors['effective_date'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['effective_date'])) ?></div>
            <?php endif; ?>
            <div style="font-size:0.78rem;color:#718096;margin-top:4px">
                Date the position change takes effect.
            </div>
        </div>

        <div class="form-group">
            <label>Prox Card Number <span style="color:#dc3545">*</span></label>
            <input type="text" name="prox_card_number" inputmode="numeric"
                   pattern="\d{8}" maxlength="8" placeholder="8 digits"
                   value="<?= htmlspecialchars($old['prox_card_number'] ?? $proxCard) ?>" required>
            <?php if (!empty($errors['prox_card_number'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['prox_card_number'])) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="form-section-header">New Department &amp; Position(s)</div>

    <div class="form-group">
        <label>Department(s)</label>
        <div class="help-text" style="margin-bottom:10px">
            Check departments to filter the job code list. Leave all unchecked to keep the current department.
            If checked, the first selected department becomes the new primary department.
        </div>
        <?php if (!empty($departments)): ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:6px 16px">
            <?php foreach ($departments as $dept): ?>
            <label style="display:flex;align-items:center;gap:8px;padding:6px 10px;border-radius:4px;border:1px solid #e5e9f0;background:#fafbfc;cursor:pointer;user-select:none">
                <input type="checkbox" name="department_ids[]" class="dept-check"
                       value="<?= $dept['department_id'] ?>"
                       <?= in_array((int)$dept['department_id'], $checkedDeptIds, true) ? 'checked' : '' ?>>
                <span><?= htmlspecialchars($dept['department_name']) ?></span>
            </label>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
            <p style="color:#888;font-style:italic;margin:0">No departments configured yet.</p>
        <?php endif; ?>
    </div>

    <div class="form-section-header" style="margin-top:0">New Position(s)</div>

    <div class="form-group">
        <label>Position(s) <span style="color:#dc3545">*</span></label>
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

    <div class="form-group">
        <label>Notes</label>
        <textarea name="notes" rows="3"><?= htmlspecialchars($old['notes'] ?? '') ?></textarea>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Submit Transfer Request</button>
        <a href="/people" class="btn btn-secondary">Cancel</a>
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

    // Apply filter on load — transfer form pre-checks current department
    if (getCheckedIds().length) rebuildOptions();
}());
</script>

<?php include __DIR__ . '/../layout/footer.php'; ?>

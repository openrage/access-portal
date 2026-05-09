<?php
include __DIR__ . '/../layout/header.php';

$csrf = htmlspecialchars(\App\Security\Session::csrfToken());

$selDept = (int)($selectedDeptId ?? 0);
$selJc   = (int)($selectedJobCodeId ?? 0);
$jc      = $selectedJobCode ?? null;
$assignedFlip = array_flip(array_map('intval', $assignedSystemIds ?? []));
?>

<!-- ── Header bar ─────────────────────────────────────────────── -->
<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:6px">
    <h2 style="margin:0">Access Matrix Editor</h2>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a href="/admin/access-matrix/full" class="btn btn-secondary">View Full Matrix</a>
        <a href="/reports/access-matrix" class="btn btn-secondary">Report</a>
    </div>
</div>
<p style="color:#666;font-size:0.9rem;margin:0 0 18px">
    Pick a department and a job code to edit which systems that role grants access to.
</p>

<!-- ── Department + Job Code selectors ────────────────────────── -->
<form method="GET" action="/admin/access-matrix" id="am-filter"
      style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:14px 16px;margin-bottom:20px;box-shadow:0 1px 4px rgba(0,0,0,0.04)">
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;align-items:end">

        <div>
            <label for="am-dept" style="display:block;font-size:0.78rem;font-weight:700;color:#4a5568;text-transform:uppercase;letter-spacing:.04em;margin-bottom:5px">
                Department
            </label>
            <select id="am-dept" name="dept" class="am-filter-select"
                    style="width:100%;padding:9px 12px;border:1px solid #cbd5e0;border-radius:6px;font-size:0.95rem;background:#fff">
                <option value="0">All Departments</option>
                <?php foreach (($departments ?? []) as $d): ?>
                    <option value="<?= (int)$d['department_id'] ?>" <?= (int)$d['department_id'] === $selDept ? 'selected' : '' ?>>
                        <?= htmlspecialchars($d['department_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label for="am-jc" style="display:block;font-size:0.78rem;font-weight:700;color:#4a5568;text-transform:uppercase;letter-spacing:.04em;margin-bottom:5px">
                Job Code
                <?php if (!empty($jobCodes)): ?>
                    <span style="font-weight:400;color:#a0aec0;letter-spacing:0;text-transform:none">
                        (<?= count($jobCodes) ?>)
                    </span>
                <?php endif; ?>
            </label>
            <select id="am-jc" name="jc" class="am-filter-select"
                    style="width:100%;padding:9px 12px;border:1px solid #cbd5e0;border-radius:6px;font-size:0.95rem;background:#fff"
                    <?= empty($jobCodes) ? 'disabled' : '' ?>>
                <option value="0">— Select a job code —</option>
                <?php foreach (($jobCodes ?? []) as $j): ?>
                    <option value="<?= (int)$j['job_code_id'] ?>" <?= (int)$j['job_code_id'] === $selJc ? 'selected' : '' ?>>
                        <?= htmlspecialchars($j['job_code']) ?><?= !empty($j['description']) ? ' — ' . htmlspecialchars($j['description']) : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
</form>

<!-- ── Editor ─────────────────────────────────────────────────── -->
<?php if ($jc !== null): ?>
<form method="POST" action="/admin/access-matrix/save" id="am-save">
    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
    <input type="hidden" name="job_code_id" value="<?= $selJc ?>">
    <input type="hidden" name="dept" value="<?= $selDept ?>">

    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;box-shadow:0 1px 4px rgba(0,0,0,0.05);overflow:hidden">

        <!-- Job code header -->
        <div style="background:#f7fafc;border-bottom:1px solid #e2e8f0;padding:14px 18px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px">
            <div>
                <div style="font-size:1.05rem;font-weight:700;color:#1a3c6e">
                    <?= htmlspecialchars($jc['job_code']) ?>
                </div>
                <?php if (!empty($jc['description'])): ?>
                    <div style="font-size:0.88rem;color:#718096;margin-top:2px">
                        <?= htmlspecialchars($jc['description']) ?>
                    </div>
                <?php endif; ?>
            </div>
            <div style="font-size:0.78rem;color:#718096">
                <?= count($assignedFlip) ?> of <?= count($systems ?? []) ?> system<?= count($systems ?? []) === 1 ? '' : 's' ?> granted
            </div>
        </div>

        <!-- Bulk actions -->
        <div style="padding:10px 18px;border-bottom:1px solid #edf2f7;display:flex;align-items:center;gap:14px;flex-wrap:wrap">
            <input type="search" id="am-system-filter" placeholder="Filter systems…" autocomplete="off"
                   style="flex:1 1 240px;min-width:200px;max-width:380px;padding:7px 10px;border:1px solid #cbd5e0;border-radius:5px;font-size:0.88rem">
            <div style="display:flex;gap:6px">
                <button type="button" id="am-select-all" class="btn btn-secondary"
                        style="padding:5px 12px;font-size:0.82rem">Select all</button>
                <button type="button" id="am-clear-all" class="btn btn-secondary"
                        style="padding:5px 12px;font-size:0.82rem;background:#718096;color:#fff">Clear all</button>
            </div>
        </div>

        <!-- Systems checkbox grid -->
        <?php if (empty($systems)): ?>
            <div style="padding:32px;text-align:center;color:#718096">
                No active systems defined.
                <a href="/admin/systems" style="color:#3182ce">Add systems</a>.
            </div>
        <?php else: ?>
            <div id="am-system-list"
                 style="display:grid;grid-template-columns:repeat(auto-fill, minmax(260px, 1fr));gap:6px;padding:14px 18px">
                <?php foreach ($systems as $s):
                    $sid     = (int)$s['system_id'];
                    $checked = isset($assignedFlip[$sid]);
                    $name    = htmlspecialchars($s['system_name']);
                    $desc    = htmlspecialchars((string)($s['description'] ?? ''));
                ?>
                <label class="am-system-row"
                       data-name="<?= strtolower($name . ' ' . $desc) ?>"
                       style="display:flex;align-items:flex-start;gap:9px;padding:8px 10px;border:1px solid <?= $checked ? '#bee3f8' : '#edf2f7' ?>;border-radius:6px;background:<?= $checked ? '#ebf8ff' : '#fff' ?>;cursor:pointer;transition:background 0.1s,border-color 0.1s">
                    <input type="checkbox" name="systems[]" value="<?= $sid ?>"
                           <?= $checked ? 'checked' : '' ?>
                           style="margin-top:3px;flex-shrink:0;width:16px;height:16px;cursor:pointer">
                    <span style="flex:1;min-width:0">
                        <span style="display:block;font-weight:600;color:#2d3748;font-size:0.92rem"><?= $name ?></span>
                        <?php if ($desc !== ''): ?>
                            <span style="display:block;font-size:0.78rem;color:#718096;margin-top:1px;line-height:1.35"><?= $desc ?></span>
                        <?php endif; ?>
                    </span>
                </label>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Footer / save -->
        <div style="background:#f7fafc;border-top:1px solid #e2e8f0;padding:14px 18px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
            <span style="font-size:0.82rem;color:#718096">
                Saving updates only <strong><?= htmlspecialchars($jc['job_code']) ?></strong> &mdash; other job codes are untouched.
            </span>
            <button type="submit" class="btn btn-transfer"
                    style="padding:9px 22px;font-size:0.95rem;font-weight:600">
                Save Changes
            </button>
        </div>
    </div>
</form>

<?php elseif ($selDept > 0 && empty($jobCodes)): ?>
    <div style="background:#fff;border:2px dashed #e2e8f0;border-radius:10px;padding:40px;text-align:center;color:#718096">
        <div style="font-size:1.6rem;margin-bottom:8px">&#128221;</div>
        No job codes are assigned to this department yet.
        <div style="margin-top:8px">
            <a href="/admin/departments" style="color:#3182ce">Manage departments</a>
            &middot;
            <a href="/admin/job-codes" style="color:#3182ce">Manage job codes</a>
        </div>
    </div>
<?php else: ?>
    <div style="background:#fff;border:2px dashed #e2e8f0;border-radius:10px;padding:40px;text-align:center;color:#718096">
        <div style="font-size:1.6rem;margin-bottom:8px">&#128064;</div>
        Pick a job code above to edit its system access.
    </div>
<?php endif; ?>

<script>
(function () {
    const deptSel = document.getElementById('am-dept');
    const jcSel   = document.getElementById('am-jc');
    const form    = document.getElementById('am-filter');
    if (!form) return;

    // Department change → clear the job code so we don't carry a stale
    // selection into a different department, then reload the page with
    // the new dept so the JC dropdown re-populates server-side.
    if (deptSel) {
        deptSel.addEventListener('change', () => {
            if (jcSel) jcSel.value = '0';
            form.submit();
        });
    }
    // Job-code change → reload to render that role's system checkboxes.
    if (jcSel) {
        jcSel.addEventListener('change', () => form.submit());
    }

    // ── In-card system filter ──
    const sysFilter = document.getElementById('am-system-filter');
    const sysList   = document.getElementById('am-system-list');
    if (sysFilter && sysList) {
        sysFilter.addEventListener('input', () => {
            const q = sysFilter.value.trim().toLowerCase();
            sysList.querySelectorAll('.am-system-row').forEach(row => {
                const hay = row.getAttribute('data-name') || '';
                row.style.display = (q === '' || hay.includes(q)) ? '' : 'none';
            });
        });
    }

    // ── Bulk select / clear (only affects currently visible rows so
    //    "Select all" respects the filter) ──
    function visibleCheckboxes() {
        if (!sysList) return [];
        return Array.from(sysList.querySelectorAll('.am-system-row'))
            .filter(r => r.style.display !== 'none')
            .map(r => r.querySelector('input[type=checkbox]'))
            .filter(Boolean);
    }
    function syncRowState(cb) {
        const row = cb.closest('.am-system-row');
        if (!row) return;
        if (cb.checked) {
            row.style.background    = '#ebf8ff';
            row.style.borderColor   = '#bee3f8';
        } else {
            row.style.background    = '#fff';
            row.style.borderColor   = '#edf2f7';
        }
    }
    document.getElementById('am-select-all')?.addEventListener('click', () => {
        visibleCheckboxes().forEach(cb => { cb.checked = true;  syncRowState(cb); });
    });
    document.getElementById('am-clear-all')?.addEventListener('click', () => {
        visibleCheckboxes().forEach(cb => { cb.checked = false; syncRowState(cb); });
    });

    // Live-toggle each row's visual state on click.
    if (sysList) {
        sysList.addEventListener('change', (e) => {
            if (e.target && e.target.matches('input[type=checkbox]')) {
                syncRowState(e.target);
            }
        });
    }
})();
</script>

<?php include __DIR__ . '/../layout/footer.php'; ?>

<?php
$typeOptions = [
    'medical'  => 'Medical Leave',
    'fmla'     => 'FMLA (Family &amp; Medical Leave Act)',
    'parental' => 'Parental Leave',
    'military' => 'Military Leave',
    'personal' => 'Personal Leave',
    'other'    => 'Other',
];
$actionOptions = [
    'suspend' => 'Suspend Access — recommended (preserves entitlements, easy restore)',
    'revoke'  => 'Revoke Access — for indefinite or long-term leave',
    'none'    => 'No Access Change — for short-term or remote-eligible roles',
];
$oldType   = $old['leave_type'] ?? '';
$oldAction = $old['access_action'] ?? 'suspend';
?>

<div style="display:flex;align-items:center;gap:10px;margin-bottom:16px">
    <a href="/m/leave-management" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; Leave of Absence</a>
</div>

<h2 style="margin:0 0 4px">New Leave of Absence Event</h2>
<p style="margin:0 0 24px;color:#888;font-size:0.88rem">
    Records a governance event to track access suspension during an employee&rsquo;s leave.
    Does not manage leave balance, accruals, or scheduling &mdash; those live in your HRIS.
</p>

<!-- Step 1: Badge lookup -->
<div style="background:#f7fafc;border:1px solid #e2e8f0;border-radius:8px;padding:18px 20px;margin-bottom:22px">
    <div style="font-size:0.74rem;font-weight:700;color:#4a5568;text-transform:uppercase;letter-spacing:.6px;margin-bottom:12px">
        Step 1 &mdash; Identify the Employee
    </div>
    <form method="GET" action="/m/leave-management/new" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
        <div class="form-group" style="margin-bottom:0;flex:1;min-width:200px">
            <label style="margin-bottom:4px">Badge Number</label>
            <input type="text" name="badge"
                   value="<?= htmlspecialchars($badge ?? '') ?>"
                   placeholder="e.g. 1234567"
                   inputmode="numeric" maxlength="10"
                   style="font-size:0.95rem">
        </div>
        <button type="submit" class="btn btn-secondary" style="white-space:nowrap">Look Up Employee</button>
    </form>
</div>

<?php if (!empty($badge) && !$person): ?>
<div style="background:#fff5f5;border:1px solid #feb2b2;border-left:4px solid #e53e3e;border-radius:8px;padding:12px 18px;margin-bottom:22px">
    <strong style="color:#c53030">Employee not found.</strong>
    <span style="color:#742a2a;font-size:0.9rem">
        No active employee found with badge&nbsp;<strong><?= htmlspecialchars($badge) ?></strong>.
        Check the badge number or verify the employee exists in the system.
    </span>
</div>
<?php endif; ?>

<?php if ($person): ?>

<!-- Employee confirmed -->
<div style="background:#f0fff4;border:1px solid #9ae6b4;border-left:4px solid #38a169;border-radius:8px;padding:14px 20px;margin-bottom:16px">
    <div style="font-size:0.74rem;font-weight:700;color:#276749;text-transform:uppercase;letter-spacing:.6px;margin-bottom:10px">
        &#10003; Employee Confirmed
    </div>
    <div style="display:flex;gap:28px;flex-wrap:wrap">
        <div>
            <div style="font-size:0.75rem;color:#276749;margin-bottom:2px">Name</div>
            <div style="font-weight:600;font-size:0.95rem"><?= htmlspecialchars($person['first_name'] . ' ' . $person['last_name']) ?></div>
        </div>
        <div>
            <div style="font-size:0.75rem;color:#276749;margin-bottom:2px">Badge</div>
            <div style="font-weight:600;font-family:monospace;font-size:0.95rem"><?= htmlspecialchars($person['badge_number']) ?></div>
        </div>
        <div>
            <div style="font-size:0.75rem;color:#276749;margin-bottom:2px">Employment Status</div>
            <div style="font-weight:600;font-size:0.95rem"><?= htmlspecialchars(ucfirst($person['status'] ?? 'active')) ?></div>
        </div>
    </div>
</div>

<!-- Access impact preview -->
<?php if (!empty($systems)): ?>
<div style="background:#ebf8ff;border:1px solid #bee3f8;border-left:4px solid #3182ce;border-radius:8px;padding:14px 20px;margin-bottom:22px">
    <div style="font-size:0.74rem;font-weight:700;color:#2b6cb0;text-transform:uppercase;letter-spacing:.6px;margin-bottom:10px">
        &#9432; Access Impact &mdash; Systems That Will Be Affected
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:7px;margin-bottom:10px">
        <?php foreach ($systems as $sys): ?>
        <span style="background:#fff;border:1px solid #bee3f8;border-radius:4px;padding:3px 11px;font-size:0.84rem;color:#2b6cb0;font-weight:500">
            <?= htmlspecialchars($sys['system_name']) ?>
        </span>
        <?php endforeach; ?>
    </div>
    <div style="font-size:0.78rem;color:#4a5568;line-height:1.5">
        These systems are assigned to this employee&rsquo;s current job code(s) via the Access Matrix.
        The <strong>Access Action</strong> below determines whether access is suspended or revoked during leave.
    </div>
</div>
<?php else: ?>
<div style="background:#fffff0;border:1px solid #faf089;border-left:4px solid #d69e2e;border-radius:8px;padding:12px 18px;margin-bottom:22px">
    <strong style="color:#744210">No access mappings found.</strong>
    <span style="color:#744210;font-size:0.9rem">
        This employee has no active job code &rarr; system mappings in the Access Matrix.
        You can still create the governance event, but no systems will be listed as affected.
    </span>
</div>
<?php endif; ?>

<!-- Step 2: Leave details form -->
<form method="POST" action="/m/leave-management/new" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="badge_number" value="<?= htmlspecialchars($person['badge_number']) ?>">

    <div class="form-section-header">Step 2 &mdash; Leave Details</div>

    <?php if (!empty($errors['badge_number'])): ?>
    <div style="background:#fff5f5;border:1px solid #feb2b2;border-radius:6px;padding:10px 14px;margin-bottom:14px;color:#c53030;font-size:0.9rem">
        <?= htmlspecialchars(implode(' ', $errors['badge_number'])) ?>
    </div>
    <?php endif; ?>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0 24px">
        <div class="form-group">
            <label>Leave Type <span style="color:#dc3545">*</span></label>
            <select name="leave_type" required>
                <option value="">Select type&hellip;</option>
                <?php foreach ($typeOptions as $val => $label): ?>
                <option value="<?= $val ?>"<?= ($oldType === $val) ? ' selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (!empty($errors['leave_type'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['leave_type'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>Access Action <span style="color:#dc3545">*</span></label>
            <select name="access_action">
                <?php foreach ($actionOptions as $val => $label): ?>
                <option value="<?= $val ?>"<?= ($oldAction === $val) ? ' selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
            <div class="help-text" style="margin-top:5px">What should happen to access during this leave?</div>
        </div>

        <div class="form-group">
            <label>Leave Start Date <span style="color:#dc3545">*</span></label>
            <input type="date" name="leave_start"
                   value="<?= htmlspecialchars($old['leave_start'] ?? '') ?>" required>
            <?php if (!empty($errors['leave_start'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['leave_start'])) ?></div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label>
                Expected Return Date
                <span style="font-weight:400;color:#718096">(optional)</span>
            </label>
            <input type="date" name="expected_return"
                   value="<?= htmlspecialchars($old['expected_return'] ?? '') ?>">
            <?php if (!empty($errors['expected_return'])): ?>
                <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['expected_return'])) ?></div>
            <?php endif; ?>
            <div class="help-text" style="margin-top:5px">Leave blank if return date is unknown.</div>
        </div>
    </div>

    <div class="form-group">
        <label>Notes <span style="font-weight:400;color:#718096">(optional)</span></label>
        <textarea name="notes"
                  placeholder="Internal notes — HR contact, manager, context for the governance event&hellip;"
                  ><?= htmlspecialchars($old['notes'] ?? '') ?></textarea>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Submit LOA Event</button>
        <a href="/m/leave-management" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<?php endif; ?>

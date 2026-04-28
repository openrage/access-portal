<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Add Portal User</h2>

<form method="POST" action="/admin/users/create" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

    <div class="form-group">
        <label>AD Username <span style="color:#c00">*</span></label>
        <input type="text" name="username"
               value="<?= htmlspecialchars($old['username'] ?? '') ?>"
               placeholder="e.g. jsmith"
               required autocomplete="off" spellcheck="false">
        <?php if (!empty($errors['username'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['username'])) ?></div>
        <?php endif; ?>
        <div class="help-text">The user's Active Directory sAMAccountName (login name, without domain).</div>
    </div>

    <div class="form-group">
        <label>Display Name</label>
        <input type="text" name="display_name"
               value="<?= htmlspecialchars($old['display_name'] ?? '') ?>"
               placeholder="e.g. Jane Smith">
        <div class="help-text">Populated automatically on first login if left blank.</div>
    </div>

    <div class="form-group">
        <label>Status</label>
        <select name="status">
            <option value="active"   <?= ($old['status'] ?? 'active') === 'active'   ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= ($old['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive — blocks login even if AD credentials are valid</option>
        </select>
    </div>

    <div class="form-section-header">Manual Role Assignments</div>
    <p style="color:#555;margin:0 0 16px;font-size:0.9rem">
        These roles are granted <strong>in addition to</strong> any roles the user receives from
        AD group memberships (via <a href="/admin/ad-sync">AD Group Sync</a> mappings).
        Use this to grant extra access or to give access to users not covered by any AD group mapping.
    </p>

    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:10px;margin-bottom:24px">
        <?php
        $checkedRoles = (array)($old['manual_roles'] ?? []);
        foreach ($availableRoles as $role => $desc):
            $checked = in_array($role, $checkedRoles, true) ? 'checked' : '';
        ?>
        <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;padding:12px 14px;border-radius:6px;border:1px solid #e5e9f0;background:#fafbfc;transition:border-color 0.15s"
               onmouseover="this.style.borderColor='#1a3c6e'" onmouseout="this.style.borderColor='#e5e9f0'">
            <input type="checkbox" name="manual_roles[]" value="<?= htmlspecialchars($role) ?>"
                   <?= $checked ?> style="margin-top:3px;flex-shrink:0;accent-color:#1a3c6e">
            <span>
                <strong style="color:#1a3c6e"><?= htmlspecialchars($role) ?></strong>
                <br><span style="color:#666;font-size:0.85rem"><?= htmlspecialchars($desc) ?></span>
            </span>
        </label>
        <?php endforeach; ?>
    </div>

    <div class="form-group">
        <label>Notes</label>
        <textarea name="notes" rows="3"
                  placeholder="Optional — reason for manual access, ticket reference, etc."><?= htmlspecialchars($old['notes'] ?? '') ?></textarea>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Create User</button>
        <a href="/admin/users" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>

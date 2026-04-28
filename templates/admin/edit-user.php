<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Edit Portal User</h2>

<form method="POST" action="/admin/users/update" class="form-container">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="user_id" value="<?= (int)$portalUser['user_id'] ?>">

    <div class="info-strip" style="margin-bottom:24px">
        <div class="info-strip-item">
            <div class="info-label">Username</div>
            <div><strong><?= htmlspecialchars($portalUser['username']) ?></strong></div>
        </div>
        <div class="info-strip-item">
            <div class="info-label">Portal Record Created</div>
            <div><?= htmlspecialchars((new DateTimeImmutable($portalUser['created_at']))->format('Y-m-d H:i')) ?></div>
        </div>
        <div class="info-strip-item">
            <div class="info-label">Last AD Sync</div>
            <div>
                <?php if (!empty($portalUser['ad_synced_at'])): ?>
                    <?= htmlspecialchars((new DateTimeImmutable($portalUser['ad_synced_at']))->format('Y-m-d H:i')) ?>
                <?php else: ?>
                    <span style="color:#bbb">Never logged in</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="form-group">
        <label>Display Name</label>
        <input type="text" name="display_name"
               value="<?= htmlspecialchars($old['display_name'] ?? $portalUser['display_name'] ?? '') ?>"
               placeholder="e.g. Jane Smith">
        <div class="help-text">Updated automatically from AD on each login.</div>
    </div>

    <div class="form-group">
        <label>Status</label>
        <select name="status">
            <?php $currentStatus = $old['status'] ?? $portalUser['status']; ?>
            <option value="active"   <?= $currentStatus === 'active'   ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= $currentStatus === 'inactive' ? 'selected' : '' ?>>Inactive — blocks login even if AD credentials are valid</option>
        </select>
        <?php if (!empty($errors['status'])): ?>
            <div class="field-error"><?= htmlspecialchars(implode(' ', $errors['status'])) ?></div>
        <?php endif; ?>
    </div>

    <div class="form-section-header">Manual Role Assignments</div>
    <p style="color:#555;margin:0 0 16px;font-size:0.9rem">
        These roles are granted <strong>in addition to</strong> any roles from AD group memberships.
        AD-derived roles are always applied at login based on current group membership.
    </p>

    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:10px;margin-bottom:24px">
        <?php
        $checkedRoles = isset($old['manual_roles'])
            ? (array)$old['manual_roles']
            : ($portalUser['manual_roles'] ?? []);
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
                  placeholder="Optional — reason for manual access, ticket reference, etc."><?= htmlspecialchars($old['notes'] ?? $portalUser['notes'] ?? '') ?></textarea>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Save Changes</button>
        <a href="/admin/users" class="btn btn-secondary">Cancel</a>

        <div style="flex:1"></div>

        <form method="POST" action="/admin/users/delete" style="display:inline;margin:0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="user_id" value="<?= (int)$portalUser['user_id'] ?>">
            <button type="submit" class="btn btn-terminate"
                    onclick="return confirm('Delete portal record for <?= htmlspecialchars(addslashes($portalUser['username'])) ?>?\n\nThis removes manual role overrides — they can still log in via AD group membership.')">
                Delete Record
            </button>
        </form>
    </div>
</form>

<?php include __DIR__ . '/../layout/footer.php'; ?>

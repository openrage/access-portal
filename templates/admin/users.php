<?php include __DIR__ . '/../layout/header.php'; ?>

<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <h2 style="margin:0">Portal Users</h2>
    <a href="/admin/users/new" class="btn btn-transfer">+ Add User</a>
</div>

<p style="color:#555;margin-bottom:24px">
    Portal user accounts are created automatically on first login. Use this page to assign manual
    roles (supplementing AD-derived roles), disable accounts, or pre-create records before a user's
    first login. AD-derived roles are recorded each time a user logs in based on the
    <a href="/admin/ad-sync" class="action-link">AD Group Sync</a> mappings.
</p>

<?php if (!empty($users)): ?>
<div class="table-wrapper">
    <table class="data-table" data-table-id="admin-users">
        <thead>
            <tr>
                <th>Username</th>
                <th>Display Name</th>
                <th>Roles</th>
                <th style="width:90px">Status</th>
                <th style="width:140px" data-sort-type="date">Last Login</th>
                <th data-no-sort>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($users as $u): ?>
            <?php
                $adRoles     = $u['ad_roles']     ?? [];
                $manualRoles = $u['manual_roles']  ?? [];
                $hasAny      = !empty($adRoles) || !empty($manualRoles);
            ?>
            <tr>
                <td><strong><?= htmlspecialchars($u['username']) ?></strong></td>
                <td style="color:#444"><?= htmlspecialchars((string)($u['display_name'] ?? '')) ?></td>
                <td>
                    <?php if ($hasAny): ?>
                        <?php foreach ($adRoles as $role): ?>
                            <span class="badge badge-info" title="From AD group sync">AD: <?= htmlspecialchars($role) ?></span>
                        <?php endforeach; ?>
                        <?php foreach ($manualRoles as $role): ?>
                            <span class="badge badge-purple" title="Manually assigned">+ <?= htmlspecialchars($role) ?></span>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <span style="color:#bbb;font-size:0.85rem">None recorded</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($u['status'] === 'active'): ?>
                        <span class="badge badge-success">Active</span>
                    <?php else: ?>
                        <span class="badge badge-danger">Inactive</span>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.85rem;color:#555">
                    <?php if (!empty($u['ad_synced_at'])): ?>
                        <?= htmlspecialchars((new DateTimeImmutable($u['ad_synced_at']))->format('Y-m-d H:i')) ?>
                    <?php else: ?>
                        <span style="color:#bbb">Never</span>
                    <?php endif; ?>
                </td>
                <td class="actions-col">
                    <a href="/admin/users/edit?user_id=<?= (int)$u['user_id'] ?>" class="btn btn-transfer">Edit</a>
                    <form method="POST" action="/admin/users/delete" style="display:inline">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                        <button type="submit" class="btn btn-terminate"
                                onclick="return confirm('Delete portal record for <?= htmlspecialchars(addslashes($u['username'])) ?>?\n\nThis only removes their manual role overrides — they can still log in via AD group membership.')">
                            Delete
                        </button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div style="display:flex;gap:24px;align-items:center;margin-top:-12px;margin-bottom:24px;font-size:0.85rem;color:#666">
    <span><?= count($users) ?> record(s) total &mdash; auto-created on first login</span>
    <span><span class="badge badge-info">AD: role</span> from AD group sync &nbsp; <span class="badge badge-purple">+ role</span> manually assigned</span>
</div>

<?php else: ?>
<div style="background:white;border-radius:8px;padding:48px;text-align:center;color:#666;box-shadow:0 2px 8px rgba(0,0,0,0.06)">
    <div style="font-size:2rem;margin-bottom:12px">&#128100;</div>
    <p style="margin:0 0 8px;font-weight:600;color:#333">No portal user records yet</p>
    <p style="margin:0 0 20px;color:#888">Records are created automatically when users log in for the first time.</p>
    <a href="/admin/users/new" class="btn btn-transfer">+ Pre-create a User</a>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

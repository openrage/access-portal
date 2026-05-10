<?php include __DIR__ . '/../layout/header.php'; ?>

<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:8px">
    <h2 style="margin:0">AD Group Sync</h2>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <form method="POST" action="/admin/ad-sync/import-from-config" style="display:inline;margin:0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="btn btn-secondary"
                    onclick="return confirm('Import role_groups from config/ad.php?\n\nExisting mappings with the same group DN + role combination will be skipped.')">
                &#8627; Import from ad.php
            </button>
        </form>
        <form method="POST" action="/admin/ad-sync/run" style="display:inline;margin:0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="btn btn-export"
                    onclick="return confirm('Run AD sync now?\n\nThis will query AD group membership for all enabled mappings and create or update portal user records.\n\nManually assigned roles will not be changed.')">
                &#9654; Run Sync Now
            </button>
        </form>
    </div>
</div>

<p style="color:#555;margin-bottom:28px">
    Map Active Directory groups to portal roles. Users are assigned roles at login based on their AD group
    memberships. Mappings can be enabled or disabled individually without deleting them.
    AD sync is <strong>optional</strong> — roles can also be assigned manually on the
    <a href="/admin/users" class="action-link">Users</a> page.
</p>

<!-- ── Mappings Table ───────────────────────────────────────────── -->

<div style="display:flex;align-items:baseline;justify-content:space-between;margin-bottom:12px">
    <h3 style="margin:0">Group → Role Mappings</h3>
</div>

<?php if (!empty($mappings)): ?>
<div class="table-wrapper" style="margin-bottom:32px">
    <table>
        <thead>
            <tr>
                <th>AD Group Name</th>
                <th>AD Group DN</th>
                <th style="width:110px">Portal Role</th>
                <th style="width:90px">Status</th>
                <th style="width:200px">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($mappings as $m): ?>
            <tr>
                <td>
                    <strong><?= htmlspecialchars($m['ad_group_name']) ?></strong>
                </td>
                <td style="font-size:0.8rem;color:#666;max-width:340px;word-break:break-all">
                    <code><?= htmlspecialchars($m['ad_group_dn']) ?></code>
                </td>
                <td>
                    <span class="badge badge-purple"><?= htmlspecialchars($m['portal_role']) ?></span>
                </td>
                <td>
                    <?php if ($m['enabled']): ?>
                        <span class="badge badge-success">Enabled</span>
                    <?php else: ?>
                        <span class="badge badge-secondary">Disabled</span>
                    <?php endif; ?>
                </td>
                <td class="actions-col">
                    <form method="POST" action="/admin/ad-sync/toggle-mapping" style="display:inline;margin:0">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="mapping_id" value="<?= (int)$m['mapping_id'] ?>">
                        <input type="hidden" name="enabled" value="<?= $m['enabled'] ? '0' : '1' ?>">
                        <button type="submit" class="btn btn-secondary" style="font-size:0.8rem;padding:5px 10px">
                            <?= $m['enabled'] ? 'Disable' : 'Enable' ?>
                        </button>
                    </form>
                    <form method="POST" action="/admin/ad-sync/delete-mapping" style="display:inline;margin:0">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="mapping_id" value="<?= (int)$m['mapping_id'] ?>">
                        <button type="submit" class="btn btn-terminate" style="font-size:0.8rem;padding:5px 10px"
                                onclick="return confirm('Delete this mapping?\n\nUsers will no longer receive the &quot;<?= htmlspecialchars(addslashes($m['portal_role'])) ?>&quot; role from &quot;<?= htmlspecialchars(addslashes($m['ad_group_name'])) ?>&quot;.')">
                            Delete
                        </button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
<div style="background:white;border-radius:8px;padding:32px;text-align:center;color:#666;box-shadow:0 2px 8px rgba(0,0,0,0.06);margin-bottom:32px">
    <p style="margin:0 0 16px">No AD group mappings configured yet.</p>
    <p style="margin:0;font-size:0.9rem;color:#888">
        Use <strong>Import from ad.php</strong> to seed from your existing config, or add mappings manually below.
    </p>
</div>
<?php endif; ?>

<!-- ── Add Mapping Form ─────────────────────────────────────────── -->

<h3>Add Mapping</h3>

<form method="POST" action="/admin/ad-sync/add-mapping" class="form-container" style="max-width:680px;margin-bottom:40px">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">

    <div class="form-group">
        <label>AD Group DN <span style="color:#c00">*</span></label>
        <input type="text" name="ad_group_dn"
               placeholder="CN=WebAdmins,OU=Groups,OU=KCC - Accounts,DC=ad,DC=example,DC=com"
               spellcheck="false" autocomplete="off">
        <div class="help-text">Full distinguished name of the Active Directory group.</div>
    </div>

    <div class="form-group">
        <label>Group Display Name</label>
        <input type="text" name="ad_group_name"
               placeholder="e.g. Web Administrators"
               autocomplete="off">
        <div class="help-text">Friendly name shown in this table. Defaults to the DN if left blank.</div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
        <div class="form-group">
            <label>Portal Role <span style="color:#c00">*</span></label>
            <select name="portal_role">
                <option value="">— select —</option>
                <?php foreach ($availableRoles as $role => $desc): ?>
                <option value="<?= htmlspecialchars($role) ?>"><?= htmlspecialchars($role) ?> — <?= htmlspecialchars($desc) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Initially</label>
            <select name="enabled">
                <option value="1">Enabled</option>
                <option value="0">Disabled</option>
            </select>
        </div>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-transfer">Add Mapping</button>
    </div>
</form>

<!-- ── Sync Log ─────────────────────────────────────────────────── -->

<?php if (!empty($syncLogs)): ?>
<h3>Recent Sync Runs</h3>

<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th style="width:160px">Run At</th>
                <th style="width:130px">Triggered By</th>
                <th style="width:90px">Status</th>
                <th>Results</th>
                <th>Errors</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($syncLogs as $log): ?>
            <tr>
                <td style="font-size:0.85rem">
                    <?= htmlspecialchars((new DateTimeImmutable($log['created_at']))->format('Y-m-d H:i:s')) ?>
                </td>
                <td><code><?= htmlspecialchars((string)($log['triggered_by'] ?? '')) ?></code></td>
                <td>
                    <?php $ls = $log['status']; ?>
                    <span class="badge <?= $ls === 'success' ? 'badge-success' : ($ls === 'partial' ? 'badge-warning' : 'badge-danger') ?>">
                        <?= htmlspecialchars($ls) ?>
                    </span>
                </td>
                <td style="font-size:0.85rem;color:#555">
                    <?= (int)$log['users_created'] ?> created,
                    <?= (int)$log['users_updated'] ?> updated,
                    <?= (int)$log['users_skipped'] ?> skipped
                </td>
                <td style="font-size:0.85rem;color:#c00;max-width:280px;word-break:break-word">
                    <?= htmlspecialchars((string)($log['error_message'] ?? '')) ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

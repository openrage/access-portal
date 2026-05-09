<?php include __DIR__ . '/../layout/header.php'; ?>

<?php $csrf = htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8'); ?>

<div class="breadcrumb">
    <a href="/admin/email-notifications">&larr; Email Events</a>
    <span class="breadcrumb-sep">/</span>
    <span><?= htmlspecialchars($event['label']) ?></span>
</div>

<div class="page-header">
    <div>
        <h2 style="margin-bottom:6px"><?= htmlspecialchars($event['label']) ?></h2>
        <div class="text-mono text-sm text-muted">
            <?= htmlspecialchars($event['event_key']) ?> &middot; <?= htmlspecialchars($event['source']) ?>
            <?php if ($event['enabled']): ?>
                <span class="badge badge-success" style="margin-left:8px">Event Enabled</span>
            <?php else: ?>
                <span class="badge badge-secondary" style="margin-left:8px">Event Disabled</span>
            <?php endif; ?>
        </div>
        <?php if (!empty($event['description'])): ?>
            <p class="text-muted" style="margin:8px 0 0"><?= htmlspecialchars($event['description']) ?></p>
        <?php endif; ?>
    </div>
</div>

<div class="email-edit-grid" style="display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:24px;align-items:start">

    <div>
        <h3 style="margin:0 0 8px">Template Groups</h3>
        <p class="text-muted text-sm mb-4">
            Each group fires one email per event with its own subject, body, and recipients.
            Disable a group to stop it without deleting it.
        </p>

        <?php if (empty($groups)): ?>
            <div class="empty-state" style="padding:32px 20px">
                <div class="empty-state-icon">&#9993;</div>
                <div class="empty-state-title">No template groups configured</div>
                <p>Add one below to start sending notifications for this event.</p>
            </div>
        <?php endif; ?>

        <?php foreach ($groups as $group):
            $gid  = (int) $group['group_id'];
            $rcps = $groupRecipients[$gid] ?? [];
            ?>
            <div class="card" style="border-left:4px solid <?= $group['enabled'] ? '#38a169' : '#a0aec0' ?>;padding:20px 22px">

                <form method="POST" action="/admin/email-notifications/groups/update">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="group_id"   value="<?= $gid ?>">

                    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;flex-wrap:wrap">
                        <input type="text" name="name" value="<?= htmlspecialchars($group['name']) ?>" required
                               style="flex:1;min-width:220px;max-width:none;font-weight:700;font-size:1rem">
                        <label class="check-tile" style="background:white">
                            <input type="checkbox" name="enabled" value="1" <?= $group['enabled'] ? 'checked' : '' ?>>
                            <span>Enabled</span>
                        </label>
                    </div>

                    <div class="form-group">
                        <label>Subject Template</label>
                        <input type="text" name="subject_template" value="<?= htmlspecialchars($group['subject_template']) ?>" required
                               class="text-mono" style="max-width:none">
                    </div>

                    <div class="form-group">
                        <label>Body Template</label>
                        <textarea name="body_template" rows="14" required
                                  class="text-mono" style="max-width:none;font-size:0.85rem"><?= htmlspecialchars($group['body_template']) ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-transfer">Save Template</button>
                </form>

                <hr>

                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:12px;flex-wrap:wrap">
                    <strong style="font-size:0.95rem">Recipients</strong>
                    <form method="POST" action="/admin/email-notifications/groups/delete" style="display:inline">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="group_id"   value="<?= $gid ?>">
                        <button type="submit" class="btn btn-danger btn-sm"
                                onclick="return confirm('Delete this template group and all its recipients? This cannot be undone.')">
                            Delete Group
                        </button>
                    </form>
                </div>

                <?php if (!empty($rcps)): ?>
                    <table class="table-plain" style="margin-bottom:12px">
                        <thead>
                            <tr>
                                <th>Email</th>
                                <th style="width:60px">Type</th>
                                <th style="width:60px">On</th>
                                <th style="width:40px"></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($rcps as $r): ?>
                            <tr>
                                <td>
                                    <?= htmlspecialchars($r['email']) ?>
                                    <?php if (!empty($r['label'])): ?>
                                        <div class="text-xs text-muted"><?= htmlspecialchars($r['label']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-xs fw-600" style="text-transform:uppercase;color:#555"><?= htmlspecialchars($r['recipient_type']) ?></td>
                                <td>
                                    <form method="POST" action="/admin/email-notifications/recipients/toggle" style="display:inline">
                                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                        <input type="hidden" name="recipient_id" value="<?= (int)$r['recipient_id'] ?>">
                                        <input type="hidden" name="enabled" value="<?= $r['enabled'] ? '0' : '1' ?>">
                                        <button type="submit" class="btn btn-xs <?= $r['enabled'] ? 'btn-success' : 'btn-secondary' ?>">
                                            <?= $r['enabled'] ? 'On' : 'Off' ?>
                                        </button>
                                    </form>
                                </td>
                                <td>
                                    <form method="POST" action="/admin/email-notifications/recipients/delete" style="display:inline">
                                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                        <input type="hidden" name="recipient_id" value="<?= (int)$r['recipient_id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-xs" title="Remove recipient"
                                                onclick="return confirm('Remove this recipient?')">&times;</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p class="text-muted text-sm" style="margin:0 0 10px">No recipients in this group &mdash; no email will be sent.</p>
                <?php endif; ?>

                <form method="POST" action="/admin/email-notifications/recipients/add"
                      style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-start;background:#f7fafc;padding:12px;border-radius:6px;border:1px solid #e6eaf0">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="group_id"   value="<?= $gid ?>">
                    <input type="email" name="email" required placeholder="user@example.com"
                           style="flex:2;min-width:200px;max-width:none;margin:0">
                    <input type="text" name="label" placeholder="Label (optional)"
                           style="flex:1;min-width:140px;max-width:none;margin:0">
                    <select name="recipient_type" style="width:auto;max-width:none;margin:0">
                        <option value="to">To</option>
                        <option value="cc">CC</option>
                        <option value="bcc">BCC</option>
                    </select>
                    <button type="submit" class="btn btn-transfer">+ Add</button>
                </form>
            </div>
        <?php endforeach; ?>

        <div class="card-dashed">
            <h3 style="margin:0 0 6px">Add a New Template Group</h3>
            <p class="text-muted text-sm" style="margin:0 0 14px">
                Use this to send a different version of the same event to a different audience
                (e.g. a brief summary to Management while Helpdesk gets the full access list).
            </p>
            <form method="POST" action="/admin/email-notifications/groups/add">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="event_key"  value="<?= htmlspecialchars($event['event_key']) ?>">

                <div class="form-group">
                    <label>Group Name</label>
                    <input type="text" name="name" required placeholder="e.g. Management" style="max-width:none">
                </div>

                <div class="form-group">
                    <label>Subject Template</label>
                    <input type="text" name="subject_template" required
                           class="text-mono"
                           value="<?= htmlspecialchars($event['label']) ?> - {{first_name}} {{last_name}}"
                           style="max-width:none">
                </div>

                <div class="form-group">
                    <label>Body Template</label>
                    <textarea name="body_template" rows="6" required
                              class="text-mono" style="max-width:none;font-size:0.85rem">New {{action_label}} on {{effective_date}}: {{first_name}} {{last_name}}.</textarea>
                </div>

                <button type="submit" class="btn btn-transfer">+ Add Template Group</button>
            </form>
        </div>
    </div>

    <aside>
        <?php if (!empty($placeholders)): ?>
        <div class="card" style="position:sticky;top:76px">
            <h3 style="margin-top:0">Available Placeholders</h3>
            <p class="text-sm text-muted" style="margin:0 0 8px">
                Use <code>{{name}}</code> in subject or body. Wrap optional sections with
                <code>{{#if name}}…{{/if}}</code>.
            </p>
            <ul class="text-mono text-xs" style="list-style:none;padding-left:0;line-height:1.7;margin:0;color:#3d4f6e">
                <?php foreach ($placeholders as $ph): ?>
                    <li>{{<?= htmlspecialchars($ph) ?>}}</li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
    </aside>

</div>

<style>
@media (max-width: 992px) {
    .email-edit-grid { grid-template-columns: 1fr !important; }
}
</style>

<?php include __DIR__ . '/../layout/footer.php'; ?>

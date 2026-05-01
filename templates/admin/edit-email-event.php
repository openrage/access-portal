<?php include __DIR__ . '/../layout/header.php'; ?>

<?php $csrf = htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8'); ?>

<div style="margin-bottom:20px">
    <a href="/admin/email-notifications" style="color:#3182ce;text-decoration:none;font-size:0.9rem">&larr; All Email Events</a>
</div>

<h2 style="margin:0 0 6px"><?= htmlspecialchars($event['label']) ?></h2>
<div style="color:#888;font-family:monospace;font-size:0.85rem;margin-bottom:6px">
    <?= htmlspecialchars($event['event_key']) ?> &middot; <?= htmlspecialchars($event['source']) ?>
    <?php if ($event['enabled']): ?>
        <span class="badge badge-success" style="margin-left:8px">Event Enabled</span>
    <?php else: ?>
        <span class="badge badge-secondary" style="margin-left:8px">Event Disabled</span>
    <?php endif; ?>
</div>
<?php if (!empty($event['description'])): ?>
    <p style="color:#555;margin:0 0 20px"><?= htmlspecialchars($event['description']) ?></p>
<?php endif; ?>

<div style="display:grid;grid-template-columns:2fr 1fr;gap:24px;align-items:start">

    <div>
        <h3 style="margin:0 0 12px">Template Groups</h3>
        <p style="color:#666;font-size:0.88rem;margin:0 0 16px">
            Each group fires one email per event with its own subject, body, and recipients.
            Disable a group to stop it without deleting it.
        </p>

        <?php if (empty($groups)): ?>
            <div style="background:white;border-radius:8px;padding:24px;text-align:center;color:#666;box-shadow:0 2px 8px rgba(0,0,0,0.06);margin-bottom:20px">
                No template groups configured. Add one below to start sending notifications for this event.
            </div>
        <?php endif; ?>

        <?php foreach ($groups as $group):
            $gid  = (int) $group['group_id'];
            $rcps = $groupRecipients[$gid] ?? [];
            ?>
            <div style="background:white;border-radius:8px;padding:20px;box-shadow:0 2px 8px rgba(0,0,0,0.06);margin-bottom:20px;border-left:4px solid <?= $group['enabled'] ? '#38a169' : '#a0aec0' ?>">

                <form method="POST" action="/admin/email-notifications/groups/update">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="group_id"   value="<?= $gid ?>">

                    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;flex-wrap:wrap">
                        <input type="text" name="name" value="<?= htmlspecialchars($group['name']) ?>" required
                               style="flex:1;min-width:200px;padding:8px;border:1px solid #ccc;border-radius:4px;font-weight:600;font-size:1rem">
                        <label style="display:flex;align-items:center;gap:6px;font-size:0.9rem">
                            <input type="checkbox" name="enabled" value="1" <?= $group['enabled'] ? 'checked' : '' ?>>
                            Enabled
                        </label>
                    </div>

                    <div style="margin-bottom:12px">
                        <label style="display:block;font-weight:600;font-size:0.85rem;margin-bottom:4px">Subject Template</label>
                        <input type="text" name="subject_template" value="<?= htmlspecialchars($group['subject_template']) ?>" required
                               style="width:100%;padding:8px;border:1px solid #ccc;border-radius:4px;font-family:monospace">
                    </div>

                    <div style="margin-bottom:12px">
                        <label style="display:block;font-weight:600;font-size:0.85rem;margin-bottom:4px">Body Template</label>
                        <textarea name="body_template" rows="14" required
                                  style="width:100%;padding:8px;border:1px solid #ccc;border-radius:4px;font-family:monospace;font-size:0.85rem"><?= htmlspecialchars($group['body_template']) ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-transfer">Save Template</button>
                </form>

                <hr style="margin:16px 0;border:none;border-top:1px solid #eee">

                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:12px;flex-wrap:wrap">
                    <strong style="font-size:0.95rem">Recipients</strong>
                    <form method="POST" action="/admin/email-notifications/groups/delete" style="display:inline">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="group_id"   value="<?= $gid ?>">
                        <button type="submit" class="btn btn-terminate" style="font-size:0.78rem;padding:4px 10px"
                                onclick="return confirm('Delete this template group and all its recipients? This cannot be undone.')">
                            Delete Group
                        </button>
                    </form>
                </div>

                <?php if (!empty($rcps)): ?>
                    <table style="width:100%;font-size:0.88rem;margin-bottom:10px">
                        <thead><tr><th align="left">Email</th><th>Type</th><th>On</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($rcps as $r): ?>
                            <tr>
                                <td>
                                    <?= htmlspecialchars($r['email']) ?>
                                    <?php if (!empty($r['label'])): ?>
                                        <div style="color:#888;font-size:0.78rem"><?= htmlspecialchars($r['label']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td style="text-transform:uppercase;color:#555"><?= htmlspecialchars($r['recipient_type']) ?></td>
                                <td>
                                    <form method="POST" action="/admin/email-notifications/recipients/toggle" style="display:inline">
                                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                        <input type="hidden" name="recipient_id" value="<?= (int)$r['recipient_id'] ?>">
                                        <input type="hidden" name="enabled" value="<?= $r['enabled'] ? '0' : '1' ?>">
                                        <button type="submit" class="btn <?= $r['enabled'] ? 'btn-transfer' : 'btn-terminate' ?>" style="font-size:0.75rem;padding:4px 8px">
                                            <?= $r['enabled'] ? 'On' : 'Off' ?>
                                        </button>
                                    </form>
                                </td>
                                <td>
                                    <form method="POST" action="/admin/email-notifications/recipients/delete" style="display:inline">
                                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                        <input type="hidden" name="recipient_id" value="<?= (int)$r['recipient_id'] ?>">
                                        <button type="submit" class="btn btn-terminate" style="font-size:0.75rem;padding:4px 8px"
                                                onclick="return confirm('Remove this recipient?')">&times;</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p style="color:#888;font-size:0.85rem;margin:0 0 10px">No recipients in this group &mdash; no email will be sent.</p>
                <?php endif; ?>

                <form method="POST" action="/admin/email-notifications/recipients/add"
                      style="display:flex;gap:6px;flex-wrap:wrap;align-items:flex-start;background:#f7fafc;padding:10px;border-radius:6px">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="group_id"   value="<?= $gid ?>">
                    <input type="email" name="email" required placeholder="user@example.com"
                           style="flex:2;min-width:180px;padding:6px;border:1px solid #ccc;border-radius:4px">
                    <input type="text" name="label" placeholder="Label (optional)"
                           style="flex:1;min-width:120px;padding:6px;border:1px solid #ccc;border-radius:4px">
                    <select name="recipient_type" style="padding:6px;border:1px solid #ccc;border-radius:4px">
                        <option value="to">To</option>
                        <option value="cc">CC</option>
                        <option value="bcc">BCC</option>
                    </select>
                    <button type="submit" class="btn btn-transfer">Add Recipient</button>
                </form>
            </div>
        <?php endforeach; ?>

        <div style="background:white;border-radius:8px;padding:20px;box-shadow:0 2px 8px rgba(0,0,0,0.06);border:1px dashed #cbd5e0">
            <h3 style="margin:0 0 6px">Add a New Template Group</h3>
            <p style="color:#666;font-size:0.85rem;margin:0 0 12px">
                Use this to send a different version of the same event to a different audience
                (e.g. a brief summary to Management while Helpdesk gets the full access list).
            </p>
            <form method="POST" action="/admin/email-notifications/groups/add">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="event_key"  value="<?= htmlspecialchars($event['event_key']) ?>">

                <div style="margin-bottom:10px">
                    <label style="display:block;font-weight:600;font-size:0.85rem;margin-bottom:4px">Group Name</label>
                    <input type="text" name="name" required placeholder="e.g. Management"
                           style="width:100%;padding:8px;border:1px solid #ccc;border-radius:4px">
                </div>

                <div style="margin-bottom:10px">
                    <label style="display:block;font-weight:600;font-size:0.85rem;margin-bottom:4px">Subject Template</label>
                    <input type="text" name="subject_template" required
                           value="<?= htmlspecialchars($event['label']) ?> - {{first_name}} {{last_name}}"
                           style="width:100%;padding:8px;border:1px solid #ccc;border-radius:4px;font-family:monospace">
                </div>

                <div style="margin-bottom:10px">
                    <label style="display:block;font-weight:600;font-size:0.85rem;margin-bottom:4px">Body Template</label>
                    <textarea name="body_template" rows="6" required
                              style="width:100%;padding:8px;border:1px solid #ccc;border-radius:4px;font-family:monospace;font-size:0.85rem">New {{action_label}} on {{effective_date}}: {{first_name}} {{last_name}}.</textarea>
                </div>

                <button type="submit" class="btn btn-transfer">+ Add Template Group</button>
            </form>
        </div>
    </div>

    <div>
        <?php if (!empty($placeholders)): ?>
        <div style="background:white;border-radius:8px;padding:20px;box-shadow:0 2px 8px rgba(0,0,0,0.06);position:sticky;top:20px">
            <h3 style="margin-top:0">Available Placeholders</h3>
            <p style="font-size:0.82rem;color:#666;margin:0 0 8px">
                Use <code>{{name}}</code> in subject or body. Wrap optional sections with
                <code>{{#if name}}…{{/if}}</code>.
            </p>
            <ul style="font-family:monospace;font-size:0.82rem;color:#333;list-style:none;padding-left:0;line-height:1.6;margin:0">
                <?php foreach ($placeholders as $ph): ?>
                    <li>{{<?= htmlspecialchars($ph) ?>}}</li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
    </div>

</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>

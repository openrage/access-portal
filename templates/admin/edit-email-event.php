<?php include __DIR__ . '/../layout/header.php'; ?>

<?php $csrf = htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8'); ?>

<div style="margin-bottom:20px">
    <a href="/admin/email-notifications" style="color:#3182ce;text-decoration:none;font-size:0.9rem">&larr; All Email Events</a>
</div>

<h2 style="margin:0 0 6px"><?= htmlspecialchars($event['label']) ?></h2>
<div style="color:#888;font-family:monospace;font-size:0.85rem;margin-bottom:6px"><?= htmlspecialchars($event['event_key']) ?> &middot; <?= htmlspecialchars($event['source']) ?></div>
<?php if (!empty($event['description'])): ?>
    <p style="color:#555;margin:0 0 20px"><?= htmlspecialchars($event['description']) ?></p>
<?php endif; ?>

<div style="display:grid;grid-template-columns:2fr 1fr;gap:24px;align-items:start">

    <div style="background:white;border-radius:8px;padding:20px;box-shadow:0 2px 8px rgba(0,0,0,0.06)">
        <h3 style="margin-top:0">Template</h3>
        <form method="POST" action="/admin/email-notifications/update">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="event_key" value="<?= htmlspecialchars($event['event_key']) ?>">

            <div style="margin-bottom:14px">
                <label style="display:flex;align-items:center;gap:8px;font-weight:600">
                    <input type="checkbox" name="enabled" value="1" <?= $event['enabled'] ? 'checked' : '' ?>>
                    Event enabled
                </label>
            </div>

            <div style="margin-bottom:14px">
                <label style="display:block;font-weight:600;margin-bottom:4px">Subject Template</label>
                <input type="text" name="subject_template" value="<?= htmlspecialchars($event['subject_template']) ?>" style="width:100%;padding:8px;border:1px solid #ccc;border-radius:4px;font-family:monospace">
            </div>

            <div style="margin-bottom:14px">
                <label style="display:block;font-weight:600;margin-bottom:4px">Body Template</label>
                <textarea name="body_template" rows="20" style="width:100%;padding:8px;border:1px solid #ccc;border-radius:4px;font-family:monospace;font-size:0.85rem"><?= htmlspecialchars($event['body_template']) ?></textarea>
            </div>

            <button type="submit" class="btn btn-transfer">Save Template</button>
        </form>
    </div>

    <div>
        <div style="background:white;border-radius:8px;padding:20px;box-shadow:0 2px 8px rgba(0,0,0,0.06);margin-bottom:20px">
            <h3 style="margin-top:0">Recipients</h3>

            <?php if (!empty($recipients)): ?>
                <table style="width:100%;font-size:0.88rem">
                    <thead>
                        <tr><th align="left">Email</th><th>Type</th><th>On</th><th></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recipients as $r): ?>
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
                                    <input type="hidden" name="event_key" value="<?= htmlspecialchars($event['event_key']) ?>">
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
                                    <input type="hidden" name="event_key" value="<?= htmlspecialchars($event['event_key']) ?>">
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
                <p style="color:#888;font-size:0.88rem">No recipients configured. The event will not send until at least one is added.</p>
            <?php endif; ?>

            <hr style="margin:14px 0;border:none;border-top:1px solid #eee">

            <form method="POST" action="/admin/email-notifications/recipients/add">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="event_key" value="<?= htmlspecialchars($event['event_key']) ?>">

                <label style="display:block;font-weight:600;margin-bottom:4px;font-size:0.85rem">Add Recipient</label>
                <input type="email" name="email" required placeholder="user@example.com" style="width:100%;padding:6px;border:1px solid #ccc;border-radius:4px;margin-bottom:6px">
                <input type="text" name="label" placeholder="Label (optional)" style="width:100%;padding:6px;border:1px solid #ccc;border-radius:4px;margin-bottom:6px">
                <select name="recipient_type" style="width:100%;padding:6px;border:1px solid #ccc;border-radius:4px;margin-bottom:8px">
                    <option value="to">To</option>
                    <option value="cc">CC</option>
                    <option value="bcc">BCC</option>
                </select>
                <button type="submit" class="btn btn-transfer" style="width:100%">Add</button>
            </form>
        </div>

        <?php if (!empty($placeholders)): ?>
        <div style="background:white;border-radius:8px;padding:20px;box-shadow:0 2px 8px rgba(0,0,0,0.06)">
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

<?php include __DIR__ . '/../layout/header.php'; ?>

<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <h2 style="margin:0">Email Notifications</h2>
</div>

<p style="color:#555;margin-bottom:20px">
    Configure which HR and module events trigger email notifications, edit subject and body templates,
    and manage recipient groups. Events register themselves automatically &mdash; defaults are inserted on
    first use and never overwrite your edits.
</p>

<?php if (!empty($events)): ?>
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>Event</th>
                <th>Source</th>
                <th>Recipients</th>
                <th style="width:90px">Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($events as $event):
            $key  = $event['event_key'];
            $rcps = $recipients[$key] ?? [];
            $enabledCount = count(array_filter($rcps, fn($r) => $r['enabled']));
            ?>
            <tr>
                <td>
                    <strong><?= htmlspecialchars($event['label']) ?></strong>
                    <div style="color:#888;font-size:0.78rem;font-family:monospace"><?= htmlspecialchars($key) ?></div>
                    <?php if (!empty($event['description'])): ?>
                        <div style="color:#666;font-size:0.85rem;margin-top:4px"><?= htmlspecialchars($event['description']) ?></div>
                    <?php endif; ?>
                </td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($event['source']) ?></td>
                <td style="font-size:0.9rem">
                    <?= $enabledCount ?> active
                    <?php if (count($rcps) > $enabledCount): ?>
                        <span style="color:#888"> / <?= count($rcps) ?> total</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($event['enabled']): ?>
                        <span class="badge badge-success">Enabled</span>
                    <?php else: ?>
                        <span class="badge badge-secondary">Disabled</span>
                    <?php endif; ?>
                </td>
                <td class="actions-col">
                    <a href="/admin/email-notifications/edit?key=<?= urlencode($key) ?>" class="btn btn-transfer">Edit</a>
                    <form method="POST" action="/admin/email-notifications/toggle" style="display:inline">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="event_key" value="<?= htmlspecialchars($key) ?>">
                        <input type="hidden" name="enabled" value="<?= $event['enabled'] ? '0' : '1' ?>">
                        <button type="submit" class="btn <?= $event['enabled'] ? 'btn-terminate' : 'btn-transfer' ?>">
                            <?= $event['enabled'] ? 'Disable' : 'Enable' ?>
                        </button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
    <div style="background:white;border-radius:8px;padding:40px;text-align:center;color:#666;box-shadow:0 2px 8px rgba(0,0,0,0.06)">
        No email events registered yet.
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

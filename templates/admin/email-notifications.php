<?php include __DIR__ . '/../layout/header.php'; ?>

<div class="page-header">
    <div>
        <h2>Email Notifications</h2>
        <p class="page-subtitle">Configure which HR and module events trigger email notifications.</p>
    </div>
</div>

<div class="callout callout-info" style="margin-bottom:24px">
    Each event can have multiple <strong>template groups</strong> &mdash; for example, a detailed
    group for Helpdesk and a summary group for Management, each with its own subject, body, and
    recipient list.
</div>

<?php if (!empty($events)): ?>
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>Event</th>
                <th>Source</th>
                <th class="nowrap">Template Groups</th>
                <th class="nowrap">Recipients</th>
                <th style="width:90px">Status</th>
                <th style="width:160px">Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($events as $event):
            $key = $event['event_key'];
            $s   = $summary[$key] ?? ['group_count'=>0, 'enabled_groups'=>0, 'recipient_count'=>0];
            ?>
            <tr>
                <td>
                    <strong><?= htmlspecialchars($event['label']) ?></strong>
                    <div class="text-mono text-xs text-muted" style="margin-top:2px"><?= htmlspecialchars($key) ?></div>
                    <?php if (!empty($event['description'])): ?>
                        <div class="text-sm text-muted" style="margin-top:4px"><?= htmlspecialchars($event['description']) ?></div>
                    <?php endif; ?>
                </td>
                <td class="text-sm text-muted nowrap"><?= htmlspecialchars($event['source']) ?></td>
                <td class="text-sm">
                    <strong><?= $s['enabled_groups'] ?></strong> active
                    <?php if ($s['group_count'] !== $s['enabled_groups']): ?>
                        <span class="text-muted"> / <?= $s['group_count'] ?> total</span>
                    <?php endif; ?>
                </td>
                <td class="text-sm"><?= $s['recipient_count'] ?></td>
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
                        <button type="submit" class="btn <?= $event['enabled'] ? 'btn-secondary' : 'btn-success' ?>">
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
    <div class="empty-state">
        <div class="empty-state-icon">&#9993;</div>
        <div class="empty-state-title">No email events registered</div>
        <p>Events are registered automatically by core HR workflows and modules.</p>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

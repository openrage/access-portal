<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Audit Log</h2>

<div class="quick-actions" style="margin-bottom: 25px;">
    <a href="/hr/requests" class="action-btn">Back to HR Requests</a>
    <a href="/hr/audit-log/export" class="action-btn btn-export">Export CSV</a>
</div>

<?php if (!empty($logs)): ?>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>Time</th>
                    <th>User</th>
                    <th>Action</th>
                    <th>Badge Number</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)$log["created_at"]) ?></td>
                        <td><?= htmlspecialchars((string)$log["username"]) ?></td>
                        <td><?= htmlspecialchars((string)$log["action"]) ?></td>
                        <td><?= htmlspecialchars((string)($log["badge_number"] ?? "")) ?></td>
                        <td>
                            <pre style="max-width: 400px; overflow-x: auto; white-space: pre-wrap; font-size: 12px;">
<?= htmlspecialchars(json_encode(json_decode($log["details"] ?? '{}'), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?>
                        </pre>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else: ?>
    <p>No audit logs found yet.</p>
<?php endif; ?>
<?php include __DIR__ . '/../layout/footer.php'; ?>
<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Connectors</h2>

<p>Manage and run self-contained connectors for external systems.</p>

<div class="mb-3">
    <a href="/admin/access-matrix" class="btn btn-transfer">Access Matrix</a>
    <a href="/admin/systems" class="btn btn-transfer">Manage Systems</a>
    <a href="/admin/job-codes" class="btn btn-transfer">Manage Job Codes</a>
</div>

<?php if (!empty($connectors)): ?>
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Name</th>
                <th>Key</th>
                <th>Description</th>
                <th>Status</th>
                <th>Last Run</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($connectors as $connector): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($connector['name']) ?></strong></td>
                    <td><?= htmlspecialchars($connector['key']) ?></td>
                    <td><?= htmlspecialchars($connector['description']) ?></td>
                    <td>
                        <?php if ($connector['active']): ?>
                            <span class="badge badge-success">Active</span>
                        <?php else: ?>
                            <span class="badge badge-secondary">Disabled</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (!empty($connector['last_run'])): ?>
                            <?= htmlspecialchars((new DateTimeImmutable($connector['last_run']['finished_at']))->format('Y-m-d H:i:s')) ?><br>
                            <strong><?= htmlspecialchars($connector['last_run']['status']) ?></strong>
                        <?php else: ?>
                            <span class="text-muted">Never run</span>
                        <?php endif; ?>
                    </td>
                    <td class="actions-col">
                        <a href="/admin/edit-connector?connector=<?= urlencode($connector['key']) ?>" class="btn btn-transfer">Configure</a>
                        <a href="/admin/connector-imports?connector=<?= urlencode($connector['key']) ?>" class="btn btn-transfer">View imports</a>
                        <form method="POST" action="/admin/run-connector" style="display: inline;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="connector_key" value="<?= htmlspecialchars($connector['key']) ?>">
                            <button type="submit" class="btn btn-transfer">Run now</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php else: ?>
    <p class="text-muted">No connectors found. Add a new connector folder under <code>src/Connectors/</code>.</p>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>
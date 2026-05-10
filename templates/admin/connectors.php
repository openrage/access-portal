<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Connectors</h2>

<p style="color:#555;margin-bottom:20px">Manage and run self-contained connectors for external systems.</p>


<?php if (!empty($connectors)): ?>
<div class="table-wrapper">
    <table class="data-table" data-table-id="admin-connectors">
        <thead>
            <tr>
                <th>Name</th>
                <th>Key</th>
                <th>Description</th>
                <th style="width:90px">Status</th>
                <th style="width:160px" data-sort-type="date">Last Run</th>
                <th data-no-sort>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($connectors as $connector): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($connector['name']) ?></strong></td>
                    <td><code><?= htmlspecialchars($connector['key']) ?></code></td>
                    <td style="color:#555;font-size:0.88rem"><?= htmlspecialchars($connector['description']) ?></td>
                    <td>
                        <?php if ($connector['active']): ?>
                            <span class="badge badge-success">Active</span>
                        <?php else: ?>
                            <span class="badge badge-secondary">Disabled</span>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:0.85rem">
                        <?php if (!empty($connector['last_run'])): ?>
                            <?= htmlspecialchars((new DateTimeImmutable($connector['last_run']['finished_at']))->format('Y-m-d H:i')) ?>
                            <br>
                            <?php $runStatus = $connector['last_run']['status']; ?>
                            <span class="badge <?= $runStatus === 'success' ? 'badge-success' : 'badge-danger' ?>">
                                <?= htmlspecialchars($runStatus) ?>
                            </span>
                        <?php else: ?>
                            <span style="color:#aaa">Never run</span>
                        <?php endif; ?>
                    </td>
                    <td class="actions-col">
                        <a href="/admin/edit-connector?connector=<?= urlencode($connector['key']) ?>" class="btn btn-transfer">Configure</a>
                        <a href="/admin/connector-imports?connector=<?= urlencode($connector['key']) ?>" class="btn btn-transfer">Imports</a>
                        <form method="POST" action="/admin/run-connector" style="display:inline">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="connector_key" value="<?= htmlspecialchars($connector['key']) ?>">
                            <button type="submit" class="btn btn-export">&#9654; Run</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
    <div style="background:white;border-radius:8px;padding:40px;text-align:center;color:#666;box-shadow:0 2px 8px rgba(0,0,0,0.06)">
        No connectors found. Add a connector folder under <code>src/Connectors/</code>.
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

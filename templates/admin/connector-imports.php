<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Imported Connector Data</h2>

<p>Review raw connector imports before HR reconciliation.</p>

<div class="mb-3">
    <a href="/admin/connectors" class="btn btn-transfer">Back to Connectors</a>
</div>

<?php if (!empty($imports)): ?>
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Source</th>
                <th>External ID</th>
                <th>Badge</th>
                <th>Full Name</th>
                <th>Imported At</th>
                <th>Raw Data</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($imports as $import): ?>
                <tr>
                    <td><?= htmlspecialchars($import['source_system']) ?></td>
                    <td><?= htmlspecialchars($import['external_id']) ?></td>
                    <td><?= htmlspecialchars($import['badge_number'] ?? '') ?></td>
                    <td><?= htmlspecialchars($import['full_name'] ?? '') ?></td>
                    <td><?= htmlspecialchars((new DateTimeImmutable($import['imported_at']))->format('Y-m-d H:i:s')) ?></td>
                    <td><pre><?= htmlspecialchars(json_encode($import['raw_data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php else: ?>
    <p class="text-muted">No imported connector records found for this connector.</p>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

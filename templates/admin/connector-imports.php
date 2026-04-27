<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Imported Connector Data</h2>

<p style="color:#555;margin-bottom:20px">Raw connector import records for review before reconciliation.</p>

<div style="margin-bottom:20px">
    <a href="/admin/connectors" class="action-btn" style="background:#6c757d">&#8592; Connectors</a>
</div>

<?php if (!empty($imports)): ?>
<div class="table-wrapper">
    <table style="min-width:800px">
        <thead>
            <tr>
                <th style="width:110px">Source</th>
                <th style="width:120px">External ID</th>
                <th style="width:90px">Badge</th>
                <th style="width:160px">Full Name</th>
                <th style="width:140px">Imported At</th>
                <th>Raw Data</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($imports as $import): ?>
                <tr>
                    <td><code style="font-size:0.82rem"><?= htmlspecialchars($import['source_system']) ?></code></td>
                    <td style="font-size:0.88rem"><?= htmlspecialchars($import['external_id']) ?></td>
                    <td style="font-size:0.88rem"><?= htmlspecialchars($import['badge_number'] ?? '') ?></td>
                    <td><?= htmlspecialchars($import['full_name'] ?? '') ?></td>
                    <td style="font-size:0.82rem;white-space:nowrap;color:#555">
                        <?= htmlspecialchars((new DateTimeImmutable($import['imported_at']))->format('Y-m-d H:i')) ?>
                    </td>
                    <td>
                        <details>
                            <summary style="font-size:0.8rem;color:#888;cursor:pointer;user-select:none">View JSON</summary>
                            <pre style="max-width:420px;overflow-x:auto;white-space:pre-wrap;
                                       font-size:0.78rem;margin:6px 0 0;background:#f8f9fc;
                                       border:1px solid #e4e8f0;border-radius:4px;padding:8px"><?= htmlspecialchars(json_encode($import['raw_data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre>
                        </details>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
    <div style="background:white;border-radius:8px;padding:40px;text-align:center;color:#666;box-shadow:0 2px 8px rgba(0,0,0,0.06)">
        No imported connector records found for this connector.
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

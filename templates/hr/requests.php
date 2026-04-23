<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Recent HR Requests</h2>

<div class="quick-actions" style="margin-bottom: 25px;">
    <a href="/hr/new-hire" class="action-btn">+ New Hire Request</a>
    <a href="/people" class="action-btn">Manage People</a>
</div>

<?php if (!empty($rows)): ?>
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Type</th>
                <th>Name</th>
                <th>Positions</th>
                <th>Badge #</th>
                <th>Prox</th>
                <th>Date</th>
                <th>Status</th>
                <th>By</th>
                <th>At</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= (int)$r["request_id"] ?></td>
                    <td><?= htmlspecialchars((string)$r["request_type"]) ?></td>
                    <td><?= htmlspecialchars($r["first_name"] . " " . $r["last_name"]) ?></td>
                    <td><?= htmlspecialchars((string)($r["positions_display"] ?? "")) ?></td>
                    <td><?= htmlspecialchars((string)($r["badge_number"] ?? "")) ?></td>
                    <td><?= htmlspecialchars((string)($r["prox_card_number"] ?? "")) ?></td>
                    <td><?= htmlspecialchars((string)($r["start_or_effective_date"] ?? "")) ?></td>
                    <td><?= htmlspecialchars((string)($r["status"] ?? "")) ?></td>
                    <td><?= htmlspecialchars((string)($r["submitted_by"] ?? "")) ?></td>
                    <td><?= htmlspecialchars((string)($r["submitted_at"] ?? "")) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
    <p>No HR requests found yet.</p>
<?php endif; ?>
<?php include __DIR__ . '/../layout/footer.php'; ?>

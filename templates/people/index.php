<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Active People</h2>

<p><strong><?= number_format(count($rows)) ?></strong> active records shown</p>

<?php if (!empty($rows)): ?>
    <table>
        <thead>
            <tr>
                <th>Badge</th>
                <th>Name</th>
                <th>Prox Card</th>
                <th>Positions</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $r):
                $badge = htmlspecialchars((string)$r["badge_number"]);
                $name = htmlspecialchars($r["first_name"] . " " . $r["last_name"]);
                $prox = htmlspecialchars((string)($r["prox_card_number"] ?? ""));
                $pos  = htmlspecialchars((string)($r["positions_display"] ?? ""));
            ?>
                <tr>
                    <td><?= $badge ?></td>
                    <td><?= $name ?></td>
                    <td><?= $prox ?></td>
                    <td><?= $pos ?></td>
                    <td class="actions-col">
                        <a href="/hr/transfer?badge=<?= $badge ?>" class="btn btn-transfer">Transfer</a>
                        <a href="/hr/termination?badge=<?= $badge ?>" class="btn btn-terminate">Terminate</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php else: ?>
    <p>No active people found.</p>
<?php endif; ?>

<div class="quick-actions">
    <a href="/" class="action-btn">← Back to Dashboard</a>
    <a href="/hr/terminated-people" class="action-btn">View Terminated Employees</a>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>
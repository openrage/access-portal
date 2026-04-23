<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Terminated Employees</h2>

<p><strong><?= number_format(count($rows)) ?></strong> terminated records shown</p>

<?php if (!empty($rows)): ?>
    <table>
        <thead>
            <tr>
                <th>Badge</th>
                <th>Name</th>
                <th>Prox Card</th>
                <th>Last Positions</th>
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
                        <a href="/hr/rehire?badge=<?= $badge ?>" class="btn btn-rehire">Rehire</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php else: ?>
    <p>No terminated employees found.</p>
<?php endif; ?>

<div class="quick-actions">
    <a href="/" class="action-btn">← Back to Dashboard</a>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>
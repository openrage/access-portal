<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Terminated Employees</h2>

<?php if (!empty($rows)): ?>
    <table class="data-table" data-table-id="terminated-people">
        <thead>
            <tr>
                <th class="nowrap">Badge</th>
                <th class="col-name">Name</th>
                <th class="nowrap">Prox Card</th>
                <th class="col-positions">Last Positions</th>
                <th data-no-sort>Actions</th>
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
                    <td><strong class="cell-truncate cell-truncate-name" title="<?= $name ?>"><?= $name ?></strong></td>
                    <td><?= $prox ?></td>
                    <td><?php if ($pos !== ''): ?><span class="cell-truncate cell-truncate-positions" title="<?= $pos ?>"><?= $pos ?></span><?php endif; ?></td>
                    <td class="actions-col">
                        <a href="/hr/rehire?badge=<?= $badge ?>" class="btn btn-rehire">Rehire</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

<?php else: ?>
    <p>No terminated employees found<?php if (!empty($search)): ?> matching "<?= htmlspecialchars($search) ?>"<?php endif; ?>.</p>
<?php endif; ?>

<div class="quick-actions">
    <a href="/" class="action-btn">← Back to Dashboard</a>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>
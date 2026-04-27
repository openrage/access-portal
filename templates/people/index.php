<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Active People</h2>

<!-- Search Form -->
<form method="GET" action="/people" style="margin-bottom: 20px;">
    <div style="display: flex; gap: 10px; align-items: center;">
        <input type="text" name="search" value="<?= htmlspecialchars($search ?? '') ?>"
            placeholder="Search by name, badge, prox card, or custom fields..."
            style="flex: 1; padding: 8px; border: 1px solid #ccc; border-radius: 4px;">
        <button type="submit" class="action-btn" style="padding: 8px 16px;">Search</button>
        <?php if (!empty($search)): ?>
            <a href="/people" class="action-btn" style="padding: 8px 16px; background: #6c757d;">Clear</a>
        <?php endif; ?>
        <a href="/people/export?<?= http_build_query(['search' => $search ?? '']) ?>"
            class="action-btn btn-export">Export CSV</a>
    </div>
</form>

<?php if (!empty($rows)): ?>
    <table>
        <thead>
            <tr>
                <th>Badge</th>
                <th>Name</th>
                <th>Prox Card</th>
                <th>Positions</th>
                <?php foreach ($listFields as $lf): ?>
                    <th><?= htmlspecialchars($lf['field_label']) ?></th>
                <?php endforeach; ?>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $r):
                $badge = htmlspecialchars((string)$r['badge_number']);
                $name  = htmlspecialchars($r['first_name'] . ' ' . $r['last_name']);
                $prox  = htmlspecialchars((string)($r['prox_card_number'] ?? ''));
                $pos   = htmlspecialchars((string)($r['positions_display'] ?? ''));
            ?>
                <tr>
                    <td><?= $badge ?></td>
                    <td><?= $name ?></td>
                    <td><?= $prox ?></td>
                    <td><?= $pos ?></td>
                    <?php foreach ($listFields as $lf):
                        $fid = (int)$lf['field_id'];
                        $val = $r['_custom'][$fid] ?? '';
                        // Render booleans as Yes/No
                        if ($lf['field_type'] === 'boolean') {
                            $val = ($val === '1') ? 'Yes' : (($val === '0') ? 'No' : '');
                        }
                    ?>
                        <td><?= htmlspecialchars((string)$val) ?></td>
                    <?php endforeach; ?>
                    <td class="actions-col">
                        <a href="/people/edit?person_id=<?= (int)$r['person_id'] ?>" class="btn btn-transfer">Edit Fields</a>
                        <a href="/hr/transfer?badge=<?= $badge ?>" class="btn btn-transfer">Transfer</a>
                        <a href="/hr/termination?badge=<?= $badge ?>" class="btn btn-terminate">Terminate</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <!-- Pagination -->
    <div style="margin-top: 20px; text-align: center;">
        <p style="margin-bottom: 10px;">
            Showing <?= $offset + 1 ?>–<?= min($offset + count($rows), $total) ?> of <?= number_format($total) ?> people
        </p>
        <div>
            <?php if ($page > 1): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="action-btn" style="margin-right: 10px;">← Previous</a>
            <?php endif; ?>

            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                <?php if ($i === $page): ?>
                    <span style="margin: 0 5px; font-weight: bold;"><?= $i ?></span>
                <?php else: ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>" style="margin: 0 5px;"><?= $i ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($page < $totalPages): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="action-btn" style="margin-left: 10px;">Next →</a>
            <?php endif; ?>
        </div>
    </div>

<?php else: ?>
    <p>No active people found<?php if (!empty($search)): ?> matching "<?= htmlspecialchars($search) ?>"<?php endif; ?>.</p>
<?php endif; ?>

<div class="quick-actions">
    <a href="/" class="action-btn">← Back to Dashboard</a>
    <a href="/hr/terminated-people" class="action-btn">View Terminated Employees</a>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>

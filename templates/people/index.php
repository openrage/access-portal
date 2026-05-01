<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Active People</h2>

<!-- Search bar -->
<div class="search-bar">
    <form method="GET" action="/people" style="display:contents">
        <input type="text" name="search"
               value="<?= htmlspecialchars($search ?? '') ?>"
               placeholder="Search by name, badge, prox card, or custom fields…">
        <button type="submit" class="btn btn-transfer" style="margin:0">Search</button>
        <?php if (!empty($search)): ?>
            <a href="/people" class="btn btn-secondary" style="margin:0">Clear</a>
        <?php endif; ?>
        <a href="/people/export?<?= http_build_query(['search' => $search ?? '']) ?>"
           class="btn btn-export" style="margin:0 0 0 auto">Export CSV</a>
    </form>
</div>

<?php if (!empty($rows)): ?>

<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>Badge</th>
                <th>Name</th>
                <th>Department</th>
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
                $dept  = htmlspecialchars((string)($r['department_name'] ?? ''));
                $prox  = htmlspecialchars((string)($r['prox_card_number'] ?? ''));
                $pos   = htmlspecialchars((string)($r['positions_display'] ?? ''));
            ?>
                <tr>
                    <td><code style="background:none;border:none;padding:0;font-size:0.9em;color:#555"><?= $badge ?></code></td>
                    <td><strong><?= $name ?></strong></td>
                    <td><?= $dept ?></td>
                    <td><?= $prox ?></td>
                    <td><?= $pos ?></td>
                    <?php foreach ($listFields as $lf):
                        $fid = (int)$lf['field_id'];
                        $val = (string)($r['_custom'][$fid] ?? '');
                        if ($lf['field_type'] === 'boolean') {
                            echo '<td>' . htmlspecialchars(($val === '1') ? 'Yes' : (($val === '0') ? 'No' : '')) . '</td>';
                        } elseif ($lf['field_type'] === 'person' && $val !== '') {
                            $refName = $personRefNamesById[(int)$val] ?? '';
                            if ($refName !== '') {
                                echo '<td><a href="/people/edit?person_id=' . (int)$val . '" class="badge badge-info">' . htmlspecialchars($refName) . '</a></td>';
                            } else {
                                echo '<td></td>';
                            }
                        } else {
                            echo '<td>' . htmlspecialchars($val) . '</td>';
                        }
                    endforeach; ?>
                    <td class="actions-col">
                        <a href="/people/edit?person_id=<?= (int)$r['person_id'] ?>" class="btn btn-transfer">Edit</a>
                        <a href="/hr/transfer?badge=<?= $badge ?>" class="btn btn-transfer">Transfer</a>
                        <a href="/hr/termination?badge=<?= $badge ?>" class="btn btn-terminate">Terminate</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Pagination -->
<p class="pagination-info">
    Showing <?= $offset + 1 ?>–<?= min($offset + count($rows), $total) ?> of <?= number_format($total) ?> people
</p>
<div class="pagination">
    <?php if ($page > 1): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="page-link">&#8592; Prev</a>
    <?php endif; ?>

    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"
           class="page-link <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
    <?php endfor; ?>

    <?php if ($page < $totalPages): ?>
        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="page-link">Next &#8594;</a>
    <?php endif; ?>
</div>

<?php else: ?>
    <div class="empty-state">
        <div class="empty-state-icon">&#128100;</div>
        <div class="empty-state-title">No active people found</div>
        <?php if (!empty($search)): ?>
            <p>No matches for "<strong><?= htmlspecialchars($search) ?></strong>". Try a different search term.</p>
        <?php else: ?>
            <p>Use <a href="/hr/new-hire">New Hire</a> to add an employee.</p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="quick-actions">
    <a href="/" class="action-btn">&#8592; Dashboard</a>
    <a href="/hr/terminated-people" class="action-btn btn-secondary" style="background:#6c757d">Terminated Employees</a>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>

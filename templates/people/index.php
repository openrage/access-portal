<?php include __DIR__ . '/../layout/header.php'; ?>

<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:16px">
    <h2 style="margin:0">Active People</h2>
    <a href="/people/export?<?= http_build_query(['search' => $search ?? '']) ?>"
       class="btn btn-export" style="margin:0">Export CSV</a>
</div>

<?php if (!empty($rows)): ?>

<div class="table-wrapper">
    <table class="data-table" data-table-id="people">
        <thead>
            <tr>
                <th class="nowrap">Badge</th>
                <th class="col-name">Name</th>
                <th class="col-dept">Department</th>
                <th class="nowrap">Prox Card</th>
                <th class="col-positions">Positions</th>
                <?php foreach ($listFields as $lf):
                    $fname = (string)($lf['field_name'] ?? '');
                    $thCls = $fname === 'job_title' ? ' class="col-jobtitle"' : '';
                ?>
                    <th<?= $thCls ?>><?= htmlspecialchars($lf['field_label']) ?></th>
                <?php endforeach; ?>
                <th data-no-sort>Actions</th>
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
                    <td><strong class="cell-truncate cell-truncate-name" title="<?= $name ?>"><?= $name ?></strong></td>
                    <td><?php if ($dept !== ''): ?><span class="cell-truncate cell-truncate-dept" title="<?= $dept ?>"><?= $dept ?></span><?php endif; ?></td>
                    <td><?= $prox ?></td>
                    <td><?php if ($pos !== ''): ?><span class="cell-truncate cell-truncate-positions" title="<?= $pos ?>"><?= $pos ?></span><?php endif; ?></td>
                    <?php foreach ($listFields as $lf):
                        $fid   = (int)$lf['field_id'];
                        $fname = (string)($lf['field_name'] ?? '');
                        $val   = (string)($r['_custom'][$fid] ?? '');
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
                            // Default: every text-type custom field gets a
                            // truncate wrapper so a single long value can't
                            // blow the table past the viewport. Job Title
                            // gets the slightly narrower variant.
                            $esc = htmlspecialchars($val);
                            if ($val === '') {
                                echo '<td></td>';
                            } else {
                                $variant = $fname === 'job_title' ? ' cell-truncate-jobtitle' : '';
                                echo '<td><span class="cell-truncate' . $variant . '" title="' . $esc . '">' . $esc . '</span></td>';
                            }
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

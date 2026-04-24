<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Recent HR Requests</h2>

<div class="quick-actions" style="margin-bottom: 25px;">
    <a href="/hr/new-hire" class="action-btn">+ New Hire Request</a>
    <a href="/people" class="action-btn">Manage People</a>
</div>

<!-- Search Form -->
<form method="GET" action="/hr/requests" style="margin-bottom: 20px;">
    <div style="display: flex; gap: 10px; align-items: center;">
        <input type="text" name="search" value="<?= htmlspecialchars($search ?? '') ?>"
            placeholder="Search by name, badge, type, or submitter..."
            style="flex: 1; padding: 8px; border: 1px solid #ccc; border-radius: 4px;">
        <button type="submit" class="action-btn" style="padding: 8px 16px;">Search</button>
        <?php if (!empty($search)): ?>
            <a href="/hr/requests" class="action-btn" style="padding: 8px 16px; background: #6c757d;">Clear</a>
        <?php endif; ?>
        <a href="/hr/requests/export?<?= http_build_query(['search' => $search ?? '']) ?>"
            class="action-btn btn-export">Export CSV</a>
    </div>
</form>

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

    <!-- Pagination -->
    <div style="margin-top: 20px; text-align: center;">
        <p style="margin-bottom: 10px;">
            Showing <?= $offset + 1 ?>-<?= min($offset + count($rows), $total) ?> of <?= number_format($total) ?> requests
        </p>
        <div>
            <?php if ($page > 1): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="action-btn" style="margin-right: 10px;">← Previous</a>
            <?php endif; ?>

            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                <?php if ($i == $page): ?>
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
    <p>No HR requests found<?php if (!empty($search)): ?> matching "<?= htmlspecialchars($search) ?>"<?php endif; ?>.</p>
<?php endif; ?>
<?php include __DIR__ . '/../layout/footer.php'; ?>
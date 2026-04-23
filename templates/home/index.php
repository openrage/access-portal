<?php include __DIR__ . '/../layout/header.php'; ?>

<h2>Welcome back, <?= htmlspecialchars($user["username"] ?? "User") ?>!</h2>

<div class="dashboard-grid">
    
    <!-- Active People Card -->
    <div class="stat-card">
        <div class="stat-icon">👥</div>
        <h3>Active People</h3>
        <p class="stat-number"><?= number_format($activePeopleCount) ?></p>
        <a href="/people" class="stat-link">View all active people →</a>
    </div>

    <!-- Recent Requests Card -->
    <div class="stat-card">
        <div class="stat-icon">📋</div>
        <h3>Recent Requests</h3>
        <p class="stat-number"><?= count($recentRequests) ?></p>
        <a href="/hr/requests" class="stat-link">View all requests →</a>
    </div>

    <!-- Last 30 Days Card -->
    <div class="stat-card">
        <div class="stat-icon">📅</div>
        <h3>Last 30 Days</h3>
        <p class="stat-number"><?= number_format($totalRequests) ?></p>
        <p class="stat-label">HR Requests</p>
    </div>
</div>

<h3>Recent Activity</h3>

<?php if (!empty($recentRequests)): ?>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Type</th>
                <th>Name</th>
                <th>Date</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($recentRequests as $r): ?>
                <tr>
                    <td><?= (int)$r["request_id"] ?></td>
                    <td><?= htmlspecialchars($r["request_type"] ?? '') ?></td>
                    <td><?= htmlspecialchars($r["first_name"] . " " . $r["last_name"]) ?></td>
                    <td><?= htmlspecialchars($r["start_or_effective_date"] ?? '') ?></td>
                    <td><?= htmlspecialchars($r["status"] ?? 'Requested') ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php else: ?>
    <p>No recent activity found.</p>
<?php endif; ?>

<div class="quick-actions">
    <a href="/hr/new-hire" class="action-btn">+ New Hire Request</a>
    <a href="/people" class="action-btn">Manage People (Transfer / Terminate)</a>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>

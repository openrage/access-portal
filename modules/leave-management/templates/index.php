<div style="display:flex;align-items:center;gap:12px;margin-bottom:8px">
    <a href="/" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; Home</a>
</div>
<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <div>
        <h2 style="margin:0"><?= htmlspecialchars($pageTitle ?? 'Leave of Absence') ?></h2>
        <p style="margin:4px 0 0;color:#888;font-size:0.88rem">Module: leave-management &mdash; access suspension on LOA, restore on return</p>
    </div>
</div>

<div style="background:#fffaf0;border:1px solid #f6e05e;border-left:4px solid #d69e2e;border-radius:8px;padding:14px 18px;margin-bottom:20px">
    <strong style="color:#744210">Module stub.</strong>
    <span style="color:#744210;font-size:0.9rem">
        This page is a placeholder demonstrating the Module Engine.
        A real implementation would record LOA start/end events, suspend
        access via the connector framework, and restore on return.
    </span>
</div>

<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>Employee</th>
                <th style="width:110px">Badge</th>
                <th style="width:120px">Leave Start</th>
                <th style="width:120px">Expected Return</th>
                <th style="width:120px">Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows ?? [])): ?>
            <tr><td colspan="5" style="text-align:center;color:#999;padding:40px">No leave events on file.</td></tr>
            <?php else: ?>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= htmlspecialchars(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')) ?></td>
                <td><?= htmlspecialchars((string)($r['badge_number'] ?? '')) ?></td>
                <td><?= htmlspecialchars((string)($r['leave_start'] ?? '')) ?></td>
                <td><?= htmlspecialchars((string)($r['expected_return'] ?? '')) ?></td>
                <td><?= htmlspecialchars((string)($r['status'] ?? '')) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

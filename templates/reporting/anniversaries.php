<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
$viewLabels = [
    'upcoming'  => 'All — by Next Anniversary',
    'upcoming30'=> 'Next 30 Days',
    'upcoming60'=> 'Next 60 Days',
    'upcoming90'=> 'Next 90 Days',
    '5plus'     => '5+ Years',
    '10plus'    => '10+ Years',
    '15plus'    => '15+ Years',
    '20plus'    => '20+ Years',
];
$currentLabel = $viewLabels[$view] ?? 'All';

function milestone_badge(int $years): string {
    if ($years >= 20) return '<span class="badge badge-purple" style="font-size:0.72rem">20+ yrs</span>';
    if ($years >= 15) return '<span class="badge" style="background:#d69e2e;color:#fff;font-size:0.72rem">15+ yrs</span>';
    if ($years >= 10) return '<span class="badge badge-danger" style="font-size:0.72rem">10+ yrs</span>';
    if ($years >= 5)  return '<span class="badge badge-info" style="font-size:0.72rem">5+ yrs</span>';
    return '';
}

function anniversary_soon_class(int $days): string {
    if ($days <= 7)  return 'background:#fff5f5;';
    if ($days <= 30) return 'background:#fffff0;';
    if ($days <= 60) return 'background:#f0fff4;';
    return '';
}
?>

<div style="display:flex;align-items:center;gap:12px;margin-bottom:8px">
    <a href="/reports" style="color:#888;font-size:0.9rem;text-decoration:none">&#8592; Reports</a>
</div>
<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <div>
        <h2 style="margin:0">Service Anniversaries</h2>
        <p style="margin:4px 0 0;color:#888;font-size:0.88rem">Active employees by years of service — <?= htmlspecialchars($currentLabel) ?></p>
    </div>
    <a href="/reports/anniversaries/export?<?= htmlspecialchars(http_build_query(['view' => $view, 'department_id' => $deptId])) ?>"
       class="btn btn-export">Export CSV</a>
</div>

<!-- ── Upcoming Counts ─────────────────────────────────────── -->
<div style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:20px">
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:10px 16px;display:flex;align-items:center;gap:10px">
        <span style="font-size:1rem">&#127881;</span>
        <div>
            <div style="font-size:0.72rem;color:#718096;text-transform:uppercase;letter-spacing:0.04em">Next 30 days</div>
            <div style="font-size:1.3rem;font-weight:700;color:<?= (int)$counts['next_30'] > 0 ? '#c53030' : '#2d3748' ?>">
                <?= (int)$counts['next_30'] ?>
            </div>
        </div>
    </div>
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:10px 16px;display:flex;align-items:center;gap:10px">
        <span style="font-size:1rem">&#128197;</span>
        <div>
            <div style="font-size:0.72rem;color:#718096;text-transform:uppercase;letter-spacing:0.04em">Next 60 days</div>
            <div style="font-size:1.3rem;font-weight:700;color:#2d3748"><?= (int)$counts['next_60'] ?></div>
        </div>
    </div>
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:10px 16px;display:flex;align-items:center;gap:10px">
        <span style="font-size:1rem">&#128336;</span>
        <div>
            <div style="font-size:0.72rem;color:#718096;text-transform:uppercase;letter-spacing:0.04em">Next 90 days</div>
            <div style="font-size:1.3rem;font-weight:700;color:#2d3748"><?= (int)$counts['next_90'] ?></div>
        </div>
    </div>
    <div style="flex:1;min-width:120px"></div>
</div>

<!-- ── Filters Row ─────────────────────────────────────────── -->
<div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:20px;align-items:flex-start">

    <!-- View pills -->
    <div style="display:flex;flex-wrap:wrap;gap:4px">
        <?php foreach ($viewLabels as $val => $lbl): ?>
        <a href="/reports/anniversaries?<?= htmlspecialchars(http_build_query(['view' => $val, 'department_id' => $deptId])) ?>"
           style="padding:5px 12px;border-radius:20px;font-size:0.82rem;text-decoration:none;border:1px solid #e2e8f0;
                  <?= $view === $val ? 'background:#2b6cb0;color:#fff;border-color:#2b6cb0' : 'background:#f7fafc;color:#4a5568' ?>">
            <?= $lbl ?>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Department filter -->
    <?php if (!empty($departments)): ?>
    <form method="GET" action="/reports/anniversaries" style="display:flex;gap:8px;align-items:center">
        <input type="hidden" name="view" value="<?= htmlspecialchars($view) ?>">
        <select name="department_id" style="padding:6px 10px;border:1px solid #ddd;border-radius:6px;font-size:0.85rem"
                onchange="this.form.submit()">
            <option value="">All Departments</option>
            <?php foreach ($departments as $dept): ?>
            <option value="<?= $dept['department_id'] ?>"
                    <?= (string)$deptId === (string)$dept['department_id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($dept['department_name']) ?>
            </option>
            <?php endforeach; ?>
        </select>
        <?php if ($deptId): ?>
        <a href="/reports/anniversaries?view=<?= htmlspecialchars($view) ?>" style="font-size:0.82rem;color:#3182ce">Clear</a>
        <?php endif; ?>
    </form>
    <?php endif; ?>

</div>

<!-- ── Legend ────────────────────────────────────────────── -->
<div style="display:flex;gap:16px;flex-wrap:wrap;font-size:0.78rem;color:#718096;margin-bottom:12px">
    <span style="display:flex;align-items:center;gap:5px">
        <span style="width:14px;height:14px;background:#fff5f5;border:1px solid #fed7d7;border-radius:3px;display:inline-block"></span> Within 7 days
    </span>
    <span style="display:flex;align-items:center;gap:5px">
        <span style="width:14px;height:14px;background:#fffff0;border:1px solid #fefcbf;border-radius:3px;display:inline-block"></span> Within 30 days
    </span>
    <span style="display:flex;align-items:center;gap:5px">
        <span style="width:14px;height:14px;background:#f0fff4;border:1px solid #c6f6d5;border-radius:3px;display:inline-block"></span> Within 60 days
    </span>
</div>

<div style="font-size:0.85rem;color:#888;margin-bottom:8px"><?= count($people) ?> employee<?= count($people) !== 1 ? 's' : '' ?></div>

<!-- ── Results ─────────────────────────────────────────────── -->
<?php if (!empty($people)): ?>
<div class="table-wrapper">
    <table>
        <thead>
            <tr>
                <th>Name</th>
                <th style="width:90px">Badge</th>
                <th>Department</th>
                <th style="width:110px">Hire Date</th>
                <th style="text-align:center;width:80px">Years</th>
                <th style="width:130px">Next Anniversary</th>
                <th style="text-align:center;width:80px">Days</th>
                <th style="width:100px">Milestone</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($people as $p):
                $days  = (int)$p['days_until_anniversary'];
                $years = (int)$p['years_of_service'];
                $rowStyle = anniversary_soon_class($days);
            ?>
            <tr style="<?= $rowStyle ?>">
                <td style="font-weight:500"><?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name']) ?></td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($p['badge_number']) ?></td>
                <td style="font-size:0.85rem;color:#555"><?= htmlspecialchars($p['department_name'] ?? '—') ?></td>
                <td style="font-size:0.85rem"><?= htmlspecialchars($p['hire_date']) ?></td>
                <td style="text-align:center">
                    <strong style="font-size:1rem"><?= $years ?></strong>
                </td>
                <td style="font-size:0.85rem;white-space:nowrap">
                    <?= htmlspecialchars($p['next_anniversary']) ?>
                </td>
                <td style="text-align:center">
                    <?php if ($days <= 7): ?>
                    <span style="background:#c53030;color:#fff;padding:2px 8px;border-radius:10px;font-size:0.78rem;font-weight:600"><?= $days ?>d</span>
                    <?php elseif ($days <= 30): ?>
                    <span style="background:#d69e2e;color:#fff;padding:2px 8px;border-radius:10px;font-size:0.78rem;font-weight:600"><?= $days ?>d</span>
                    <?php elseif ($days <= 60): ?>
                    <span style="background:#38a169;color:#fff;padding:2px 8px;border-radius:10px;font-size:0.78rem;font-weight:600"><?= $days ?>d</span>
                    <?php else: ?>
                    <span style="color:#a0aec0;font-size:0.85rem"><?= $days ?>d</span>
                    <?php endif; ?>
                </td>
                <td><?= milestone_badge($years + 1) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
<div style="text-align:center;padding:60px 20px;color:#999">
    <div style="font-size:2rem;margin-bottom:12px">&#127881;</div>
    <div>No employees found for this view.</div>
    <?php if ($view !== 'upcoming' || $deptId): ?>
    <a href="/reports/anniversaries" style="display:inline-block;margin-top:10px;color:#3182ce">View all</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

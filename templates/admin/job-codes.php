<?php include __DIR__ . '/../layout/header.php'; ?>

<div style="display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
    <h2 style="margin:0">Job Codes</h2>
    <a href="/admin/new-job-code" class="btn btn-transfer">+ Add Job Code</a>
</div>

<p style="color:#555;margin-bottom:20px">Job codes determine which systems an employee should have access to via the access matrix.</p>


<?php if (!empty($jobCodes)): ?>
<div class="table-wrapper">
    <table class="data-table" data-table-id="admin-job-codes">
        <thead>
            <tr>
                <th>Job Code</th>
                <th>Description</th>
                <th style="width:110px">Type</th>
                <th style="width:90px">Status</th>
                <th data-no-sort>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($jobCodes as $jobCode): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($jobCode['job_code']) ?></strong></td>
                    <td style="color:#555;font-size:0.9rem"><?= htmlspecialchars($jobCode['description']) ?></td>
                    <td>
                        <?php if (!empty($jobCode['is_management'])): ?>
                            <span class="badge" style="background:#5b3a91;color:#fff" title="Eligible to appear in the Manager dropdown">Management</span>
                        <?php else: ?>
                            <span style="color:#aaa;font-size:0.85rem">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($jobCode['active']): ?>
                            <span class="badge badge-success">Active</span>
                        <?php else: ?>
                            <span class="badge badge-secondary">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td class="actions-col">
                        <a href="/admin/edit-job-code?job_code_id=<?= $jobCode['job_code_id'] ?>" class="btn btn-transfer">Edit</a>
                        <form method="POST" action="/admin/delete-job-code" style="display:inline">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Security\Session::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="job_code_id" value="<?= $jobCode['job_code_id'] ?>">
                            <button type="submit" class="btn btn-terminate"
                                    onclick="return confirm('Delete this job code? This cannot be undone.')">
                                Delete
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
    <div style="background:white;border-radius:8px;padding:40px;text-align:center;color:#666;box-shadow:0 2px 8px rgba(0,0,0,0.06)">
        No job codes found. <a href="/admin/new-job-code" class="action-link">Add one</a>.
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../layout/footer.php'; ?>

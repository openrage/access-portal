<?php include __DIR__ . '/../layout/header.php'; ?>

<div class="container mx-auto px-4 py-8">
    <h1 class="text-3xl font-bold mb-8">Access Reconciliation</h1>

    <!-- Run Reconciliation Form -->
    <div class="bg-white shadow-md rounded-lg p-6 mb-8">
        <h2 class="text-xl font-semibold mb-4">Run Reconciliation</h2>
        <form method="post" action="/admin/run-reconciliation" class="flex gap-4 items-end">
            <div>
                <label for="source_system" class="block text-sm font-medium text-gray-700">Source System (optional)</label>
                <select name="source_system" id="source_system" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">All Systems</option>
                    <option value="active_directory">Active Directory</option>
                    <!-- Add more options as needed -->
                </select>
            </div>
            <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                Run Reconciliation
            </button>
        </form>
    </div>

    <!-- Filters -->
    <div class="bg-white shadow-md rounded-lg p-6 mb-8">
        <h2 class="text-xl font-semibold mb-4">Filter Results</h2>
        <form method="get" action="/admin/reconciliation" class="flex gap-4 items-end flex-wrap">
            <div>
                <label for="search" class="block text-sm font-medium text-gray-700">Search</label>
                <input type="text" name="search" id="search" value="<?= htmlspecialchars($filters['search'] ?? '') ?>" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" placeholder="External ID, Name...">
            </div>
            <div>
                <label for="confidence_min" class="block text-sm font-medium text-gray-700">Min Confidence</label>
                <select name="confidence_min" id="confidence_min" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="" <?= !isset($filters['confidence_min']) ? 'selected' : '' ?>>All</option>
                    <option value="95" <?= ($filters['confidence_min'] ?? null) == 95 ? 'selected' : '' ?>>95% (Strong)</option>
                    <option value="60" <?= ($filters['confidence_min'] ?? null) == 60 ? 'selected' : '' ?>>60% (Fuzzy)</option>
                    <option value="0" <?= ($filters['confidence_min'] ?? null) == 0 ? 'selected' : '' ?>>0% (No Match)</option>
                </select>
            </div>
            <div>
                <label for="issues" class="block text-sm font-medium text-gray-700">Issues</label>
                <select name="issues" id="issues" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="" <?= !isset($filters['issues']) ? 'selected' : '' ?>>All</option>
                    <option value="ghost" <?= ($filters['issues'] ?? '') === 'ghost' ? 'selected' : '' ?>>Ghost Accounts</option>
                    <option value="no_import" <?= ($filters['issues'] ?? '') === 'no_import' ? 'selected' : '' ?>>No Import Data</option>
                    <option value="no_job_code" <?= ($filters['issues'] ?? '') === 'no_job_code' ? 'selected' : '' ?>>No Job Code</option>
                    <option value="extra_access" <?= ($filters['issues'] ?? '') === 'extra_access' ? 'selected' : '' ?>>Extra Access</option>
                    <option value="missing_access" <?= ($filters['issues'] ?? '') === 'missing_access' ? 'selected' : '' ?>>Missing Access</option>
                    <option value="correct" <?= ($filters['issues'] ?? '') === 'correct' ? 'selected' : '' ?>>Correct</option>
                </select>
            </div>
            <div>
                <label for="source_system_filter" class="block text-sm font-medium text-gray-700">Source System</label>
                <select name="source_system" id="source_system_filter" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="" <?= !isset($filters['source_system']) ? 'selected' : '' ?>>All</option>
                    <option value="active_directory" <?= ($filters['source_system'] ?? '') === 'active_directory' ? 'selected' : '' ?>>Active Directory</option>
                </select>
            </div>
            <button type="submit" class="bg-gray-600 text-white px-4 py-2 rounded-md hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-gray-500 focus:ring-offset-2">
                Filter
            </button>
        </form>
    </div>

    <!-- Results Table -->
    <div class="bg-white shadow-md rounded-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-xl font-semibold">Reconciliation Results</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Source</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">External ID</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Name</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Badge</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Confidence</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Issues</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Matched Person</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Details</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php
                    function getRowClass($result) {
                        $issues = json_decode($result['issues'], true);
                        if (in_array('ghost', $issues)) return 'bg-red-50';
                        if (in_array('no_import', $issues)) return 'bg-blue-50';
                        if (in_array('no_job_code', $issues)) return 'bg-purple-50';
                        if (in_array('extra_access', $issues) || in_array('missing_access', $issues)) return 'bg-yellow-50';
                        if (in_array('correct', $issues)) return 'bg-green-50';
                        return '';
                    }
                    function getConfidenceClass($score) {
                        if ($score >= 95) return 'bg-green-100 text-green-800';
                        if ($score >= 60) return 'bg-yellow-100 text-yellow-800';
                        return 'bg-red-100 text-red-800';
                    }
                    function getIssueClass($issue) {
                        switch ($issue) {
                            case 'ghost': return 'bg-red-100 text-red-800';
                            case 'no_import': return 'bg-blue-100 text-blue-800';
                            case 'no_job_code': return 'bg-purple-100 text-purple-800';
                            case 'extra_access': return 'bg-orange-100 text-orange-800';
                            case 'missing_access': return 'bg-yellow-100 text-yellow-800';
                            case 'correct': return 'bg-green-100 text-green-800';
                            default: return 'bg-gray-100 text-gray-800';
                        }
                    }
                    ?>
                    <?php foreach ($results as $result): ?>
                        <tr class="<?= getRowClass($result) ?>">
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                <?= htmlspecialchars($result['source_system']) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?= htmlspecialchars($result['external_id']) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?= htmlspecialchars($result['full_name'] ?? '') ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?= htmlspecialchars($result['badge_number'] ?? '') ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= getConfidenceClass($result['confidence_score']) ?>">
                                    <?= $result['confidence_score'] ?>%
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?php if (!empty($result['issues'])): ?>
                                    <?php foreach (json_decode($result['issues'], true) as $issue): ?>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= getIssueClass($issue) ?>">
                                            <?= htmlspecialchars($issue) ?>
                                        </span>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="text-green-600">✓ OK</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?php if ($result['person_id']): ?>
                                    <?= htmlspecialchars(($result['first_name'] ?? '') . ' ' . ($result['last_name'] ?? '')) ?>
                                    <?php if (($result['person_status'] ?? '') === 'terminated'): ?>
                                        <span class="text-red-600">(Terminated)</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-gray-400">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-500">
                                <?php
                                $details = json_decode($result['details'], true);
                                if (!empty($details['job_codes'])) {
                                    echo '<strong>Job Codes:</strong> ' . implode(', ', $details['job_codes']) . '<br>';
                                }
                                if (!empty($details['expected_systems'])) {
                                    echo '<strong>Expected Systems:</strong> ' . implode(', ', $details['expected_systems']) . '<br>';
                                }
                                if (!empty($details['actual_systems'])) {
                                    echo '<strong>Actual Systems:</strong> ' . implode(', ', $details['actual_systems']) . '<br>';
                                }
                                if (!empty($details['missing_systems'])) {
                                    echo '<strong>Missing:</strong> ' . implode(', ', $details['missing_systems']) . '<br>';
                                }
                                if (!empty($details['extra_systems'])) {
                                    echo '<strong>Extra:</strong> ' . implode(', ', $details['extra_systems']) . '<br>';
                                }
                                if (!empty($details['imported_groups'])) {
                                    echo '<strong>AD Groups:</strong> ' . implode(', ', $details['imported_groups']) . '<br>';
                                }
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>
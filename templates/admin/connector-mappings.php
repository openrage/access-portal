<?php include __DIR__ . '/../layout/header.php'; ?>

<div class="container mx-auto px-4 py-8">
    <h1 class="text-3xl font-bold mb-8">Connector Group Mappings</h1>

    <!-- Add Mapping Form -->
    <div class="bg-white shadow-md rounded-lg p-6 mb-8">
        <h2 class="text-xl font-semibold mb-4">Add New Mapping</h2>
        <form method="post" action="/admin/add-connector-mapping" class="flex gap-4 items-end flex-wrap">
            <div>
                <label for="connector_key" class="block text-sm font-medium text-gray-700">Connector</label>
                <select name="connector_key" id="connector_key" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" required>
                    <option value="active_directory">Active Directory</option>
                    <!-- Add more connectors as needed -->
                </select>
            </div>
            <div>
                <label for="group_name" class="block text-sm font-medium text-gray-700">Group Name</label>
                <input type="text" name="group_name" id="group_name" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" required placeholder="e.g., Domain Admins">
            </div>
            <div>
                <label for="system_id" class="block text-sm font-medium text-gray-700">System</label>
                <select name="system_id" id="system_id" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" required>
                    <?php foreach ($systems as $system): ?>
                        <option value="<?= $system['system_id'] ?>"><?= htmlspecialchars($system['system_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                Add Mapping
            </button>
        </form>
    </div>

    <!-- Existing Mappings -->
    <div class="bg-white shadow-md rounded-lg p-6">
        <h2 class="text-xl font-semibold mb-4">Existing Mappings</h2>
        <?php if (empty($mappings)): ?>
            <p class="text-gray-500">No mappings configured yet.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Connector</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Group</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">System</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($mappings as $mapping): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                    <?= htmlspecialchars($mapping['connector_key']) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <?= htmlspecialchars($mapping['group_name']) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <?= htmlspecialchars($mapping['system_name']) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <form method="post" action="/admin/remove-connector-mapping" class="inline" onsubmit="return confirm('Are you sure you want to remove this mapping?')">
                                        <input type="hidden" name="connector_key" value="<?= htmlspecialchars($mapping['connector_key']) ?>">
                                        <input type="hidden" name="group_name" value="<?= htmlspecialchars($mapping['group_name']) ?>">
                                        <input type="hidden" name="system_id" value="<?= $mapping['system_id'] ?>">
                                        <button type="submit" class="text-red-600 hover:text-red-900">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../layout/footer.php'; ?>
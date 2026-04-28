<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Repositories\PortalUserRepository;
use App\Repositories\AdGroupMappingRepository;
use App\Security\Session;

class UserManagementController extends BaseController
{
    private const AVAILABLE_ROLES = [
        'admin'   => 'Administrator — full access to all features',
        'hr'      => 'HR Staff — requests, people, and HR workflows',
        'reports' => 'Reports — reporting and analytics access',
        'auditor' => 'Auditor — read-only access to audit logs and reports',
        'viewer'  => 'Viewer — basic read-only access',
    ];

    // ========================
    // User Management
    // ========================

    public function users(): Response
    {
        $this->requireAdmin();

        $pdo  = $this->getPdo();
        $repo = new PortalUserRepository($pdo);

        return $this->render('admin/users', [
            'users'          => $repo->listAll(),
            'availableRoles' => self::AVAILABLE_ROLES,
        ]);
    }

    public function newUserForm(): Response
    {
        $this->requireAdmin();

        return $this->render('admin/new-user', [
            'old'            => [],
            'errors'         => [],
            'availableRoles' => self::AVAILABLE_ROLES,
        ]);
    }

    public function createUser(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/users');

        $username    = strtolower(trim($_POST['username'] ?? ''));
        $displayName = trim($_POST['display_name'] ?? '');
        $status      = trim($_POST['status'] ?? 'active');
        $manualRoles = $this->sanitizeRoles($this->getPostArray('manual_roles'));
        $notes       = trim($_POST['notes'] ?? '');

        $errors = [];
        if ($username === '') {
            $errors['username'][] = 'Username is required.';
        } elseif (!preg_match('/^[a-z0-9._-]{1,100}$/i', $username)) {
            $errors['username'][] = 'Username may only contain letters, digits, dots, hyphens, and underscores.';
        }
        if (!in_array($status, ['active', 'inactive'], true)) {
            $errors['status'][] = 'Invalid status.';
        }

        $pdo  = $this->getPdo();
        $repo = new PortalUserRepository($pdo);

        if (empty($errors) && $repo->findByUsername($username) !== null) {
            $errors['username'][] = 'A portal record for that username already exists.';
        }

        if (!empty($errors)) {
            return $this->render('admin/new-user', [
                'old'            => $_POST,
                'errors'         => $errors,
                'availableRoles' => self::AVAILABLE_ROLES,
            ]);
        }

        try {
            $userId = $repo->create(
                $username,
                $displayName ?: $username,
                $status,
                $manualRoles,
                $notes !== '' ? $notes : null
            );

            $this->logAction('create_portal_user', [
                'user_id'  => $userId,
                'username' => $username,
                'roles'    => $manualRoles,
                'status'   => $status,
            ]);

            \App\Http\Flash::set('success', "User \"{$username}\" created.");
            header("Location: /admin/users");
            exit;
        } catch (\Throwable $e) {
            \App\Http\Flash::set('error', 'Failed to create user: ' . $e->getMessage());
            return $this->render('admin/new-user', [
                'old'            => $_POST,
                'errors'         => [],
                'availableRoles' => self::AVAILABLE_ROLES,
            ]);
        }
    }

    public function editUserForm(): Response
    {
        $this->requireAdmin();

        $userId = (int) ($_GET['user_id'] ?? 0);
        if ($userId <= 0) {
            \App\Http\Flash::set('error', 'Invalid user ID.');
            header("Location: /admin/users");
            exit;
        }

        $pdo  = $this->getPdo();
        $repo = new PortalUserRepository($pdo);
        $user = $repo->findById($userId);

        if (!$user) {
            \App\Http\Flash::set('error', 'User not found.');
            header("Location: /admin/users");
            exit;
        }

        return $this->render('admin/edit-user', [
            'portalUser'     => $user,
            'old'            => [],
            'errors'         => [],
            'availableRoles' => self::AVAILABLE_ROLES,
        ]);
    }

    public function updateUser(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/users');

        $userId = (int) ($_POST['user_id'] ?? 0);
        if ($userId <= 0) {
            \App\Http\Flash::set('error', 'Invalid user ID.');
            header("Location: /admin/users");
            exit;
        }

        $displayName = trim($_POST['display_name'] ?? '');
        $status      = trim($_POST['status'] ?? 'active');
        $manualRoles = $this->sanitizeRoles($this->getPostArray('manual_roles'));
        $notes       = trim($_POST['notes'] ?? '');

        $errors = [];
        if (!in_array($status, ['active', 'inactive'], true)) {
            $errors['status'][] = 'Invalid status.';
        }

        $pdo  = $this->getPdo();
        $repo = new PortalUserRepository($pdo);

        if (!empty($errors)) {
            $existing = $repo->findById($userId);
            return $this->render('admin/edit-user', [
                'portalUser'     => $existing,
                'old'            => $_POST,
                'errors'         => $errors,
                'availableRoles' => self::AVAILABLE_ROLES,
            ]);
        }

        $existing = $repo->findById($userId);
        if (!$existing) {
            \App\Http\Flash::set('error', 'User not found.');
            header("Location: /admin/users");
            exit;
        }

        try {
            $repo->update(
                $userId,
                $displayName ?: $existing['username'],
                $status,
                $manualRoles,
                $notes !== '' ? $notes : null
            );

            $this->logAction('update_portal_user', [
                'user_id'  => $userId,
                'username' => $existing['username'],
                'roles'    => $manualRoles,
                'status'   => $status,
            ]);

            \App\Http\Flash::set('success', "User \"{$existing['username']}\" updated.");
            header("Location: /admin/users");
            exit;
        } catch (\Throwable $e) {
            \App\Http\Flash::set('error', 'Failed to update user: ' . $e->getMessage());
            return $this->render('admin/edit-user', [
                'portalUser'     => $repo->findById($userId),
                'old'            => $_POST,
                'errors'         => [],
                'availableRoles' => self::AVAILABLE_ROLES,
            ]);
        }
    }

    public function deleteUser(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/users');

        $userId = (int) ($_POST['user_id'] ?? 0);
        if ($userId <= 0) {
            \App\Http\Flash::set('error', 'Invalid user ID.');
            header("Location: /admin/users");
            exit;
        }

        $pdo  = $this->getPdo();
        $repo = new PortalUserRepository($pdo);
        $user = $repo->findById($userId);

        if (!$user) {
            \App\Http\Flash::set('error', 'User not found.');
            header("Location: /admin/users");
            exit;
        }

        try {
            $repo->delete($userId);

            $this->logAction('delete_portal_user', [
                'user_id'  => $userId,
                'username' => $user['username'],
            ]);

            \App\Http\Flash::set('success', "Portal record for \"{$user['username']}\" deleted.");
        } catch (\Throwable $e) {
            \App\Http\Flash::set('error', 'Failed to delete user: ' . $e->getMessage());
        }

        header("Location: /admin/users");
        exit;
    }

    // ========================
    // AD Group Sync Management
    // ========================

    public function adSync(): Response
    {
        $this->requireAdmin();

        $pdo         = $this->getPdo();
        $mappingRepo = new AdGroupMappingRepository($pdo);

        return $this->render('admin/ad-sync', [
            'mappings'       => $mappingRepo->listAll(),
            'syncLogs'       => $mappingRepo->getRecentSyncLogs(15),
            'availableRoles' => self::AVAILABLE_ROLES,
        ]);
    }

    public function addAdMapping(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/ad-sync');

        $adGroupDn   = trim($_POST['ad_group_dn'] ?? '');
        $adGroupName = trim($_POST['ad_group_name'] ?? '');
        $portalRole  = trim($_POST['portal_role'] ?? '');
        $enabled     = ($_POST['enabled'] ?? '1') !== '0';

        if ($adGroupDn === '' || $portalRole === '') {
            \App\Http\Flash::set('error', 'AD Group DN and Portal Role are required.');
            header("Location: /admin/ad-sync");
            exit;
        }

        if (!array_key_exists($portalRole, self::AVAILABLE_ROLES)) {
            \App\Http\Flash::set('error', 'Invalid portal role selected.');
            header("Location: /admin/ad-sync");
            exit;
        }

        $pdo         = $this->getPdo();
        $mappingRepo = new AdGroupMappingRepository($pdo);

        try {
            $id = $mappingRepo->create($adGroupDn, $adGroupName ?: $adGroupDn, $portalRole, $enabled);

            $this->logAction('ad_mapping_created', [
                'mapping_id'    => $id,
                'ad_group_dn'   => $adGroupDn,
                'ad_group_name' => $adGroupName,
                'portal_role'   => $portalRole,
                'enabled'       => $enabled,
            ]);

            \App\Http\Flash::set('success', 'AD group mapping added.');
        } catch (\Throwable $e) {
            \App\Http\Flash::set('error', 'Failed to add mapping: ' . $e->getMessage());
        }

        header("Location: /admin/ad-sync");
        exit;
    }

    public function toggleAdMapping(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/ad-sync');

        $mappingId = (int) ($_POST['mapping_id'] ?? 0);
        $enabled   = ($_POST['enabled'] ?? '0') === '1';

        if ($mappingId <= 0) {
            \App\Http\Flash::set('error', 'Invalid mapping ID.');
            header("Location: /admin/ad-sync");
            exit;
        }

        $pdo         = $this->getPdo();
        $mappingRepo = new AdGroupMappingRepository($pdo);
        $mapping     = $mappingRepo->findById($mappingId);

        if (!$mapping) {
            \App\Http\Flash::set('error', 'Mapping not found.');
            header("Location: /admin/ad-sync");
            exit;
        }

        try {
            $mappingRepo->toggleEnabled($mappingId, $enabled);

            $this->logAction('ad_mapping_toggled', [
                'mapping_id'   => $mappingId,
                'ad_group_dn'  => $mapping['ad_group_dn'],
                'portal_role'  => $mapping['portal_role'],
                'enabled'      => $enabled,
            ]);

            \App\Http\Flash::set('success', 'Mapping ' . ($enabled ? 'enabled' : 'disabled') . '.');
        } catch (\Throwable $e) {
            \App\Http\Flash::set('error', 'Failed to update mapping: ' . $e->getMessage());
        }

        header("Location: /admin/ad-sync");
        exit;
    }

    public function deleteAdMapping(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/ad-sync');

        $mappingId = (int) ($_POST['mapping_id'] ?? 0);
        if ($mappingId <= 0) {
            \App\Http\Flash::set('error', 'Invalid mapping ID.');
            header("Location: /admin/ad-sync");
            exit;
        }

        $pdo         = $this->getPdo();
        $mappingRepo = new AdGroupMappingRepository($pdo);
        $mapping     = $mappingRepo->findById($mappingId);

        if (!$mapping) {
            \App\Http\Flash::set('error', 'Mapping not found.');
            header("Location: /admin/ad-sync");
            exit;
        }

        try {
            $mappingRepo->delete($mappingId);

            $this->logAction('ad_mapping_deleted', [
                'mapping_id'  => $mappingId,
                'ad_group_dn' => $mapping['ad_group_dn'],
                'portal_role' => $mapping['portal_role'],
            ]);

            \App\Http\Flash::set('success', 'Mapping deleted.');
        } catch (\Throwable $e) {
            \App\Http\Flash::set('error', 'Failed to delete mapping: ' . $e->getMessage());
        }

        header("Location: /admin/ad-sync");
        exit;
    }

    public function importFromConfig(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/ad-sync');

        $adCfg      = require __DIR__ . '/../../config/ad.php';
        $roleGroups = $adCfg['role_groups'] ?? [];

        if (empty($roleGroups)) {
            \App\Http\Flash::set('error', 'No role_groups found in config/ad.php.');
            header("Location: /admin/ad-sync");
            exit;
        }

        $pdo         = $this->getPdo();
        $mappingRepo = new AdGroupMappingRepository($pdo);
        $imported    = 0;

        foreach ($roleGroups as $role => $groupDn) {
            preg_match('/^CN=([^,]+)/i', $groupDn, $m);
            $groupName = $m[1] ?? $groupDn;

            try {
                $mappingRepo->create($groupDn, $groupName, $role, true);
                $imported++;
            } catch (\PDOException $e) {
                // Skip existing (UNIQUE constraint violation)
            }
        }

        if ($imported > 0) {
            $this->logAction('ad_sync_import_config', ['imported' => $imported]);
        }

        \App\Http\Flash::set('success', "{$imported} new mapping(s) imported from ad.php config.");
        header("Location: /admin/ad-sync");
        exit;
    }

    public function runAdSync(): Response
    {
        $this->requireAdmin();
        $this->checkCsrfToken('/admin/ad-sync');

        $pdo         = $this->getPdo();
        $mappingRepo = new AdGroupMappingRepository($pdo);
        $userRepo    = new PortalUserRepository($pdo);
        $adCfg       = require __DIR__ . '/../../config/ad.php';

        $sessionUser = Session::user();
        $triggeredBy = $sessionUser['username'] ?? 'unknown';

        $mappings = $mappingRepo->listEnabled();
        if (empty($mappings)) {
            \App\Http\Flash::set('error', 'No enabled AD group mappings to sync. Add mappings first.');
            header("Location: /admin/ad-sync");
            exit;
        }

        $created  = 0;
        $updated  = 0;
        $skipped  = 0;
        $errors   = [];
        $syncedAt = date('Y-m-d H:i:s');

        try {
            $ldap = ldap_connect($adCfg['ldap_url']);
            if (!$ldap) {
                throw new \RuntimeException('Cannot connect to LDAP server');
            }

            ldap_set_option($ldap, LDAP_OPT_PROTOCOL_VERSION, 3);
            ldap_set_option($ldap, LDAP_OPT_REFERRALS, 0);

            if (!empty($adCfg['starttls'])) {
                @ldap_start_tls($ldap);
            }

            if (!empty($adCfg['service_bind_dn'])) {
                if (!@ldap_bind($ldap, $adCfg['service_bind_dn'], $adCfg['service_bind_password'])) {
                    throw new \RuntimeException('Service account bind failed: ' . ldap_error($ldap));
                }
            }

            $baseDn = $adCfg['base_dn'];

            foreach ($mappings as $mapping) {
                $groupDn = $mapping['ad_group_dn'];
                $filter  = "(&(objectClass=user)(memberOf=" . $this->ldapEscape($groupDn) . "))";
                $attrs   = ['sAMAccountName', 'displayName', 'mail', 'cn'];

                $search = @ldap_search($ldap, $baseDn, $filter, $attrs);
                if (!$search) {
                    $errors[] = "Group \"{$mapping['ad_group_name']}\": " . ldap_error($ldap);
                    continue;
                }

                $entries = ldap_get_entries($ldap, $search);
                $count   = $entries['count'] ?? 0;

                for ($i = 0; $i < $count; $i++) {
                    $entry = $entries[$i];
                    $sam   = strtolower($entry['samaccountname'][0] ?? '');
                    if ($sam === '') {
                        $skipped++;
                        continue;
                    }

                    $displayName = $entry['displayname'][0] ?? ($entry['cn'][0] ?? $sam);
                    $existing    = $userRepo->findByUsername($sam);

                    if ($existing) {
                        $userRepo->upsertOnLogin($sam, $displayName, $syncedAt);
                        $updated++;
                    } else {
                        $userRepo->create($sam, $displayName, 'active', [], null);
                        $created++;
                    }
                }
            }

            $status = empty($errors) ? 'success' : 'partial';
            $mappingRepo->logSync($triggeredBy, $status, $created, $updated, $skipped,
                empty($errors) ? null : implode('; ', $errors),
                ['groups_synced' => count($mappings), 'errors' => $errors]
            );

            $this->logAction('ad_sync_run', [
                'triggered_by' => $triggeredBy,
                'status'       => $status,
                'created'      => $created,
                'updated'      => $updated,
                'errors'       => $errors,
            ]);

            $msg = "Sync complete — {$created} created, {$updated} updated, {$skipped} skipped.";
            if (!empty($errors)) {
                \App\Http\Flash::set('error', $msg . ' Errors: ' . implode('; ', $errors));
            } else {
                \App\Http\Flash::set('success', $msg);
            }
        } catch (\Throwable $e) {
            $mappingRepo->logSync($triggeredBy, 'failed', $created, $updated, $skipped, $e->getMessage(), []);
            \App\Http\Flash::set('error', 'Sync failed: ' . $e->getMessage());
        }

        header("Location: /admin/ad-sync");
        exit;
    }

    private function sanitizeRoles(array $roles): array
    {
        $valid = array_keys(self::AVAILABLE_ROLES);
        return array_values(array_unique(array_filter($roles, fn($r) => in_array($r, $valid, true))));
    }

    private function ldapEscape(string $str): string
    {
        return str_replace(
            ['\\', '*', '(', ')', "\0"],
            ['\\5c', '\\2a', '\\28', '\\29', '\\00'],
            $str
        );
    }
}

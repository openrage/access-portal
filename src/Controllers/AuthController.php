<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Response;
use App\Security\Session;
use App\Security\AdAuth;
use App\Views\View;
use App\Repositories\PortalUserRepository;
use App\Repositories\AdGroupMappingRepository;

class AuthController extends BaseController
{
    public function showLogin(): Response
    {
        // Optional: Show error message if redirected back
        $error = $_GET['error'] ?? '';

        return $this->render('auth/login', [
            'error' => $error
        ]);
    }

    public function login(): Response
    {
        $adCfg = require __DIR__ . '/../../config/ad.php';

        $this->checkCsrfToken('/login?error=Invalid session token');

        $username = trim($_POST["username"] ?? "");
        $password = $_POST["password"] ?? "";

        if ($username === "" || $password === "") {
            header("Location: /login?error=Username and password are required");
            exit;
        }

        $user = AdAuth::authenticate($username, $password, $adCfg);

        if (!$user) {
            header("Location: /login?error=Invalid username or password");
            exit;
        }

        $pdo            = $this->getPdo();
        $portalUserRepo = new PortalUserRepository($pdo);
        $mappingRepo    = new AdGroupMappingRepository($pdo);

        // Block inactive accounts before anything else
        $portalUser = $portalUserRepo->findByUsername($user['username']);
        if ($portalUser && $portalUser['status'] === 'inactive') {
            header("Location: /login?error=Your account has been disabled — contact an administrator");
            exit;
        }

        // Resolve roles: DB mappings take precedence over ad.php config when mappings exist
        $adGroups   = $user['groups'] ?? [];
        $dbMappings = $mappingRepo->listEnabled();

        if (!empty($dbMappings)) {
            $adRoles = [];
            foreach ($dbMappings as $mapping) {
                if (in_array(strtolower($mapping['ad_group_dn']), array_map('strtolower', $adGroups), true)) {
                    $adRoles[] = $mapping['portal_role'];
                }
            }
            $adRoles = array_values(array_unique($adRoles));
        } else {
            // Fall back to ad.php role_groups (existing behaviour)
            $adRoles = $user['roles'] ?? [];
        }

        // Merge any manually-assigned portal roles
        $manualRoles = $portalUser['manual_roles'] ?? [];
        $finalRoles  = array_values(array_unique(array_merge($adRoles, $manualRoles)));

        if (empty($finalRoles)) {
            header("Location: /login?error=Authenticated but no portal role assigned");
            exit;
        }

        $user['roles'] = $finalRoles;

        // Upsert portal_users record (preserves manual_roles and status)
        $displayName = $user['displayname'] ?? $username;
        $portalUserRepo->upsertOnLogin($username, $displayName, date('Y-m-d H:i:s'), $adRoles);

        Session::login($user);
        header("Location: /");
        exit;
    }

    public function logout(): Response
    {
        Session::logout();
        header("Location: /login");
        exit;
    }
}

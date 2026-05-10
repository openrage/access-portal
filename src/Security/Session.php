<?php

declare(strict_types=1);

namespace App\Security;

final class Session
{
    public static function start(array $cfg): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_name($cfg["name"] ?? "PHPSESSID");

// Cookie params - Production hardened
// Dev override: Use separate session name on port 8080 to avoid conflict with production
$isDev = ($_SERVER['APP_ENV'] ?? '') === 'development' || 
         (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 8080);

$sessionName = $isDev ? 'KCCPORTALSESSID_DEV' : 'KCCPORTALSESSID';

session_name($sessionName);

session_set_cookie_params([
    "lifetime" => 0,
    "path" => "/",
    "domain" => "",
    "secure" => !$isDev,                    // false only on dev
    "httponly" => (bool)($cfg["cookie_httponly"] ?? true),
    "samesite" => $cfg["cookie_samesite"] ?? "Lax",
]);

        session_start();
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION["user"] = $user;
    }

    public static function logout(): void
    {
        // Clear session data
        $_SESSION = [];

        // If we want to fully invalidate the cookie, do it safely
        if (session_status() === PHP_SESSION_ACTIVE) {
            // Best-effort cookie cleanup
            $params = session_get_cookie_params();
            setcookie(session_name(), "", [
                "expires" => time() - 3600,
                "path" => $params["path"] ?? "/",
                "domain" => $params["domain"] ?? "",
                "secure" => $params["secure"] ?? true,
                "httponly" => $params["httponly"] ?? true,
                "samesite" => $params["samesite"] ?? "Lax",
            ]);

            session_destroy();
        }
    }

    public static function user(): ?array
    {
        return $_SESSION["user"] ?? null;
    }

    public static function csrfToken(): string
    {
        if (!isset($_SESSION["csrf_token"]) || !is_string($_SESSION["csrf_token"]) || strlen($_SESSION["csrf_token"]) !== 64) {
            $_SESSION["csrf_token"] = bin2hex(\random_bytes(32));
        }
        return $_SESSION["csrf_token"];
    }

    public static function validateCsrfToken(?string $token): bool
    {
        $stored = $_SESSION["csrf_token"] ?? "";
        if (!is_string($stored) || $stored === "" || !is_string($token)) {
            return false;
        }
        if (hash_equals($stored, $token)) {
            // Regenerate token after successful validation
            $_SESSION["csrf_token"] = bin2hex(\random_bytes(32));
            return true;
        }
        return false;
    }

    public static function requireCsrfToken(?string $token): void
    {
        if (!self::validateCsrfToken($token)) {
            throw new \RuntimeException("Invalid CSRF token");
        }
    }

    /**
     * Returns true if the current user has the given role.
     * Admin override: if user has role "admin", this always returns true.
     */
    public static function hasRole(string $role): bool
    {
        $u = self::user();
        $roles = $u["roles"] ?? [];

        if (!is_array($roles)) {
            return false;
        }

        // Admin implies everything
        if (in_array("admin", $roles, true)) {
            return true;
        }

        return in_array($role, $roles, true);
    }

    /**
     * Require a role or return 403.
     * Admin override applies via hasRole().
     */
    public static function requireRole(string $role): void
    {
        if (!self::hasRole($role)) {
            http_response_code(403);
            header("Content-Type: text/plain; charset=utf-8");
            echo "403 Forbidden\n";
            exit;
        }
    }
}

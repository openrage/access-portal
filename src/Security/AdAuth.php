<?php

declare(strict_types=1);

namespace App\Security;

final class AdAuth
{
    public static function authenticate(string $username, string $password, array $cfg): ?array
    {
        $username = trim($username);
        if ($username === "" || $password === "") {
            return null;
        }

        // Clean username
        if (str_contains($username, "\\")) {
            $parts = explode("\\", $username);
            $username = end($parts);
        }
        if (str_contains($username, "@")) {
            $parts = explode("@", $username);
            $username = $parts[0];
        }

        $ldap = ldap_connect($cfg["ldap_url"]);
        if (!$ldap) return null;

        ldap_set_option($ldap, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($ldap, LDAP_OPT_REFERRALS, 0);

        if (!empty($cfg["starttls"])) {
            if (!@ldap_start_tls($ldap)) {
                error_log("AD StartTLS failed: " . ldap_errno($ldap) . " " . ldap_error($ldap));
                return null;
            }
        }

        $upn = $username . "@" . $cfg["upn_suffix"];
        if (!@ldap_bind($ldap, $upn, $password)) {
            return null;
        }

        // Get user details including display name
        $baseDn = $cfg["base_dn"];
        $filter = "(&(objectClass=user)(sAMAccountName=" . self::escape($username) . "))";

        // Request more attributes
        $attrs = ["memberOf", "displayname", "name", "givenname", "sn", "cn"];

        $search = @ldap_search($ldap, $baseDn, $filter, $attrs);
        if (!$search) {
            // Fallback without extra attributes
            $groups = self::getMemberOf($ldap, $username, $cfg);
        } else {
            $entries = ldap_get_entries($ldap, $search);
            if (($entries["count"] ?? 0) > 0) {
                $entry = $entries[0];

                $groups = self::getMemberOf($ldap, $username, $cfg);

                return [
                    "username"     => $username,
                    "upn"          => $upn,
                    "displayname"  => $entry["displayname"][0] ??
                        $entry["name"][0] ??
                        $entry["givenname"][0] . " " . ($entry["sn"][0] ?? "") ??
                        $username,
                    "roles"        => self::getRolesFromGroups($groups, $cfg),
                    "groups"       => $groups,
                ];
            }
        }

        return null;
    }

    private static function getRolesFromGroups(array $groups, array $cfg): array
    {
        $roles = [];
        foreach (($cfg["role_groups"] ?? []) as $role => $groupDn) {
            if (in_array(strtolower($groupDn), array_map("strtolower", $groups), true)) {
                $roles[] = $role;
            }
        }
        return $roles;
    }

    private static function getMemberOf($ldap, string $username, array $cfg): array
    {
        // If service account configured, bind with it to query reliably
        if (!empty($cfg["service_bind_dn"]) && !empty($cfg["service_bind_password"])) {
            @ldap_bind($ldap, $cfg["service_bind_dn"], $cfg["service_bind_password"]);
        }

        $baseDn = $cfg["base_dn"];
        $filter = "(&(objectClass=user)(sAMAccountName=" . self::escape($username) . "))";
        $attrs = ["memberOf"];

        $search = @ldap_search($ldap, $baseDn, $filter, $attrs);
        if (!$search) return [];

        $entries = ldap_get_entries($ldap, $search);
        if (($entries["count"] ?? 0) < 1) return [];

        $memberOf = $entries[0]["memberof"] ?? [];
        $out = [];
        for ($i = 0; $i < ($memberOf["count"] ?? 0); $i++) {
            $out[] = $memberOf[$i];
        }
        return $out;
    }

    private static function escape(string $v): string
    {
        return str_replace(
            ["\\", "*", "(", ")", "\0"],
            ["\\5c", "\\2a", "\\28", "\\29", "\\00"],
            $v
        );
    }
}

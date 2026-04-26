<?php

declare(strict_types=1);

namespace App\Connectors\ActiveDirectory;

use App\Connectors\ConnectorInterface;
use App\Repositories\ConnectorImportRepository;
use App\Repositories\ConnectorGroupSystemRepository;
use PDO;

class ActiveDirectoryConnector implements ConnectorInterface
{
    private PDO $pdo;
    private array $config;
    private ConnectorImportRepository $importRepo;

    public function __construct(PDO $pdo, array $config = [])
    {
        $this->pdo = $pdo;
        $this->config = array_merge(self::getDefaultConfig(), $config);
        $this->importRepo = new ConnectorImportRepository($pdo);

        // Removed mappingRepo - we now use $this->config['systems']
    }

    public static function getKey(): string
    {
        return 'active_directory';
    }

    public static function getName(): string
    {
        return 'Active Directory';
    }

    public static function getDescription(): string
    {
        return 'Stages Active Directory user discoveries into an import ledger so master records remain HR-managed.';
    }

    public static function getDefaultConfig(): array
    {
        $config = require __DIR__ . '/config.php';
        return $config['default'] ?? [];
    }

    public static function getConfigSchema(): array
    {
        $config = require __DIR__ . '/config.php';
        return $config['schema'] ?? [];
    }

    public function getConfig(): array
    {
        return $this->config;
    }

    public function setConfig(array $config): void
    {
        $this->config = array_merge(self::getDefaultConfig(), $config);
    }

    public function run(array $options = []): array
    {
        error_log("=== AD CONNECTOR DEBUG: Starting Active Directory connector run ===");

        $this->validateConfig();

        // Check if test mode is enabled
        if (!empty($this->config['test_mode'])) {
            error_log("AD CONNECTOR DEBUG: Running in TEST MODE - using mock data");
            return $this->runTestMode();
        }

        try {
            $ldapUsers = $this->queryLdapUsers();
            $totalFound = count($ldapUsers);

            error_log("AD CONNECTOR DEBUG: Found {$totalFound} users in LDAP");

            if ($totalFound > 0) {
                error_log("AD CONNECTOR DEBUG: Sample user data (first " . min(3, $totalFound) . " users):");
                for ($i = 0; $i < min(3, $totalFound); $i++) {
                    $user = $ldapUsers[$i];
                    error_log("AD CONNECTOR DEBUG: User {$i}: dn={$user['dn']}, samaccountname={$user['samaccountname']}, givenname={$user['givenname']}, sn={$user['sn']}, mail={$user['mail']}, employeeid={$user['employeeid']}");
                }
            }

            $imported = 0;

            foreach ($ldapUsers as $index => $user) {
                error_log("AD CONNECTOR DEBUG: Processing user {$index}: dn={$user['dn']}");

                // Map LDAP attributes
                $externalId = $user['samaccountname'] ?? $user['dn'];
                $badgeNumber = $user['employeeid'] ?? $user['employeenumber'] ?? null;
                $firstName = $user['givenname'] ?? '';
                $lastName = $user['sn'] ?? '';
                $fullName = trim($firstName . ' ' . $lastName);
                $email = $user['mail'] ?? '';
                $proxCard = $user['physicaldeliveryofficename'] ?? null;

                // === SINGLE SYSTEM FROM CONNECTOR CONFIG ===
                $systemName = trim((string)($this->config['system'] ?? ''));
                $systemNames = $systemName ? [$systemName] : [];

                error_log("AD CONNECTOR DEBUG: Using system from config: " . json_encode($systemNames));

                // Prepare raw data for reconciliation
                $rawData = [
                    'dn' => $user['dn'],
                    'samaccountname' => $user['samaccountname'] ?? '',
                    'givenname' => $firstName,
                    'sn' => $lastName,
                    'mail' => $email,
                    'employeeid' => $badgeNumber,
                    'physicaldeliveryofficename' => $proxCard,
                    'groups' => [],                    // legacy, no longer needed
                    'systems' => $systemNames,         // ← This should now contain "AD"
                    'ldap_attributes' => $user,
                ];

                try {
                    $this->importRepo->upsertImportRecord(
                        self::getKey(),
                        $externalId,
                        $rawData,
                        $badgeNumber,
                        $fullName !== '' ? $fullName : null
                    );
                    $imported++;
                } catch (\Throwable $e) {
                    error_log("AD CONNECTOR DEBUG: ERROR upserting user {$externalId}: " . $e->getMessage());
                }
            }

            error_log("AD CONNECTOR DEBUG: Run complete. Imported: {$imported}, Total found in LDAP: {$totalFound}");

            return [
                'success' => true,
                'imported' => $imported,
                'ldap_users_found' => $totalFound,
                'message' => sprintf('%d users imported from LDAP into connector staging.', $imported),
            ];
        } catch (\Throwable $e) {
            error_log("AD CONNECTOR DEBUG: LDAP query failed: " . $e->getMessage());
            return [
                'success' => false,
                'imported' => 0,
                'ldap_users_found' => 0,
                'message' => 'LDAP query failed: ' . $e->getMessage(),
            ];
        }
    }

    public function testConnection(): array
    {
        try {
            $this->validateConfig();

            $ldap = ldap_connect($this->config['ldap_host']);
            if (!$ldap) {
                return ['success' => false, 'message' => 'Could not connect to LDAP host: ' . $this->config['ldap_host']];
            }

            ldap_set_option($ldap, LDAP_OPT_PROTOCOL_VERSION, 3);
            ldap_set_option($ldap, LDAP_OPT_REFERRALS, 0);

            $bound = @ldap_bind($ldap, $this->config['bind_dn'], $this->config['bind_password']);
            ldap_close($ldap);

            return $bound
                ? ['success' => true,  'message' => 'LDAP bind successful.']
                : ['success' => false, 'message' => 'LDAP bind failed: ' . ldap_error($ldap)];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Connection failed: ' . $e->getMessage()];
        }
    }

    private function validateConfig(): void
    {
        error_log("AD CONNECTOR DEBUG: Validating configuration");
        error_log("AD CONNECTOR DEBUG: Current config: " . json_encode($this->config));

        $required = ['ldap_host', 'base_dn', 'bind_dn'];
        $missing = [];

        foreach ($required as $field) {
            if (trim((string)$this->config[$field]) === '') {
                $missing[] = $field;
            }
        }

        if (!empty($missing)) {
            error_log("AD CONNECTOR DEBUG: Missing required config fields: " . implode(', ', $missing));
            throw new \RuntimeException('Missing Active Directory connector configuration: ' . implode(', ', $missing));
        }

        error_log("AD CONNECTOR DEBUG: Configuration validation passed");
    }

    private function queryLdapUsers(): array
    {
        error_log("AD CONNECTOR DEBUG: Connecting to LDAP server: {$this->config['ldap_host']}");

        // Connect to LDAP
        $ldapConn = ldap_connect($this->config['ldap_host']);
        if (!$ldapConn) {
            throw new \RuntimeException("Could not connect to LDAP server: {$this->config['ldap_host']}");
        }

        // Set LDAP options
        ldap_set_option($ldapConn, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($ldapConn, LDAP_OPT_REFERRALS, 0);

        error_log("AD CONNECTOR DEBUG: Binding to LDAP with DN: {$this->config['bind_dn']}");

        // Bind to LDAP - try different formats if needed
        $bindResult = false;
        $bindErrors = [];

        // Try the configured bind_dn first
        $bindAttempts = [
            $this->config['bind_dn'], // As configured
            $this->extractDomainFromBaseDn() . '\\' . $this->config['bind_dn'], // DOMAIN\username format
        ];

        foreach ($bindAttempts as $bindDn) {
            error_log("AD CONNECTOR DEBUG: Attempting LDAP bind with: {$bindDn}");
            $bindResult = @ldap_bind($ldapConn, $bindDn, $this->config['bind_password']);
            if ($bindResult) {
                error_log("AD CONNECTOR DEBUG: LDAP bind successful with: {$bindDn}");
                break;
            } else {
                $error = ldap_error($ldapConn);
                $bindErrors[] = "Bind with '{$bindDn}': {$error}";
                error_log("AD CONNECTOR DEBUG: LDAP bind failed with '{$bindDn}': {$error}");
            }
        }

        if (!$bindResult) {
            ldap_close($ldapConn);
            $allErrors = implode('; ', $bindErrors);
            throw new \RuntimeException("LDAP bind failed for all attempts: {$allErrors}");
        }

        // Search for user objects
        $searchFilter = '(&(objectClass=user)(!(objectClass=computer)))'; // Find users, exclude computers
        $searchAttributes = [
            'dn',
            'samaccountname',
            'givenname',
            'sn',
            'mail',
            'employeeid',
            'employeenumber',
            'physicaldeliveryofficename',
            'department',
            'title',
            'manager',
            'useraccountcontrol'
        ];

        error_log("AD CONNECTOR DEBUG: Searching LDAP with filter: {$searchFilter}");
        error_log("AD CONNECTOR DEBUG: Base DN: {$this->config['base_dn']}");

        $searchResult = ldap_search($ldapConn, $this->config['base_dn'], $searchFilter, $searchAttributes);
        if (!$searchResult) {
            $error = ldap_error($ldapConn);
            ldap_close($ldapConn);
            throw new \RuntimeException("LDAP search failed: $error");
        }

        // Get search results
        $entries = ldap_get_entries($ldapConn, $searchResult);
        if (!$entries) {
            ldap_close($ldapConn);
            throw new \RuntimeException("Failed to get LDAP search entries");
        }

        $userCount = $entries['count'];
        error_log("AD CONNECTOR DEBUG: LDAP search returned {$userCount} entries");

        // Process entries into user array
        $users = [];
        for ($i = 0; $i < $userCount; $i++) {
            $entry = $entries[$i];

            // Skip disabled accounts (userAccountControl bit 2 = disabled)
            $uac = $entry['useraccountcontrol'][0] ?? 0;
            if ($uac & 2) {
                error_log("AD CONNECTOR DEBUG: Skipping disabled account: {$entry['dn']}");
                continue;
            }

            $user = [
                'dn' => $entry['dn'],
                'samaccountname' => $entry['samaccountname'][0] ?? '',
                'givenname' => $entry['givenname'][0] ?? '',
                'sn' => $entry['sn'][0] ?? '',
                'mail' => $entry['mail'][0] ?? '',
                'employeeid' => $entry['employeeid'][0] ?? '',
                'employeenumber' => $entry['employeenumber'][0] ?? '',
                'physicaldeliveryofficename' => $entry['physicaldeliveryofficename'][0] ?? '',
                'department' => $entry['department'][0] ?? '',
                'title' => $entry['title'][0] ?? '',
            ];

            $users[] = $user;
        }

        ldap_close($ldapConn);
        error_log("AD CONNECTOR DEBUG: LDAP connection closed. Returning " . count($users) . " active users");

        return $users;
    }

    private function extractDomainFromBaseDn(): string
    {
        // Extract domain from base DN like "DC=ad,DC=kansascrossingcasino,DC=com"
        $parts = explode(',', $this->config['base_dn']);
        $domainParts = [];

        foreach ($parts as $part) {
            $part = trim($part);
            if (str_starts_with($part, 'DC=')) {
                $domainParts[] = substr($part, 3);
            }
        }

        return strtoupper(implode('.', $domainParts));
    }

    private function runTestMode(): array
    {
        error_log("AD CONNECTOR DEBUG: Generating mock LDAP user data for testing");

        // Generate some mock users for testing
        /*$mockUsers = [
            [
                'dn' => 'CN=John Doe,OU=KCC - Accounts,DC=ad,DC=kansascrossingcasino,DC=com',
                'samaccountname' => 'jdoe',
                'givenname' => 'John',
                'sn' => 'Doe',
                'mail' => 'john.doe@kansascrossingcasino.com',
                'employeeid' => '12345',
                'physicaldeliveryofficename' => 'ABC123',
            ],
            [
                'dn' => 'CN=Jane Smith,OU=KCC - Accounts,DC=ad,DC=kansascrossingcasino,DC=com',
                'samaccountname' => 'jsmith',
                'givenname' => 'Jane',
                'sn' => 'Smith',
                'mail' => 'jane.smith@kansascrossingcasino.com',
                'employeeid' => '67890',
                'physicaldeliveryofficename' => 'DEF456',
            ],
            [
                'dn' => 'CN=Bob Johnson,OU=KCC - Accounts,DC=ad,DC=kansascrossingcasino,DC=com',
                'samaccountname' => 'bjohnson',
                'givenname' => 'Bob',
                'sn' => 'Johnson',
                'mail' => 'bob.johnson@kansascrossingcasino.com',
                'employeeid' => '11111',
                'physicaldeliveryofficename' => 'GHI789',
            ],
        ];*/

        $imported = 0;

        foreach ($mockUsers as $index => $user) {
            error_log("AD CONNECTOR DEBUG: Processing mock user {$index}: dn={$user['dn']}");

            // Map LDAP attributes to our schema
            // Map basic fields
            $externalId = $user['samaccountname'] ?? $user['dn'];
            $badgeNumber = $user['employeeid'] ?? $user['employeenumber'] ?? null;
            $firstName = $user['givenname'] ?? '';
            $lastName = $user['sn'] ?? '';
            $fullName = trim($firstName . ' ' . $lastName);
            $email = $user['mail'] ?? '';
            $proxCard = $user['physicaldeliveryofficename'] ?? null;

            // === SINGLE SYSTEM FROM CONNECTOR CONFIG ===
            $systemName = trim((string)($this->config['system'] ?? ''));
            $systemNames = $systemName ? [$systemName] : [];

            // Prepare raw data
            $rawData = [
                'dn' => $user['dn'],
                'samaccountname' => $user['samaccountname'] ?? '',
                'givenname' => $firstName,
                'sn' => $lastName,
                'mail' => $email,
                'employeeid' => $badgeNumber,
                'physicaldeliveryofficename' => $proxCard,
                'groups' => [],
                'systems' => $systemNames,          // ← Should now be ["AD"]
                'ldap_attributes' => $user,
            ];

            try {
                $this->importRepo->upsertImportRecord(
                    self::getKey(),
                    $externalId,
                    $rawData,
                    $badgeNumber,
                    $fullName !== '' ? $fullName : null
                );
                $imported++;
            } catch (\Throwable $e) {
                error_log("AD CONNECTOR ERROR upserting {$externalId}: " . $e->getMessage());
            }
        }

        error_log("AD CONNECTOR DEBUG: Test mode complete. Imported: {$imported} mock users");

        return [
            'success' => true,
            'imported' => $imported,
            'ldap_users_found' => $imported,
            'message' => sprintf('%d mock users imported in test mode.', $imported),
        ];
    }

    private function getSystemNames(array $systemIds): array
    {
        if (empty($systemIds)) {
            return [];
        }

        $placeholders = str_repeat('?,', count($systemIds) - 1) . '?';
        $stmt = $this->pdo->prepare("SELECT system_name FROM systems WHERE system_id IN ($placeholders)");
        $stmt->execute($systemIds);
        return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'system_name');
    }
}

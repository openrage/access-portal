<?php

declare(strict_types=1);

namespace App\Connectors\SDS;

use App\Connectors\ConnectorInterface;
use App\Repositories\ConnectorImportRepository;
use PDO;

class SDSConnector implements ConnectorInterface
{
    private PDO $pdo;
    private array $config;
    private ConnectorImportRepository $importRepo;

    public function __construct(PDO $pdo, array $config = [])
    {
        $this->pdo = $pdo;
        $this->config = array_merge(self::getDefaultConfig(), $config);
        $this->importRepo = new ConnectorImportRepository($pdo);
    }

    public static function getKey(): string
    {
        return 'sds';
    }

    public static function getName(): string
    {
        return 'SDS';
    }

    public static function getDescription(): string
    {
        return 'Stages SDS user records into the import ledger using badge number suffix matching.';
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
        error_log('=== SDS CONNECTOR: Starting run ===');
        $this->validateConfig();

        try {
            $externalPdo = $this->createExternalConnection();
            $users       = $this->fetchUsers($externalPdo);
            $totalFound  = count($users);

            error_log("SDS CONNECTOR: Found {$totalFound} active users in source DB");

            $imported = 0;
            $skipped  = 0;

            $matchDigits = (int) ($this->config['badge_match_digits'] ?? 4);

            foreach ($users as $user) {
                $login     = $user['login'];
                $firstName = $user['firstname'];
                $lastName  = $user['lastname'];
                $fullName  = trim($firstName . ' ' . $lastName);

                $badgeSuffix4 = $this->extractBadgeSuffix($login, 4);
                $badgeSuffix5 = $this->extractBadgeSuffix($login, 5);

                // Use the configured suffix length as badge_number so the
                // reconciliation engine's exact findByBadge() lookup matches
                // the 4- or 5-digit badge stored in the HR people table.
                $badgeForMatch = $this->extractBadgeSuffix($login, $matchDigits) ?? $login;

                $systemName = trim((string) ($this->config['system'] ?? ''));

                $rawData = [
                    'login'          => $login,
                    'firstname'      => $firstName,
                    'lastname'       => $lastName,
                    'systems'        => $systemName ? [$systemName] : [],
                    'badge_suffix_4' => $badgeSuffix4,
                    'badge_suffix_5' => $badgeSuffix5,
                ];

                try {
                    $this->importRepo->upsertImportRecord(
                        self::getKey(),
                        $login,
                        $rawData,
                        $badgeForMatch,
                        $fullName !== '' ? $fullName : null
                    );
                    $imported++;
                } catch (\Throwable $e) {
                    error_log("SDS CONNECTOR: ERROR upserting {$login}: " . $e->getMessage());
                    $skipped++;
                }
            }

            error_log("SDS CONNECTOR: Run complete. Imported: {$imported}, Skipped: {$skipped}");

            return [
                'success'     => true,
                'imported'    => $imported,
                'skipped'     => $skipped,
                'total_found' => $totalFound,
                'message'     => sprintf('%d users imported from SDS into connector staging.', $imported),
            ];
        } catch (\Throwable $e) {
            error_log('SDS CONNECTOR: Run failed: ' . $e->getMessage());

            return [
                'success'     => false,
                'imported'    => 0,
                'total_found' => 0,
                'message'     => 'SDS connector failed: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Verifies that the configured DSN is reachable. Safe to call from the admin UI.
     */
    public function testConnection(): array
    {
        try {
            $this->validateConfig();
            $externalPdo = $this->createExternalConnection();
            $externalPdo->query('SELECT 1');

            return ['success' => true, 'message' => 'Connection successful.'];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Connection failed: ' . $e->getMessage()];
        }
    }

    private function validateConfig(): void
    {
        if (trim((string) ($this->config['dsn'] ?? '')) === '') {
            throw new \RuntimeException('Missing SDS connector configuration: dsn');
        }

        if (trim((string) ($this->config['sql_query'] ?? '')) === '') {
            throw new \RuntimeException('SDS connector requires a sql_query to be configured.');
        }
    }

    private function createExternalConnection(): PDO
    {
        $username = $this->config['db_username'] ?: null;
        $password = $this->config['db_password'] ?: null;

        return new PDO(
            $this->config['dsn'],
            $username,
            $password,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT            => 10,
            ]
        );
    }

    private function fetchUsers(PDO $externalPdo): array
    {
        $query = trim($this->config['sql_query']);
        error_log("SDS CONNECTOR: Executing query: {$query}");

        $stmt = $externalPdo->query($query);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Normalize column names to lowercase so the query can use any casing.
        $users = [];
        foreach ($rows as $row) {
            $r = array_change_key_case($row, CASE_LOWER);

            $login = trim((string) ($r['login'] ?? ''));
            if ($login === '') {
                continue; // skip rows with no login
            }

            $users[] = [
                'login'     => $login,
                'firstname' => trim((string) ($r['firstname'] ?? '')),
                'lastname'  => trim((string) ($r['lastname'] ?? '')),
            ];
        }

        return $users;
    }

    /**
     * Strips non-numeric characters then returns the last $digits of the result.
     * Returns null when the login contains fewer numeric characters than requested.
     *
     * Example: login "EMP00456789", digits 4 → "6789"
     *          login "EMP00456789", digits 5 → "56789"
     */
    private function extractBadgeSuffix(string $login, int $digits): ?string
    {
        $numericOnly = preg_replace('/\D/', '', $login);
        if (strlen($numericOnly) < $digits) {
            return null;
        }

        return substr($numericOnly, -$digits);
    }
}

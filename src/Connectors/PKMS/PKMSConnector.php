<?php

declare(strict_types=1);

namespace App\Connectors\PKMS;

use App\Connectors\ConnectorInterface;
use App\Repositories\ConnectorImportRepository;
use PDO;

class PKMSConnector implements ConnectorInterface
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
        return 'pkms';
    }

    public static function getName(): string
    {
        return 'PKMS';
    }

    public static function getDescription(): string
    {
        return 'Stages PKMS user records into the import ledger using username (first initial + lastname) matching.';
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
    error_log('=== PKMS CONNECTOR: Starting run ===');
    $this->validateConfig();

    try {
        $externalPdo = $this->createExternalConnection();
        $users       = $this->fetchUsers($externalPdo);
        $totalFound  = count($users);

        error_log("PKMS CONNECTOR: Found {$totalFound} rows from database");

        $imported = 0;
        $skipped  = 0;

        foreach ($users as $user) {
            $login     = $user['login'];
            $firstName = $user['firstname'];
            $lastName  = $user['lastname'];
            $fullName  = trim($firstName . ' ' . $lastName);

            if (empty($login)) {
                $skipped++;
                continue;
            }

            $systemName = trim((string) ($this->config['system'] ?? ''));

            $rawData = [
                'login'          => $login,
                'firstname'      => $firstName,
                'lastname'       => $lastName,
                'systems'        => $systemName ? [$systemName] : [],
                'badge_suffix_4' => null,
                'badge_suffix_5' => null,
            ];

            $badgeForMatch = $login;

            try {
                $this->importRepo->upsertImportRecord(
                    self::getKey(),
                    $login,
                    $rawData,
                    $badgeForMatch,
                    $fullName !== '' ? $fullName : null
                );
                $imported++;
                error_log("PKMS: Imported {$login}");
            } catch (\Throwable $e) {
                $skipped++;
                error_log("PKMS: Skipped {$login} - " . $e->getMessage());
            }
        }

        error_log("PKMS CONNECTOR: Run complete. Imported: {$imported}, Skipped: {$skipped}, Total found: {$totalFound}");

        return [
            'success'     => true,
            'imported'    => $imported,
            'skipped'     => $skipped,
            'total_found' => $totalFound,
            'message'     => sprintf('%d users imported from PKMS into connector staging.', $imported),
        ];
    } catch (\Throwable $e) {
        error_log('PKMS CONNECTOR: Run failed: ' . $e->getMessage());
        return [
            'success'     => false,
            'imported'    => 0,
            'total_found' => 0,
            'message'     => 'PKMS connector failed: ' . $e->getMessage(),
        ];
    }
}
    public function testConnection(): array
    {
        if (empty(trim($this->config['dsn'] ?? ''))) {
            return ['success' => false, 'message' => 'DSN is not configured.'];
        }

        try {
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
            throw new \RuntimeException('Missing PKMS connector configuration: dsn');
        }

        if (trim((string) ($this->config['sql_query'] ?? '')) === '') {
            throw new \RuntimeException('PKMS connector requires a sql_query to be configured.');
        }
    }

    private function createExternalConnection(): PDO
    {
        if (empty(trim($this->config['dsn'] ?? ''))) {
            throw new \RuntimeException('PKMS connector: DSN is not configured.');
        }

        $username = $this->config['db_username'] ?: null;
        $password = $this->config['db_password'] ?: null;

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT            => 10,
            PDO::ATTR_PERSISTENT         => false,
        ];

        return new PDO(
            $this->config['dsn'],
            $username,
            $password,
            $options
        );
    }

    private function fetchUsers(PDO $externalPdo): array
    {
        $query = trim($this->config['sql_query'] ?? '');
        if (empty($query)) {
            error_log("PKMS CONNECTOR: No SQL query configured");
            return [];
        }

        error_log("PKMS CONNECTOR: Executing query: {$query}");

        try {
            $stmt = $externalPdo->query($query);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $users = [];
            foreach ($rows as $row) {
                $r = array_change_key_case($row, CASE_LOWER);

                $login = trim((string) ($r['login'] ?? ''));
                if ($login === '') {
                    continue;
                }

                $users[] = [
                    'login'     => $login,
                    'firstname' => trim((string) ($r['firstname'] ?? '')),
                    'lastname'  => trim((string) ($r['lastname'] ?? '')),
                ];
            }

            return $users;
        } catch (\Throwable $e) {
            error_log("PKMS CONNECTOR: Query failed: " . $e->getMessage());
            return [];
        }
    }
}
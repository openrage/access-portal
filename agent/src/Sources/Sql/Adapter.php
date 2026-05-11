<?php

declare(strict_types=1);

namespace Agent\Sources\Sql;

use Agent\Sources\HealthStatus;
use Agent\Sources\RawRecord;
use Agent\Sources\SourceAdapterInterface;
use Agent\Sources\SourceCapabilities;
use Agent\Sources\SourceConfig;
use Agent\Vault\CredentialResolverInterface;
use DateTimeImmutable;
use Generator;
use PDO;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class Adapter implements SourceAdapterInterface
{
    public function __construct(
        private readonly CredentialResolverInterface $credentialResolver,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function discover(): SourceCapabilities
    {
        return new SourceCapabilities(
            sourceType: 'sql',
            supportedAttributes: [],
            supportsIncremental: true,
            supportsPaging: false,
            metadata: ['transport' => 'pdo', 'mode' => 'read-only'],
        );
    }

    public function extract(SourceConfig $config): iterable
    {
        $params = $config->connectionParams;
        $dsn = (string) ($params['dsn'] ?? '');
        $query = trim((string) ($params['query'] ?? ''));
        $externalIdColumn = (string) ($params['external_id_column'] ?? 'id');

        if ($dsn === '' || $query === '') {
            throw new RuntimeException('SQL adapter requires dsn and query in connection_params.');
        }

        $this->assertSelectOnly($query);
        $this->assertReadOnlyDsn($dsn);

        $credential = $this->credentialResolver->resolve($config->credentialRef);

        $pdo = new PDO($dsn, $credential->username, $credential->secret, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        $this->applyReadOnlySession($pdo, $dsn);

        return $this->stream($pdo, $query, $externalIdColumn, $config->fieldAllowlist);
    }

    public function healthCheck(): HealthStatus
    {
        return new HealthStatus(
            state: HealthStatus::OK,
            message: 'SQL adapter loaded; live DB connectivity is checked at extraction.',
            checkedAt: new DateTimeImmutable('now'),
        );
    }

    private function assertSelectOnly(string $query): void
    {
        $stripped = preg_replace('#/\*.*?\*/#s', '', $query) ?? $query;
        $stripped = preg_replace('/--[^\n]*\n/', '', $stripped) ?? $stripped;
        $stripped = ltrim($stripped, " \t\r\n;()");

        $first = strtolower(strtok($stripped, " \t\r\n("));

        if ($first !== 'select' && $first !== 'with') {
            throw new RuntimeException(
                'SQL adapter refused query: only SELECT/WITH statements are permitted (got: ' . $first . ').'
            );
        }

        $banned = ['insert', 'update', 'delete', 'merge', 'truncate', 'drop', 'alter', 'create', 'grant', 'revoke', 'call', 'exec', 'execute'];
        $lower = strtolower($stripped);

        foreach ($banned as $kw) {
            if (preg_match('/\b' . preg_quote($kw, '/') . '\b/', $lower) === 1) {
                throw new RuntimeException(
                    'SQL adapter refused query: banned keyword "' . $kw . '" detected.'
                );
            }
        }
    }

    private function assertReadOnlyDsn(string $dsn): void
    {
        $hasReadOnlyHint = (bool) preg_match('/(readonly|read[_-]?only|applicationintent=readonly)/i', $dsn);

        if (!$hasReadOnlyHint) {
            $this->logger->warning('sql_adapter.readonly_hint_missing', ['dsn_prefix' => substr($dsn, 0, 16)]);
        }
    }

    private function applyReadOnlySession(PDO $pdo, string $dsn): void
    {
        try {
            if (str_starts_with($dsn, 'pgsql:')) {
                $pdo->exec('SET TRANSACTION READ ONLY');
            } elseif (str_starts_with($dsn, 'mysql:')) {
                $pdo->exec('SET SESSION TRANSACTION READ ONLY');
            }
        } catch (\PDOException $e) {
            $this->logger->warning('sql_adapter.readonly_session.failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * @param list<string> $fieldAllowlist
     * @return Generator<RawRecord>
     */
    private function stream(PDO $pdo, string $query, string $externalIdColumn, array $fieldAllowlist): Generator
    {
        $stmt = $pdo->prepare($query);
        $stmt->execute();

        $allowed = array_flip(array_map('strtolower', $fieldAllowlist));

        while (($row = $stmt->fetch()) !== false) {
            $native = [];
            foreach ($row as $col => $value) {
                if (isset($allowed[strtolower((string) $col)])) {
                    $native[(string) $col] = $value;
                }
            }

            $external = isset($row[$externalIdColumn]) ? (string) $row[$externalIdColumn] : '';
            if ($external === '') {
                $this->logger->warning('sql_adapter.row_missing_external_id', ['column' => $externalIdColumn]);
                continue;
            }

            yield new RawRecord(
                externalId: $external,
                nativeAttributes: $native,
                capturedAt: new DateTimeImmutable('now'),
            );
        }
    }
}

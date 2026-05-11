<?php

declare(strict_types=1);

namespace Throughline\V1\Adapter\Storage;

use PDO;
use PDOException;
use Throughline\V1\Contract\Storage\StorageFailed;
use Throughline\V1\Contract\Storage\TenantPartitionedStorage;
use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * Persistent TenantPartitionedStorage implementation backed by
 * PostgreSQL via PDO. Substrate-layer tenant scoping (per
 * multi-tenancy-foundation.md §4) is enforced by per-tenant SCHEMA
 * discipline: one schema per tenant, name = `v1_t_<tenant_value>`,
 * tenant value constrained to `^[a-z0-9_-]{1,64}$`. Each schema
 * contains exactly one fixed-shape table:
 *
 *   "v1_t_<tenant>"."kv" (k TEXT PRIMARY KEY, v TEXT NOT NULL, ord BIGINT NOT NULL)
 *
 * The whitelist is the substrate-layer defense-in-depth guard. A
 * TenantScope value rejected by the whitelist throws
 * `StorageFailed('cross_tenant_attempt')`. Application-layer scoping
 * continues via the contract's `TenantScope` parameter on every call.
 *
 * No cross-tenant query path exists in this adapter: no method
 * joins across schemas, no method enumerates `v1_t_*` schemas, no
 * method takes more than one `TenantScope`. Per v1-foundation-scope
 * §3 this property is structural, not a runtime guard.
 *
 * Future row-level-security policies (if a Strategist step
 * authorizes them) compose with schema-per-tenant; they do not
 * require this adapter to change.
 *
 * The adapter does not own PDO lifecycle. The caller passes an open
 * Postgres PDO; the adapter sets `ATTR_ERRMODE = ERRMODE_EXCEPTION`
 * but does not close, reset, search-path-rewrite, or reconfigure
 * the connection beyond that. Every query uses fully-qualified
 * `"schema"."table"` references, so the adapter does not depend on
 * the connection's `search_path` setting.
 *
 * All failures throw `StorageFailed` with the contract-reserved
 * reason codes only; `PDOException` MUST NOT escape this adapter.
 */
final class PostgresTenantPartitionedStorage implements TenantPartitionedStorage
{
    private const TENANT_WHITELIST_REGEX = '/^[a-z0-9_-]{1,64}$/';
    private const SCHEMA_PREFIX = 'v1_t_';

    private readonly PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver !== 'pgsql') {
            throw new StorageFailed('storage_substrate_failure');
        }
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo = $pdo;
    }

    public function put(TenantScope $tenant, string $key, string $value): void
    {
        if ($key === '') {
            throw new StorageFailed('empty_key');
        }
        if ($value === '') {
            throw new StorageFailed('empty_value');
        }

        $schema = $this->ensureSchema($tenant);

        try {
            $this->pdo->beginTransaction();
            try {
                $selStmt = $this->pdo->query(
                    'SELECT COALESCE(MAX(ord), 0) + 1 FROM "' . $schema . '"."kv"',
                );
                $nextOrd = (int) $selStmt->fetchColumn();

                $insStmt = $this->pdo->prepare(
                    'INSERT INTO "' . $schema . '"."kv" (k, v, ord) VALUES (?, ?, ?) '
                    . 'ON CONFLICT (k) DO UPDATE SET v = EXCLUDED.v',
                );
                $insStmt->execute([$key, $value, $nextOrd]);
                $this->pdo->commit();
            } catch (PDOException $inner) {
                try {
                    if ($this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                } catch (PDOException) {
                    // suppress rollback-internal error; we are about
                    // to throw the substrate failure anyway.
                }
                throw new StorageFailed('storage_substrate_failure');
            }
        } catch (PDOException) {
            throw new StorageFailed('storage_substrate_failure');
        }
    }

    public function get(TenantScope $tenant, string $key): string
    {
        if ($key === '') {
            throw new StorageFailed('empty_key');
        }
        $schema = $this->validateTenantAndComputeSchema($tenant);

        try {
            if (!$this->schemaAndTableExist($schema)) {
                throw new StorageFailed('missing_key');
            }
            $stmt = $this->pdo->prepare(
                'SELECT v FROM "' . $schema . '"."kv" WHERE k = ?',
            );
            $stmt->execute([$key]);
            $row = $stmt->fetch(PDO::FETCH_NUM);
            if ($row === false) {
                throw new StorageFailed('missing_key');
            }
            return (string) $row[0];
        } catch (PDOException) {
            throw new StorageFailed('storage_substrate_failure');
        }
    }

    public function keys(TenantScope $tenant): array
    {
        $schema = $this->validateTenantAndComputeSchema($tenant);

        try {
            if (!$this->schemaAndTableExist($schema)) {
                return [];
            }
            $stmt = $this->pdo->query(
                'SELECT k FROM "' . $schema . '"."kv" ORDER BY ord ASC',
            );
            $keys = [];
            while (($row = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
                $keys[] = (string) $row[0];
            }
            return $keys;
        } catch (PDOException) {
            throw new StorageFailed('storage_substrate_failure');
        }
    }

    private function ensureSchema(TenantScope $tenant): string
    {
        $schema = $this->validateTenantAndComputeSchema($tenant);
        try {
            $this->pdo->exec('CREATE SCHEMA IF NOT EXISTS "' . $schema . '"');
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS "' . $schema . '"."kv" '
                . '(k TEXT PRIMARY KEY, v TEXT NOT NULL, ord BIGINT NOT NULL)',
            );
        } catch (PDOException) {
            throw new StorageFailed('storage_substrate_failure');
        }
        return $schema;
    }

    private function validateTenantAndComputeSchema(TenantScope $tenant): string
    {
        if (preg_match(self::TENANT_WHITELIST_REGEX, $tenant->value) !== 1) {
            throw new StorageFailed('cross_tenant_attempt');
        }
        return self::SCHEMA_PREFIX . $tenant->value;
    }

    private function schemaAndTableExist(string $schema): bool
    {
        $schemaStmt = $this->pdo->prepare(
            'SELECT 1 FROM information_schema.schemata WHERE schema_name = ?',
        );
        $schemaStmt->execute([$schema]);
        if ($schemaStmt->fetchColumn() === false) {
            return false;
        }
        $tableStmt = $this->pdo->prepare(
            "SELECT 1 FROM information_schema.tables WHERE table_schema = ? AND table_name = 'kv'",
        );
        $tableStmt->execute([$schema]);
        return $tableStmt->fetchColumn() !== false;
    }
}

<?php

declare(strict_types=1);

namespace App\Tenancy;

use InvalidArgumentException;
use PDO;
use PDOStatement;
use Psr\Log\LoggerInterface;

abstract class TenantScopedRepository
{
    private const IDENTIFIER_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    public function __construct(
        protected readonly PDO $pdo,
        protected readonly TenantContext $tenantContext,
        protected readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Prepare and execute a query, automatically binding the current tenant_id.
     *
     * Convention: callers MUST include `:tenant_id` in their WHERE clause for
     * any query that touches a tenant-scoped table. This method binds the value
     * but does not rewrite SQL — the caller is responsible for the predicate.
     *
     * @param array<string, scalar|null> $params
     */
    protected function scopedQuery(string $sql, array $params = []): PDOStatement
    {
        if (array_key_exists('tenant_id', $params)
            && (string) $params['tenant_id'] !== $this->tenantContext->tenantId
        ) {
            $this->logger->warning('tenant_scoped_repository.tenant_id_override_blocked', [
                'tenant_id' => $this->tenantContext->tenantId,
                'attempted_tenant_id' => (string) $params['tenant_id'],
            ]);

            throw new CrossTenantAccessException(
                attemptedTenantId: (string) $params['tenant_id'],
                actualTenantId: $this->tenantContext->tenantId,
                table: '(query-level)',
                rowId: '(n/a)',
            );
        }

        $params['tenant_id'] = $this->tenantContext->tenantId;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt;
    }

    /**
     * Insert a row into $table, injecting tenant_id. Returns the new row id.
     *
     * @param array<string, scalar|null> $data
     */
    protected function scopedInsert(string $table, array $data): string
    {
        $this->assertIdentifier($table, 'table');

        if (array_key_exists('tenant_id', $data)
            && (string) $data['tenant_id'] !== $this->tenantContext->tenantId
        ) {
            $this->logger->warning('tenant_scoped_repository.tenant_id_override_blocked', [
                'tenant_id' => $this->tenantContext->tenantId,
                'attempted_tenant_id' => (string) $data['tenant_id'],
                'table' => $table,
            ]);

            throw new CrossTenantAccessException(
                attemptedTenantId: (string) $data['tenant_id'],
                actualTenantId: $this->tenantContext->tenantId,
                table: $table,
                rowId: '(insert)',
            );
        }

        $data['tenant_id'] = $this->tenantContext->tenantId;

        $columns = array_keys($data);
        foreach ($columns as $column) {
            $this->assertIdentifier($column, 'column');
        }

        $placeholders = array_map(static fn (string $c): string => ':' . $c, $columns);

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table,
            implode(', ', $columns),
            implode(', ', $placeholders),
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($data);

        return (string) $this->pdo->lastInsertId();
    }

    /**
     * Verify a row exists in $table and belongs to the current tenant.
     * Throws CrossTenantAccessException if not found or owned by another tenant.
     */
    protected function assertOwned(string $table, string $id): void
    {
        $this->assertIdentifier($table, 'table');

        $sql = sprintf('SELECT tenant_id FROM %s WHERE id = :id', $table);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            $this->logger->warning('tenant_scoped_repository.assert_owned.row_not_found', [
                'tenant_id' => $this->tenantContext->tenantId,
                'table' => $table,
                'row_id' => $id,
            ]);

            throw new CrossTenantAccessException(
                attemptedTenantId: $this->tenantContext->tenantId,
                actualTenantId: null,
                table: $table,
                rowId: $id,
            );
        }

        $actualTenantId = isset($row['tenant_id']) ? (string) $row['tenant_id'] : null;

        if ($actualTenantId !== $this->tenantContext->tenantId) {
            $this->logger->warning('tenant_scoped_repository.assert_owned.cross_tenant', [
                'tenant_id' => $this->tenantContext->tenantId,
                'actual_tenant_id' => $actualTenantId,
                'table' => $table,
                'row_id' => $id,
            ]);

            throw new CrossTenantAccessException(
                attemptedTenantId: $this->tenantContext->tenantId,
                actualTenantId: $actualTenantId,
                table: $table,
                rowId: $id,
            );
        }
    }

    private function assertIdentifier(string $identifier, string $kind): void
    {
        if (preg_match(self::IDENTIFIER_PATTERN, $identifier) !== 1) {
            throw new InvalidArgumentException(
                sprintf('Invalid %s identifier: %s', $kind, $identifier)
            );
        }
    }
}

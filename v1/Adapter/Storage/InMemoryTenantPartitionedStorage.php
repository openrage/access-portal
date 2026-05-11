<?php

declare(strict_types=1);

namespace Throughline\V1\Adapter\Storage;

use Throughline\V1\Contract\Storage\StorageFailed;
use Throughline\V1\Contract\Storage\TenantPartitionedStorage;
use Throughline\V1\Contract\Tenant\TenantScope;

/**
 * Dev/test reference implementation of
 * {@see TenantPartitionedStorage}. NOT a production substrate.
 *
 * Partitions are keyed by `TenantScope::$value` string; cross-tenant
 * reads/writes are structurally impossible because no method on this
 * class accepts more than one `TenantScope`, and no method
 * enumerates partitions. The contract's three methods are the
 * entire public runtime surface — no `tenants()`, no `delete`, no
 * `truncate`, no `count`, no debug surface.
 *
 * Per multi-tenancy-foundation.md §4 "defense in depth": the
 * substrate-layer half here IS the partition shape itself —
 * sub-maps cannot be cross-fetched without explicitly naming both
 * tenants, which the interface forbids. There is no "scan
 * everything and filter" code path.
 */
final class InMemoryTenantPartitionedStorage implements TenantPartitionedStorage
{
    /** @var array<string, array<string, string>> */
    private array $partitions = [];

    public function put(TenantScope $tenant, string $key, string $value): void
    {
        if ($key === '') {
            throw new StorageFailed('empty_key');
        }
        if ($value === '') {
            throw new StorageFailed('empty_value');
        }
        $partitionKey = $tenant->value;
        if (!array_key_exists($partitionKey, $this->partitions)) {
            $this->partitions[$partitionKey] = [];
        }
        $this->partitions[$partitionKey][$key] = $value;
    }

    public function get(TenantScope $tenant, string $key): string
    {
        if ($key === '') {
            throw new StorageFailed('empty_key');
        }
        $partitionKey = $tenant->value;
        if (!array_key_exists($partitionKey, $this->partitions)) {
            throw new StorageFailed('missing_key');
        }
        if (!array_key_exists($key, $this->partitions[$partitionKey])) {
            throw new StorageFailed('missing_key');
        }
        return $this->partitions[$partitionKey][$key];
    }

    public function keys(TenantScope $tenant): array
    {
        $partitionKey = $tenant->value;
        if (!array_key_exists($partitionKey, $this->partitions)) {
            return [];
        }
        return array_keys($this->partitions[$partitionKey]);
    }
}

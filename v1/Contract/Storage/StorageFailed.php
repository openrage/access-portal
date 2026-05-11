<?php

declare(strict_types=1);

namespace Throughline\V1\Contract\Storage;

use RuntimeException;

/**
 * Fail-closed rejection raised by every
 * {@see TenantPartitionedStorage} implementation.
 *
 * Carries only a short machine-readable reason code. The reason code
 * is the entire exception message; there is no other payload, no
 * tenant value, no key, no content, and no context that would leak
 * substrate state across the failure boundary — per
 * security-charter.md §3.3 and §6.
 *
 * Canonical reserved reason codes (implementations SHOULD use these
 * and SHOULD NOT introduce new ones unless a new failure mode is
 * structurally distinct):
 *
 *   - 'storage_substrate_failure' — substrate-level write or read failure.
 *   - 'missing_key'               — `get` called on a key not present under the given tenant.
 *   - 'cross_tenant_attempt'      — detected at the substrate-layer (defense-in-depth guard).
 *   - 'empty_key'                 — $key empty string.
 *   - 'empty_value'               — $value empty string on `put`.
 */
final class StorageFailed extends RuntimeException
{
    public function __construct(string $reasonCode)
    {
        parent::__construct($reasonCode);
    }
}

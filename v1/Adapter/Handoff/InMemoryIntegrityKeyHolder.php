<?php

declare(strict_types=1);

namespace Throughline\V1\Adapter\Handoff;

use InvalidArgumentException;
use RuntimeException;

/**
 * Dev/test adapter only. NOT a SaaS-side production key holder.
 *
 * Per-tenant key custody; no cross-tenant key exists in the holder
 * by construction (per security-charter.md §4 — no single
 * cryptographic artifact may grant authority over more than one
 * tenant's content).
 *
 * Internal collaborator for {@see HmacHandoffIntegrityBinder} and
 * {@see HmacHandoffIntegrityVerifier}. Not consulted by any other v1
 * component. The binder/verifier pairing is established structurally
 * by passing the SAME holder instance to both at construction.
 *
 * Fail-closed at construction on malformed or insufficient key
 * material. Fail-closed at lookup on missing or empty tenant keys.
 * The holder is immutable after construction; there is no
 * add/remove/rotate/export surface.
 */
final class InMemoryIntegrityKeyHolder
{
    /** @var array<string, string> */
    private readonly array $keys;

    /**
     * @param array<string, string> $keysByTenant tenant value → key material (raw bytes / string)
     */
    public function __construct(array $keysByTenant)
    {
        foreach ($keysByTenant as $tenant => $key) {
            if (!is_string($tenant) || !is_string($key)) {
                throw new InvalidArgumentException('malformed_key_entry');
            }
            if ($key === '' || trim($key) !== $key) {
                throw new InvalidArgumentException('invalid_key_material');
            }
            if (strlen($key) < 32) {
                throw new InvalidArgumentException('insufficient_key_material');
            }
        }
        $this->keys = $keysByTenant;
    }

    /**
     * @internal Adapter-internal lookup. Consumed only by the matched
     *           HmacHandoffIntegrityBinder / HmacHandoffIntegrityVerifier
     *           pair within this namespace. Do NOT call from elsewhere.
     */
    public function keyFor(string $tenant): string
    {
        if ($tenant === '' || !array_key_exists($tenant, $this->keys)) {
            throw new RuntimeException('no_key_for_tenant');
        }
        return $this->keys[$tenant];
    }
}

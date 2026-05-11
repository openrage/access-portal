<?php

declare(strict_types=1);

namespace Throughline\V1\Adapter\Handoff;

use RuntimeException;
use Throughline\V1\Handoff\HandoffIntegrityBinder;

/**
 * Dev/test adapter only. NOT a SaaS-side production binder.
 *
 * Deterministic HMAC-SHA-256 binding over the
 * (tenant, authenticated principal identity, envelope id) tuple,
 * using a per-tenant key supplied by an
 * {@see InMemoryIntegrityKeyHolder}. The key holder MUST be the same
 * instance the matched {@see HmacHandoffIntegrityVerifier} consumes
 * — the binder/verifier pairing is structural, not negotiated.
 *
 * No envelope payload content is incorporated; only the tuple. No
 * cross-tenant key material is reachable (the holder enforces
 * per-tenant scope by construction). No log, no persistence, no key
 * exposure.
 */
final class HmacHandoffIntegrityBinder implements HandoffIntegrityBinder
{
    private readonly InMemoryIntegrityKeyHolder $keys;

    public function __construct(InMemoryIntegrityKeyHolder $keys)
    {
        $this->keys = $keys;
    }

    public function bind(
        string $tenant,
        string $authenticatedPrincipalIdentity,
        string $envelopeId,
    ): string {
        if ($tenant === '' || $authenticatedPrincipalIdentity === '' || $envelopeId === '') {
            throw new RuntimeException('invalid_bind_input');
        }

        $key = $this->keys->keyFor($tenant);

        // \x1F (Unit Separator) — unambiguous field delimiter that
        // cannot appear inside any of the three inputs without being
        // deliberately introduced.
        $message = $tenant . "\x1F" . $authenticatedPrincipalIdentity . "\x1F" . $envelopeId;
        $binding = hash_hmac('sha256', $message, $key);

        if ($binding === '') {
            throw new RuntimeException('empty_binding_output');
        }

        return $binding;
    }
}

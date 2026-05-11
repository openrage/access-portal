<?php

declare(strict_types=1);

namespace Throughline\V1\Adapter\Handoff;

use RuntimeException;
use Throughline\V1\Handoff\HandoffIntegrityVerifier;

/**
 * Dev/test adapter only. NOT a SaaS-side production verifier.
 *
 * Re-asserts a binding over the
 * (tenant, authenticated principal identity, envelope id) tuple by
 * recomputing HMAC-SHA-256 under the per-tenant key supplied by an
 * {@see InMemoryIntegrityKeyHolder}, and comparing in constant time
 * via {@see hash_equals()}.
 *
 * The binder/verifier pairing is structural: the matched
 * {@see HmacHandoffIntegrityBinder} and this verifier MUST be
 * constructed with the SAME holder instance. There is no
 * regime-discovery, no key negotiation.
 *
 * Void-or-throw (never returns a boolean). Fail-closed on empty
 * inputs, missing per-tenant key, or any value mismatch. No log, no
 * persistence, no key exposure.
 */
final class HmacHandoffIntegrityVerifier implements HandoffIntegrityVerifier
{
    private readonly InMemoryIntegrityKeyHolder $keys;

    public function __construct(InMemoryIntegrityKeyHolder $keys)
    {
        $this->keys = $keys;
    }

    public function verify(
        string $tenant,
        string $authenticatedPrincipalIdentity,
        string $envelopeId,
        string $integrityBindingValue,
    ): void {
        if ($tenant === ''
            || $authenticatedPrincipalIdentity === ''
            || $envelopeId === ''
            || $integrityBindingValue === ''
        ) {
            throw new RuntimeException('invalid_verify_input');
        }

        $key = $this->keys->keyFor($tenant);

        $message  = $tenant . "\x1F" . $authenticatedPrincipalIdentity . "\x1F" . $envelopeId;
        $expected = hash_hmac('sha256', $message, $key);

        if (!hash_equals($expected, $integrityBindingValue)) {
            throw new RuntimeException('integrity_binding_mismatch');
        }
    }
}

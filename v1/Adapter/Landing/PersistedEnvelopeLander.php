<?php

declare(strict_types=1);

namespace Throughline\V1\Adapter\Landing;

use DateTimeImmutable;
use DateTimeZone;
use Throughline\V1\Contract\Sdc\Envelope;
use Throughline\V1\Contract\Storage\TenantPartitionedStorage;
use Throughline\V1\Contract\Tenant\TenantClaim;
use Throughline\V1\Contract\Tenant\TenantScope;
use Throughline\V1\Landing\EnvelopeLander;
use Throughline\V1\Landing\LandedReceipt;
use Throughline\V1\Landing\LandingRejected;
use Throughline\V1\Landing\LandingRequest;

/**
 * Layered adapter: implements {@see EnvelopeLander} by delegating
 * per-tenant landing persistence to a
 * {@see TenantPartitionedStorage}. Application-layer scoping is
 * enforced here (every landing is written under the request's
 * tenant); substrate-layer scoping is the storage adapter's
 * responsibility (per multi-tenancy-foundation.md §4 — defense in
 * depth).
 *
 * Per v1-foundation-scope.md §1, connector-agent-charter.md §3, and
 * governance-model.md, the adapter performs NO normalization, NO
 * domain-record construction, NO reconciliation, NO identity
 * reasoning. The landed content is the envelope AS RECEIVED — the
 * observation payload round-trips byte-equal through JSON.
 *
 * Per v1-foundation-scope.md §3, the v1 surface has no cross-tenant
 * query path; this adapter preserves that property. The single
 * readback `landingsForTenant(TenantScope)` is tenant-scoped by
 * construction — it cannot return entries for any other tenant.
 *
 * Dev/test grade: the per-record key derivation uses
 * `count($storage->keys($tenant))` on each write, which is correct
 * only for non-concurrent dev/test substrates. Persistent-substrate
 * adapters MUST replace this strategy with a substrate-provided
 * monotonic counter primitive.
 */
final class PersistedEnvelopeLander implements EnvelopeLander
{
    private const TIMESTAMP_FORMAT = 'Y-m-d\TH:i:s.uP';

    private readonly TenantPartitionedStorage $storage;

    public function __construct(TenantPartitionedStorage $storage)
    {
        $this->storage = $storage;
    }

    public function land(LandingRequest $request): LandedReceipt
    {
        if (!($request->tenant instanceof TenantScope)) {
            throw new LandingRejected('malformed_landing_request');
        }

        // Per-record key derivation. Dev/test grade — see class
        // PHPDoc; persistent adapters MUST replace this with a
        // substrate-provided monotonic counter.
        $next = count($this->storage->keys($request->tenant)) + 1;
        $key  = sprintf('landing:%012d', $next);

        // Single capture of landed-at, used both for the receipt and
        // the serialized record.
        $landedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $envelope = $request->envelope;
        $payload  = [
            'tenant_value' => $request->tenant->value,
            'envelope' => [
                'contract_version'    => $envelope->contractVersion,
                'envelope_id'         => $envelope->envelopeId,
                'tenant_claim'        => $envelope->tenantClaim->value,
                'principal_class'     => $envelope->principalClass,
                'source_type'         => $envelope->sourceType,
                'produced_at'         => $envelope->producedAt->format(self::TIMESTAMP_FORMAT),
                'observation_payload' => $envelope->observationPayload,
            ],
            'landed_at' => $landedAt->format(self::TIMESTAMP_FORMAT),
        ];

        $serialized = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($serialized === false) {
            throw new LandingRejected('landing_serialization_failed');
        }

        // Any StorageFailed from the storage propagates untouched —
        // substrate-layer failures keep their substrate-layer
        // exception type; LandingRejected covers only application-
        // layer failures.
        $this->storage->put($request->tenant, $key, $serialized);

        return new LandedReceipt(
            tenant: $request->tenant,
            envelopeId: $envelope->envelopeId,
            landedAt: $landedAt,
        );
    }

    /**
     * Tenant-scoped harness/CI readback. NOT a production read path
     * — never consulted by V1Pipeline, LandingCoordinator, or any
     * other v1 component.
     *
     * Returns the same entry shape as
     * {@see InMemoryEnvelopeLander::landingsForTenant}: each entry
     * exposes a `LandedReceipt $receipt` and an `Envelope $envelope`,
     * the envelope reconstructed via its real constructor so the
     * Envelope's own validation is the structural guard against
     * silent storage corruption.
     *
     * @return list<object{receipt: LandedReceipt, envelope: Envelope}>
     */
    public function landingsForTenant(TenantScope $tenant): array
    {
        $keys    = $this->storage->keys($tenant);
        $entries = [];
        foreach ($keys as $key) {
            $raw     = $this->storage->get($tenant, $key);
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)
                || !is_array($decoded['envelope'] ?? null)
                || !is_string($decoded['landed_at'] ?? null)
            ) {
                throw new LandingRejected('landing_deserialization_failed');
            }

            $env = $decoded['envelope'];
            if (!is_string($env['contract_version'] ?? null)
                || !is_string($env['envelope_id'] ?? null)
                || !is_string($env['tenant_claim'] ?? null)
                || !is_string($env['principal_class'] ?? null)
                || !is_string($env['source_type'] ?? null)
                || !is_string($env['produced_at'] ?? null)
                || !is_array($env['observation_payload'] ?? null)
            ) {
                throw new LandingRejected('landing_deserialization_failed');
            }

            $producedAt = DateTimeImmutable::createFromFormat(self::TIMESTAMP_FORMAT, $env['produced_at']);
            $landedAt   = DateTimeImmutable::createFromFormat(self::TIMESTAMP_FORMAT, $decoded['landed_at']);
            if ($producedAt === false || $landedAt === false) {
                throw new LandingRejected('landing_deserialization_failed');
            }

            $envelope = new Envelope(
                $env['contract_version'],
                $env['envelope_id'],
                new TenantClaim($env['tenant_claim']),
                $env['principal_class'],
                $env['source_type'],
                $producedAt,
                $env['observation_payload'],
            );

            $receipt = new LandedReceipt(
                tenant: $tenant,
                envelopeId: $env['envelope_id'],
                landedAt: $landedAt,
            );

            $entries[] = new class($receipt, $envelope) {
                public function __construct(
                    public readonly LandedReceipt $receipt,
                    public readonly Envelope $envelope,
                ) {}
            };
        }
        return $entries;
    }
}

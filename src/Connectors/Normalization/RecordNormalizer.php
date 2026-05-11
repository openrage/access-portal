<?php

declare(strict_types=1);

namespace App\Connectors\Normalization;

use App\Ingress\DecryptedPayload;
use App\Logging\AuditLogger;
use App\Repositories\AccountRepository;
use App\Repositories\EntitlementGrantRepository;
use App\Tenancy\TenantContext;

final class RecordNormalizer
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly IdentityResolver $identityResolver,
        private readonly AccountRepository $accounts,
        private readonly EntitlementGrantRepository $grants,
        private readonly AuditLogger $audit,
    ) {
    }

    public function normalize(DecryptedPayload $payload): NormalizationResult
    {
        if ($payload->tenantId !== $this->tenantContext->tenantId) {
            throw new \RuntimeException(
                'RecordNormalizer invoked with payload tenant_id that does not match TenantContext.'
            );
        }

        $created = 0;
        $updated = 0;
        $unchanged = 0;
        $resolutionFailures = 0;
        $grantsAdded = 0;
        $grantsRemoved = 0;
        $unresolved = [];

        $observedAt = $payload->capturedAt;

        foreach ($payload->records as $rowIndex => $rawRow) {
            if (!is_array($rawRow)) {
                continue;
            }

            $record = SdcRecord::fromArray($rawRow);
            if ($record->externalId === '') {
                continue;
            }

            $resolution = $this->identityResolver->resolve($record);

            if (!$resolution->isResolved()) {
                $resolutionFailures++;
                $unresolved[] = $record->externalId;
            }

            $upsert = $this->accounts->upsert(
                sourceId: $payload->sourceId,
                sourceType: $payload->sourceType,
                externalId: $record->externalId,
                identityId: $resolution->identityId,
                accountStatus: $record->accountStatus,
                lastObservedAt: $observedAt,
            );

            if ($upsert['created']) {
                $created++;
            } elseif ($upsert['changed']) {
                $updated++;
            } else {
                $unchanged++;
            }

            $diff = $this->grants->replaceForAccount(
                $upsert['id'],
                $record->groupMemberships,
                $observedAt,
            );

            $grantsAdded += $diff['added'];
            $grantsRemoved += $diff['removed'];
        }

        $this->audit->log(
            actor: 'normalizer',
            event: 'normalization.completed',
            details: [
                'run_id' => $payload->runId,
                'source_id' => $payload->sourceId,
                'source_type' => $payload->sourceType,
                'record_count' => $payload->recordCount,
                'created' => $created,
                'updated' => $updated,
                'unchanged' => $unchanged,
                'identity_resolution_failures' => $resolutionFailures,
                'grants_added' => $grantsAdded,
                'grants_removed' => $grantsRemoved,
            ],
        );

        return new NormalizationResult(
            countsCreated: $created,
            countsUpdated: $updated,
            countsUnchanged: $unchanged,
            identityResolutionFailures: $resolutionFailures,
            grantsAdded: $grantsAdded,
            grantsRemoved: $grantsRemoved,
            unresolvedExternalIds: $unresolved,
        );
    }
}

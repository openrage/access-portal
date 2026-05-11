<?php

declare(strict_types=1);

namespace App\Org\OrgAggregations;

final class DriftSummary
{
    public function __construct(
        public readonly string $tenantId,
        public readonly int $ghostCount,
        public readonly int $missingCount,
        public readonly int $extraCount,
        public readonly int $orphanCount,
        public readonly ?string $lastReconciledAt,
    ) {
    }
}

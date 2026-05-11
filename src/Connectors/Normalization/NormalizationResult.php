<?php

declare(strict_types=1);

namespace App\Connectors\Normalization;

final class NormalizationResult
{
    /**
     * @param list<string> $unresolvedExternalIds external_ids of accounts that
     *                                            could not be matched to an
     *                                            identity (orphan accounts).
     */
    public function __construct(
        public readonly int $countsCreated,
        public readonly int $countsUpdated,
        public readonly int $countsUnchanged,
        public readonly int $identityResolutionFailures,
        public readonly int $grantsAdded,
        public readonly int $grantsRemoved,
        public readonly array $unresolvedExternalIds,
    ) {
    }
}

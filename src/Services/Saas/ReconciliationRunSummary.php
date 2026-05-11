<?php

declare(strict_types=1);

namespace App\Services\Saas;

final class ReconciliationRunSummary
{
    public function __construct(
        public readonly string $runId,
        public readonly string $startedAt,
        public readonly string $finishedAt,
        public readonly int $identitiesScanned,
        public readonly int $missing,
        public readonly int $extra,
        public readonly int $ghost,
        public readonly int $orphan,
        public readonly int $ok,
    ) {
    }
}

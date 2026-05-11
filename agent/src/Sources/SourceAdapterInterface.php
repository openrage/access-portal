<?php

declare(strict_types=1);

namespace Agent\Sources;

interface SourceAdapterInterface
{
    public function discover(): SourceCapabilities;

    /**
     * @return iterable<RawRecord>
     */
    public function extract(SourceConfig $config): iterable;

    public function healthCheck(): HealthStatus;
}

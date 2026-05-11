<?php

declare(strict_types=1);

namespace Agent\Sources;

final class SourceCapabilities
{
    /**
     * @param list<string> $supportedAttributes Attribute names this source can emit
     *                                          (subject to per-source allowlist gating).
     * @param array<string, mixed> $metadata    Source-type-specific metadata
     *                                          (e.g., schema version, server version).
     */
    public function __construct(
        public readonly string $sourceType,
        public readonly array $supportedAttributes,
        public readonly bool $supportsIncremental,
        public readonly bool $supportsPaging,
        public readonly array $metadata = [],
    ) {
    }
}

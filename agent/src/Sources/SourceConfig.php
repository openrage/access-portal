<?php

declare(strict_types=1);

namespace Agent\Sources;

final class SourceConfig
{
    /**
     * @param array<string, mixed> $connectionParams Source-type-specific connection parameters.
     *                                               MUST NOT contain plaintext secrets; use
     *                                               $credentialRef to look up secrets at runtime.
     * @param list<string>         $fieldAllowlist   Per-source allowlist of attribute keys.
     *                                               The Sanitizer drops anything not in this list,
     *                                               and config-load rejects denylisted entries.
     * @param string               $credentialRef    OS-vault reference (e.g.,
     *                                               "windows-credential-manager:KCC.Agent.AD.svc"
     *                                               or "secret-service:kcc-agent/sql/readonly").
     *                                               Never the secret itself.
     */
    public function __construct(
        public readonly string $sourceId,
        public readonly string $sourceType,
        public readonly array $connectionParams,
        public readonly array $fieldAllowlist,
        public readonly string $credentialRef,
    ) {
    }
}

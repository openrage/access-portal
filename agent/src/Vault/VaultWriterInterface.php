<?php

declare(strict_types=1);

namespace Agent\Vault;

interface VaultWriterInterface
{
    /**
     * Store a secret in the OS vault under the given reference. Implementations
     * MUST overwrite any existing entry for that reference and MUST set ACLs
     * appropriate to the platform (per-user on Windows Credential Manager,
     * per-collection on libsecret/secret-service).
     */
    public function put(string $credentialRef, string $value): void;
}

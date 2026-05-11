<?php

declare(strict_types=1);

namespace Agent\Vault;

interface CredentialResolverInterface
{
    /**
     * Resolve an OS-vault reference (e.g., Windows Credential Manager entry,
     * libsecret/secret-service path) to a username + secret.
     *
     * Implementations MUST NOT log secret material and MUST zeroize buffers
     * holding plaintext after use where the runtime allows.
     */
    public function resolve(string $credentialRef): ResolvedCredential;
}

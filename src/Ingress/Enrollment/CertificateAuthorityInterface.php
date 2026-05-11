<?php

declare(strict_types=1);

namespace App\Ingress\Enrollment;

interface CertificateAuthorityInterface
{
    /**
     * Issue a client cert + private key bound to (tenant_id, agent_id).
     * Implementations MUST set a short-lived notAfter (e.g., 90 days) and
     * MUST embed both ids as SAN/extension entries so the Gateway can
     * cross-check on every connection.
     */
    public function issueClientCertificate(string $tenantId, string $agentId): IssuedCertificate;
}

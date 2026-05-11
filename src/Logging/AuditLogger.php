<?php

declare(strict_types=1);

namespace App\Logging;

interface AuditLogger
{
    /**
     * Emit an audit event for the current tenant. Implementations MUST persist
     * tenant_id, occurred_at, actor, event, and details. Details is opaque
     * structured data and MUST NOT contain SDC raw record contents — only
     * counts, ids, and decision reasons.
     *
     * @param array<string, mixed> $details
     */
    public function log(string $actor, string $event, array $details): void;
}

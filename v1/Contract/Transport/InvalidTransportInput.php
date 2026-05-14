<?php

declare(strict_types=1);

namespace Throughline\V1\Contract\Transport;

use RuntimeException;

/**
 * Fail-closed rejection raised by {@see AgentRequest}'s constructor
 * when the transport-provided inputs are structurally malformed at
 * the transport→v1 boundary.
 *
 * Carries only a short machine-readable reason code. The reason code
 * is the entire exception message; there is no other payload, no
 * agent-identity content, no envelope content, and no value that
 * could leak across the transport boundary into a logged exception
 * trace — per security-charter.md §3.3 and §6.
 *
 * Canonical reserved reason codes:
 *
 *   - 'empty_agent_identity'      — $authenticatedAgentIdentity is the empty string.
 *   - 'whitespace_agent_identity' — $authenticatedAgentIdentity has leading/trailing whitespace.
 *   - 'empty_envelope_payload'    — $rawEnvelopePayload is the empty array.
 */
final class InvalidTransportInput extends RuntimeException
{
    public function __construct(string $reasonCode)
    {
        parent::__construct($reasonCode);
    }
}

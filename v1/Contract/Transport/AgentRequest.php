<?php

declare(strict_types=1);

namespace Throughline\V1\Contract\Transport;

/**
 * Pure data object representing one Agent-authored request, AFTER
 * the transport has authenticated the Agent and parsed the envelope
 * payload, but BEFORE v1 does anything else. This is the unit of
 * work crossing the transport→v1 boundary.
 *
 * The transport's job is to PRODUCE this object. v1's job is to
 * CONSUME it via {@see AgentEntryPoint::accept()} and drive
 * `V1Pipeline`. Nothing in this object is interpreted by v1 except
 * via the existing contracts (envelope construction from the raw
 * payload happens inside the entry point; identity comparison
 * happens inside `IngressVerifier`).
 *
 * Per auth-charter.md §3 / §4: the authenticated Agent identity is
 * the transport's CLAIM about who the Agent is. v1 treats it as a
 * verified principal identity (the transport's verification is
 * binding); the TENANT inside the envelope payload remains a CLAIM
 * that v1's ingress boundary re-verifies against the enrollment
 * binding.
 *
 * Construction fail-closes on transport-side malformation via
 * {@see InvalidTransportInput}. The exception carries ONLY a
 * machine-readable reason code; never agent-identity content, never
 * payload content. No value that could leak across the transport
 * boundary appears in any thrown exception.
 *
 * Immutable: readonly properties; no setters, no factories, no
 * `__toString`, no `jsonSerialize`.
 */
final class AgentRequest
{
    public readonly string $authenticatedAgentIdentity;

    /** @var array<string, mixed> */
    public readonly array $rawEnvelopePayload;

    /**
     * @param array<string, mixed> $rawEnvelopePayload raw associative array parsed by the transport from its wire format; required keys are whatever the envelope construction surface requires
     */
    public function __construct(
        string $authenticatedAgentIdentity,
        array $rawEnvelopePayload,
    ) {
        if ($authenticatedAgentIdentity === '') {
            throw new InvalidTransportInput('empty_agent_identity');
        }
        if (trim($authenticatedAgentIdentity) !== $authenticatedAgentIdentity) {
            throw new InvalidTransportInput('whitespace_agent_identity');
        }
        if ($rawEnvelopePayload === []) {
            throw new InvalidTransportInput('empty_envelope_payload');
        }

        $this->authenticatedAgentIdentity = $authenticatedAgentIdentity;
        $this->rawEnvelopePayload         = $rawEnvelopePayload;
    }
}

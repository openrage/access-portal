<?php

declare(strict_types=1);

namespace Throughline\V1\EntryPoint;

use Throughline\V1\Contract\Sdc\EnvelopeFactory;
use Throughline\V1\Contract\Transport\AgentEntryPoint;
use Throughline\V1\Contract\Transport\AgentRequest;
use Throughline\V1\Landing\LandedReceipt;
use Throughline\V1\Pipeline\V1Pipeline;

/**
 * First implementation of AgentEntryPoint. Bridges an AgentRequest
 * (produced by a transport layer) to a V1Pipeline invocation.
 * Stateless beyond its single readonly V1Pipeline dependency.
 *
 * Per the AgentEntryPoint contract: EnvelopeRejected from EnvelopeFactory
 * propagates untouched; v1 pipeline exceptions propagate untouched.
 * The transport's response-mapping layer translates these into its native
 * failure shape.
 *
 * Transport-agnostic. HTTP boundaries, queue consumers, gRPC services,
 * and CLI ingest tools all compose this class with their wire-format
 * parser and auth scheme. This class does not care which.
 *
 * The accepted Envelope's tenant_claim remains a CLAIM authored by the
 * Agent. v1's ingress boundary (IngressVerifier) re-verifies the claim
 * against the enrollment binding per v1-foundation-scope §3. This entry
 * point does NOT pre-authorize tenant scope.
 */
final class PipelineEntryPoint implements AgentEntryPoint
{
    public function __construct(
        private readonly V1Pipeline $pipeline,
    ) {
    }

    public function accept(AgentRequest $request): LandedReceipt
    {
        $envelope = EnvelopeFactory::create($request->rawEnvelopePayload);
        return $this->pipeline->process(
            $request->authenticatedAgentIdentity,
            $envelope,
        );
    }
}

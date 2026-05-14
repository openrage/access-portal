<?php

declare(strict_types=1);

namespace Throughline\V1\Contract\Transport;

use Throughline\V1\Landing\LandedReceipt;

/**
 * Contract for any v1-internal surface that accepts an
 * {@see AgentRequest} from a transport layer and drives
 * `V1Pipeline`.
 *
 * The transport is responsible for AUTHENTICATION and WIRE PARSING;
 * the entry point is responsible for ENVELOPE CONSTRUCTION and
 * PIPELINE INVOCATION.
 *
 * Per security-charter.md §2.2: SDC envelopes are the only thing
 * that crosses the SaaS ↔ Agent boundary. The transport produces an
 * `AgentRequest` whose `rawEnvelopePayload` becomes an `Envelope`
 * inside this entry point; nothing else from the wire format enters
 * v1 scope.
 *
 * Per v1-foundation-scope.md §3: tenant scope, principal class, and
 * integrity are re-asserted INSIDE v1 (by `IngressVerifier`,
 * `HandoffReceiver`, `LandingCoordinator`); the transport's
 * verification of agent identity does NOT pre-authorize tenant
 * scope. The entry point does NOT short-circuit any v1 boundary.
 */
interface AgentEntryPoint
{
    /**
     * Construct an Envelope from `$request->rawEnvelopePayload` (the
     * mechanism is left to the implementation; the only
     * envelope-construction surface in v1 is the one the
     * implementation imports). Any `EnvelopeRejected` propagates
     * untouched — the transport's job is to map it to its own
     * failure response.
     *
     * Invoke `V1Pipeline::process($request->authenticatedAgentIdentity, $envelope)`.
     * Any `IngressRejected`, `HandoffRejected`, `LandingRejected`,
     * `EnrollmentBindingNotFound`, or other v1 exception propagates
     * untouched — the transport maps it to its own failure response.
     *
     * Return the {@see LandedReceipt} produced by the pipeline. The
     * transport's job is to map it to its own success response.
     *
     * Implementations MUST NOT:
     *   - catch, wrap, log, or transform any exception from envelope
     *     construction or pipeline invocation. Exception types and
     *     reason codes are the wire-stable contract between v1 and
     *     the transport's response-mapping layer.
     *   - introduce any side effect beyond the pipeline call. No
     *     telemetry, no metrics, no header reads, no env reads.
     *     Observation is a separate concern handled outside the v1
     *     surface.
     *   - pre-authorize tenant scope; the envelope's tenant claim is
     *     re-verified by `IngressVerifier` against the enrollment
     *     binding, NOT trusted because the transport authenticated
     *     the Agent.
     *
     * One Agent, one envelope, one receipt or one exception.
     */
    public function accept(AgentRequest $request): LandedReceipt;
}

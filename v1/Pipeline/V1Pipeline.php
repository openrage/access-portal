<?php

declare(strict_types=1);

namespace Throughline\V1\Pipeline;

use Throughline\V1\Contract\Sdc\Envelope;
use Throughline\V1\Handoff\HandoffProducer;
use Throughline\V1\Handoff\HandoffReceiver;
use Throughline\V1\Ingress\IngressVerifier;
use Throughline\V1\Landing\LandedReceipt;
use Throughline\V1\Landing\LandingCoordinator;

/**
 * V1 boundary-chain composition seam.
 *
 * Given an authenticated Agent identity and an {@see Envelope},
 * walks the four v1 boundary components in strict order:
 *
 *   1. {@see IngressVerifier::verify()}    — per-envelope tenant
 *      re-verification against the enrollment binding; principal-
 *      class re-assertion; tenant-local audit at ingress.
 *   2. {@see HandoffProducer::produce()}   — builds the integrity-
 *      bound parcel from the verified ingress.
 *   3. {@see HandoffReceiver::receive()}   — re-asserts integrity
 *      binding, then enrollment, principal class, and tenant at the
 *      internal-handoff receiver; tenant-local audit at the handoff
 *      boundary.
 *   4. {@see LandingCoordinator::coordinate()} — re-asserts
 *      principal class and tenant at landing; invokes the lander;
 *      tenant-local audit at the landing boundary.
 *
 * The order is normative: per multi-tenancy-foundation.md §1, scope
 * flows in, not out — every boundary re-asserts at the receiver, and
 * rearranging these steps would weaken that property.
 *
 * The pipeline owns NO policy and NO audit. Each component is
 * fail-closed and tenant-local-audited at its own boundary; this
 * class only composes. It catches nothing: any
 * {@see \Throughline\V1\Ingress\IngressRejected},
 * {@see \Throughline\V1\Handoff\HandoffRejected},
 * {@see \Throughline\V1\Landing\LandingRejected},
 * {@see \Throughline\V1\Contract\Sdc\EnvelopeRejected},
 * {@see \Throughline\V1\Contract\Enrollment\EnrollmentBindingNotFound},
 * or other component-thrown exception propagates untouched. Each
 * boundary's audit emission has already happened at the throw site
 * of its component; the pipeline does not duplicate, suppress, or
 * supplement audit.
 *
 * Transport, HTTP entry points, and implementations of
 * {@see \Throughline\V1\Contract\Enrollment\EnrollmentBindingStore},
 * {@see \Throughline\V1\Audit\BoundaryAuditWriter},
 * {@see \Throughline\V1\Handoff\HandoffIntegrityBinder},
 * {@see \Throughline\V1\Handoff\HandoffIntegrityVerifier}, and
 * {@see \Throughline\V1\Landing\EnvelopeLander} remain deferred —
 * they are dependencies of the components this class composes, not
 * of this class. The pipeline is inert until a future step wires it
 * behind a transport.
 */
final class V1Pipeline
{
    private readonly IngressVerifier $ingressVerifier;
    private readonly HandoffProducer $handoffProducer;
    private readonly HandoffReceiver $handoffReceiver;
    private readonly LandingCoordinator $landingCoordinator;

    public function __construct(
        IngressVerifier $ingressVerifier,
        HandoffProducer $handoffProducer,
        HandoffReceiver $handoffReceiver,
        LandingCoordinator $landingCoordinator,
    ) {
        $this->ingressVerifier    = $ingressVerifier;
        $this->handoffProducer    = $handoffProducer;
        $this->handoffReceiver    = $handoffReceiver;
        $this->landingCoordinator = $landingCoordinator;
    }

    public function process(
        string $authenticatedAgentIdentity,
        Envelope $envelope,
    ): LandedReceipt {
        $verified = $this->ingressVerifier->verify($authenticatedAgentIdentity, $envelope);
        $parcel   = $this->handoffProducer->produce($verified);
        $accepted = $this->handoffReceiver->receive($parcel);

        return $this->landingCoordinator->coordinate($accepted);
    }
}

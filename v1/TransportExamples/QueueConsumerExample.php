<?php

declare(strict_types=1);

namespace Throughline\V1\TransportExamples;

use Throughline\V1\Contract\Sdc\EnvelopeRejected;
use Throughline\V1\Contract\Transport\AgentEntryPoint;
use Throughline\V1\Contract\Transport\AgentRequest;
use Throughline\V1\Contract\Transport\InvalidTransportInput;
use Throughline\V1\Handoff\HandoffRejected;
use Throughline\V1\Ingress\IngressRejected;
use Throughline\V1\Landing\LandingRejected;

/**
 * Example queue-consumer transport adapter. NOT a production transport.
 *
 * Demonstrates the shape an async one-envelope-per-message consumer
 * would take. The transport above this class fetches one message from
 * a broker, then calls consume() to get a verdict:
 *
 *   - 'ack'     — LandedReceipt; consume the message.
 *   - 'retry'   — LandingRejected; substrate-side failure; leave for retry.
 *   - 'discard' — any other v1 exception; permanent failure; discard.
 *
 * The retry-vs-discard split is the unique structural insight this
 * example contributes: substrate-layer failures (LandingRejected) MAY
 * succeed on retry; application-layer rejections (everything else) are
 * permanent and will not succeed regardless of how many times the
 * message is re-delivered.
 *
 * Real queue consumers live OUTSIDE /v1/. This class is reviewer-facing
 * reference code for the ack/retry/discard decision idiom, deliberately
 * framework-free (no broker SDK, no serializer).
 */
final class QueueConsumerExample
{
    public function __construct(
        private readonly AgentEntryPoint $entryPoint,
    ) {
    }

    public function consume(QueueMessage $message): QueueVerdict
    {
        try {
            $request = new AgentRequest(
                $message->authenticatedAgentIdentity,
                $message->rawEnvelopePayload,
            );
        } catch (InvalidTransportInput $e) {
            return new QueueVerdict('discard', $e->getMessage(), null);
        }

        try {
            $receipt = $this->entryPoint->accept($request);
        } catch (EnvelopeRejected $e) {
            return new QueueVerdict('discard', $e->reasonCode(), null);
        } catch (IngressRejected $e) {
            return new QueueVerdict('discard', $e->reasonCode(), null);
        } catch (HandoffRejected $e) {
            return new QueueVerdict('discard', $e->reasonCode(), null);
        } catch (LandingRejected $e) {
            return new QueueVerdict('retry', $e->reasonCode(), null);
        }

        return new QueueVerdict(
            'ack',
            '',
            [
                'tenant'      => $receipt->tenant->value,
                'envelope_id' => $receipt->envelopeId,
                'landed_at'   => $receipt->landedAt->format(\DateTimeInterface::ATOM),
            ],
        );
    }
}

/**
 * Inbound message handed to QueueConsumerExample::consume.
 *
 * Reference fixture only; not a v1 contract. The transport above
 * QueueConsumerExample is responsible for fetching the message from
 * the broker, parsing the wire format into the rawEnvelopePayload
 * array, and authenticating the producer into
 * authenticatedAgentIdentity.
 */
final class QueueMessage
{
    public function __construct(
        public readonly string $messageId,
        public readonly string $authenticatedAgentIdentity,
        public readonly array $rawEnvelopePayload,
    ) {
    }
}

/**
 * Verdict returned by QueueConsumerExample::consume.
 *
 * Reference fixture only; not a v1 contract. The transport above
 * QueueConsumerExample interprets the disposition and decides whether
 * to ack, leave-for-retry, or discard the message.
 *
 * $disposition is one of 'ack', 'retry', 'discard'. $reason carries
 * the v1 reason code on rejection paths (empty string on 'ack').
 * $receiptSnapshot is populated only on 'ack' with the receipt's
 * tenant, envelope id, and ATOM-formatted landed-at timestamp; null
 * on every non-ack path.
 */
final class QueueVerdict
{
    public function __construct(
        public readonly string $disposition,
        public readonly string $reason,
        public readonly ?array $receiptSnapshot,
    ) {
    }
}

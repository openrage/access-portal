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
 * Example HTTP transport adapter. NOT a production transport.
 *
 * Demonstrates the shape a real HTTP framework adapter would take:
 *   - Authenticate the Agent (here, by reading an opaque identity from
 *     the X-Agent-Identity header — a real transport would verify a
 *     signed token or session).
 *   - Parse the wire body (here, JSON) into a raw envelope payload array.
 *   - Construct an AgentRequest at the v1 boundary.
 *   - Invoke AgentEntryPoint::accept and translate the LandedReceipt or
 *     v1 exception into an HTTP response shape (status code + JSON body).
 *
 * Real transports live OUTSIDE /v1/. This class exists as a reviewer-
 * facing reference for the composition idiom, deliberately framework-
 * free so the v1 boundary stays visible.
 */
final class HttpEntryPointExample
{
    public function __construct(
        private readonly AgentEntryPoint $entryPoint,
    ) {
    }

    /**
     * @param array<string, string> $serverVars HTTP headers / server vars.
     *                                          Expected key: 'HTTP_X_AGENT_IDENTITY'.
     * @param string                $rawBody    Raw HTTP request body (JSON-encoded envelope).
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handle(array $serverVars, string $rawBody): array
    {
        $identity = $serverVars['HTTP_X_AGENT_IDENTITY'] ?? '';
        if ($identity === '') {
            return ['status' => 401, 'body' => ['error' => 'missing_agent_identity']];
        }

        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded)) {
            return ['status' => 400, 'body' => ['error' => 'malformed_request_body']];
        }

        try {
            $request = new AgentRequest($identity, $decoded);
        } catch (InvalidTransportInput $e) {
            return ['status' => 400, 'body' => ['error' => $e->getMessage()]];
        }

        try {
            $receipt = $this->entryPoint->accept($request);
        } catch (EnvelopeRejected $e) {
            return ['status' => 422, 'body' => ['error' => $e->reasonCode()]];
        } catch (IngressRejected $e) {
            return ['status' => 403, 'body' => ['error' => $e->reasonCode()]];
        } catch (HandoffRejected $e) {
            return ['status' => 422, 'body' => ['error' => $e->reasonCode()]];
        } catch (LandingRejected $e) {
            return ['status' => 422, 'body' => ['error' => $e->reasonCode()]];
        }

        return [
            'status' => 202,
            'body' => [
                'tenant'      => $receipt->tenant->value,
                'envelope_id' => $receipt->envelopeId,
                'landed_at'   => $receipt->landedAt->format(\DateTimeInterface::ATOM),
            ],
        ];
    }
}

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
 * Example CLI transport adapter. NOT a production transport.
 *
 * Demonstrates the shape a real CLI ingest tool would take:
 *   - Authenticate the Agent by reading an identity argument from $argv
 *     (a real CLI tool would verify a signed token, a kerberos ticket,
 *     or an mTLS client certificate at the calling context — the example
 *     keeps it to an opaque string).
 *   - Read the envelope payload from STDIN as JSON.
 *   - Construct an AgentRequest at the v1 boundary.
 *   - Invoke AgentEntryPoint::accept and translate the LandedReceipt or
 *     v1 exception into a CLI response shape (exit code + stdout + stderr).
 *
 * Real CLI tools live OUTSIDE /v1/. This class is reviewer-facing
 * reference code for the composition idiom, deliberately framework-free.
 *
 * Exit codes follow BSD sysexits conventions:
 *   - 0  success
 *   - 64 usage error (EX_USAGE)         — missing/invalid CLI input
 *   - 65 data format error (EX_DATAERR) — malformed envelope content
 *   - 77 permission denied (EX_NOPERM)  — ingress rejection
 */
final class CliEntryPointExample
{
    public function __construct(
        private readonly AgentEntryPoint $entryPoint,
    ) {
    }

    /**
     * @param array<int, string> $argv  CLI arguments; $argv[1] is the agent identity.
     * @param string             $stdin Raw stdin content (JSON-encoded envelope payload).
     * @return array{exit_code: int, stdout: string, stderr: string}
     */
    public function handle(array $argv, string $stdin): array
    {
        $identity = $argv[1] ?? '';
        if ($identity === '') {
            return ['exit_code' => 64, 'stdout' => '', 'stderr' => 'missing_agent_identity'];
        }

        if ($stdin === '') {
            return ['exit_code' => 64, 'stdout' => '', 'stderr' => 'missing_envelope_payload'];
        }

        $decoded = json_decode($stdin, true);
        if (!is_array($decoded)) {
            return ['exit_code' => 65, 'stdout' => '', 'stderr' => 'malformed_request_body'];
        }

        try {
            $request = new AgentRequest($identity, $decoded);
        } catch (InvalidTransportInput $e) {
            return ['exit_code' => 64, 'stdout' => '', 'stderr' => $e->getMessage()];
        }

        try {
            $receipt = $this->entryPoint->accept($request);
        } catch (EnvelopeRejected $e) {
            return ['exit_code' => 65, 'stdout' => '', 'stderr' => $e->reasonCode()];
        } catch (IngressRejected $e) {
            return ['exit_code' => 77, 'stdout' => '', 'stderr' => $e->reasonCode()];
        } catch (HandoffRejected $e) {
            return ['exit_code' => 65, 'stdout' => '', 'stderr' => $e->reasonCode()];
        } catch (LandingRejected $e) {
            return ['exit_code' => 65, 'stdout' => '', 'stderr' => $e->reasonCode()];
        }

        $line = sprintf(
            'landed: %s/%s @ %s',
            $receipt->tenant->value,
            $receipt->envelopeId,
            $receipt->landedAt->format(\DateTimeInterface::ATOM),
        );
        return ['exit_code' => 0, 'stdout' => $line, 'stderr' => ''];
    }
}

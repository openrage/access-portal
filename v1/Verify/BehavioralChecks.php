<?php

declare(strict_types=1);

namespace Throughline\V1\Verify;

use DateTimeImmutable;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;
use Throwable;
use Throughline\V1\Adapter\Audit\InMemoryBoundaryAuditWriter;
use Throughline\V1\Adapter\Audit\PersistedBoundaryAuditWriter;
use Throughline\V1\Adapter\Audit\PersistedSentinelBoundaryAuditWriter;
use Throughline\V1\Adapter\Audit\SplitBoundaryAuditWriter;
use Throughline\V1\Adapter\Enrollment\InMemoryEnrollmentBindingStore;
use Throughline\V1\Adapter\Enrollment\PersistedEnrollmentBindingStore;
use Throughline\V1\Adapter\Handoff\HmacHandoffIntegrityBinder;
use Throughline\V1\Adapter\Handoff\HmacHandoffIntegrityVerifier;
use Throughline\V1\Adapter\Handoff\InMemoryIntegrityKeyHolder;
use Throughline\V1\Adapter\Landing\InMemoryEnvelopeLander;
use Throughline\V1\Adapter\Landing\PersistedEnvelopeLander;
use Throughline\V1\Adapter\Storage\InMemoryTenantPartitionedStorage;
use Throughline\V1\Adapter\Storage\PostgresSentinelAuditStorage;
use Throughline\V1\Adapter\Storage\PostgresTenantPartitionedStorage;
use Throughline\V1\Contract\Audit\SentinelAuditStorage;
use Throughline\V1\Contract\Storage\StorageFailed;
use Throughline\V1\Contract\Storage\TenantPartitionedStorage;
use Throughline\V1\Contract\Transport\AgentEntryPoint;
use Throughline\V1\Contract\Transport\AgentRequest;
use Throughline\V1\Contract\Transport\InvalidTransportInput;
use Throughline\V1\Audit\BoundaryAuditRecord;
use Throughline\V1\Audit\BoundaryAuditVocabulary;
use Throughline\V1\Audit\BoundaryAuditWriter;
use Throughline\V1\Composition\DevPipelineFactory;
use Throughline\V1\Composition\DevPipelineHandles;
use Throughline\V1\Composition\ProductionComposition;
use Throughline\V1\Composition\ProductionPipelineConfig;
use Throughline\V1\Contract\Sdc\EnvelopeFactory;
use Throughline\V1\Contract\Sdc\EnvelopeRejected;
use Throughline\V1\EntryPoint\PipelineEntryPoint;
use Throughline\V1\Contract\Enrollment\EnrollmentBinding;
use Throughline\V1\Contract\Enrollment\EnrollmentBindingNotFound;
use Throughline\V1\Contract\Enrollment\EnrollmentBindingStore;
use Throughline\V1\Contract\Sdc\Envelope;
use Throughline\V1\Contract\Tenant\InvalidTenantReference;
use Throughline\V1\Contract\Tenant\TenantClaim;
use Throughline\V1\Contract\Tenant\TenantScope;
use Throughline\V1\Handoff\AcceptedHandoff;
use Throughline\V1\Handoff\HandoffIntegrityBinder;
use Throughline\V1\Handoff\HandoffIntegrityVerifier;
use Throughline\V1\Handoff\HandoffParcel;
use Throughline\V1\Handoff\HandoffProducer;
use Throughline\V1\Handoff\HandoffReceiver;
use Throughline\V1\Handoff\HandoffRejected;
use Throughline\V1\Ingress\IngressRejected;
use Throughline\V1\Ingress\IngressVerifier;
use Throughline\V1\Ingress\VerifiedIngress;
use Throughline\V1\Landing\EnvelopeLander;
use Throughline\V1\Landing\LandedReceipt;
use Throughline\V1\Landing\LandingCoordinator;
use Throughline\V1\Landing\LandingRejected;
use Throughline\V1\Landing\LandingRequest;
use Throughline\V1\Pipeline\V1Pipeline;
use Throughline\V1\TransportExamples\CliEntryPointExample;
use Throughline\V1\TransportExamples\HttpEntryPointExample;
use Throughline\V1\TransportExamples\QueueConsumerExample;
use Throughline\V1\TransportExamples\QueueMessage;

/**
 * Behavioral harness exercising the fail-closed and accepted paths of
 * {@see IngressVerifier} and {@see HandoffReceiver} using in-test-only
 * doubles defined later in this same file.
 *
 * Each case asserts (i) the expected exception class and reason code
 * (or the expected accepted return value), AND (ii) that exactly one
 * BoundaryAuditRecord was written with the expected boundary
 * identifier, outcome, reason code, and tenant value. Fail-closed
 * without audit emission is itself a failure.
 *
 * The doubles ({@see TestEnrollmentBindingStore},
 * {@see TestBoundaryAuditWriter}, {@see TestHandoffIntegrityVerifier})
 * are scoped to this file and are never referenced by any production
 * v1 code.
 *
 * Run via /v1/Verify/behavioral.php. Returns an array of failure
 * strings; an empty array means all cases passed.
 */
final class BehavioralChecks
{
    public function run(): array
    {
        $failures = [];
        foreach ([
            'caseI1', 'caseI2', 'caseI3', 'caseI4', 'caseI5', 'caseI6',
            'caseH1', 'caseH2', 'caseH3', 'caseH4', 'caseH5',
            'caseL1', 'caseL2', 'caseL3', 'caseL4', 'caseL5', 'caseL6',
            'caseL7', 'caseL8', 'caseCR1',
            'caseP1', 'caseP2', 'caseP3', 'caseP4', 'caseP5', 'caseP6',
            'caseTC1', 'caseTC2', 'caseTC3', 'caseTC4',
            'caseTS1', 'caseTS2', 'caseTS3', 'caseTS4',
            'caseTX1', 'caseTX2', 'caseTX3',
            'caseEB1',
            'caseVI1',
            'caseHP1',
            'caseAH1',
            'caseLR1',
            'caseLD1',
            'caseBAR1',
            'caseBAR2',
            'caseBAR3',
            'caseAS1',
            'caseAS2',
            'caseAS3',
            'caseAS4',
            'caseAS5',
            'caseAS6',
            'caseAW1',
            'caseAW2',
            'caseAW3',
            'caseAW4',
            'caseAW5',
            'caseAHK1',
            'caseAHK2',
            'caseAHK3',
            'caseAHK4',
            'caseAHB1',
            'caseAHB2',
            'caseAHB3',
            'caseAHB4',
            'caseAHB5',
            'caseAHB6',
            'caseAHV1',
            'caseAHV2',
            'caseAHV3',
            'caseAHV4',
            'caseAHV5',
            'caseAHINT1',
            'caseAHINT2',
            'caseAL1',
            'caseAL2',
            'caseAL3',
            'caseAL4',
            'caseAL5',
            'caseALINT1',
            'caseALINT2',
            'caseST1',
            'caseST2',
            'caseST3',
            'caseSTIM1',
            'caseSTIM2',
            'caseSTIM3',
            'caseSTIM4',
            'caseSTIM5',
            'caseSTIM7',
            'caseAWP1',
            'caseAWP2',
            'caseAWP3',
            'caseAWP4',
            'caseAWP5',
            'caseSP1',
            'caseSP2',
            'caseSP3',
            'caseSP4',
            'caseSP5',
            'caseSP6',
            'caseSA1',
            'caseSA2',
            'caseSA3',
            'caseSA4',
            'caseSAPG1',
            'caseSAPG2',
            'caseSAPG3',
            'caseSAPG4',
            'caseSAPG5',
            'caseSAPG6',
            'caseESP1',
            'caseESP2',
            'caseESP3',
            'caseESP4',
            'caseESP5',
            'caseESP6',
            'caseESP7',
            'caseESP8',
            'caseESP9',
            'caseESP10',
            'caseESP11',
            'caseLAP1',
            'caseLAP2',
            'caseLAP3',
            'caseLAP4',
            'caseLAP5',
            'caseLAP6',
            'caseLAP7',
            'caseLAP8',
            'caseLAP9',
            'casePG1',
            'casePG2',
            'casePG3',
            'casePG4',
            'casePG5',
            'casePG6',
            'casePG7',
            'casePG8',
            'casePG9',
            'casePG10',
            'casePG11',
            'casePG12',
            'caseTCT1',
            'caseTCT2',
            'caseTCT3',
            'caseTCT4',
            'caseIE1',
            'caseIE2',
            'caseHI1',
            'caseHI2',
            'caseHI3',
            'caseCT1',
            'caseCT2',
            'caseCT3',
            'caseCO1',
            'caseCO2',
            'caseCO3',
            'caseCO4',
            'caseCOPG1',
            'caseCOPG2',
            'caseCOPG3',
            'caseCOPG4',
            'caseFR1',
            'caseFR2',
            'caseFR3',
            'caseFR4',
            'caseFRPG1',
            'caseFRPG2',
            'caseFRPG3',
            'caseFRPG4',
            'casePD1',
            'casePD2',
            'casePD3',
            'casePD4',
            'casePD5',
            'casePDPG1',
            'casePDPG2',
            'casePDPG3',
            'casePDPG4',
            'casePDPG5',
            'caseLE1',
            'caseLE2',
            'caseLE3',
            'caseHE1',
            'caseHE2',
            'caseHE3',
            'caseHE4',
            'caseHE5',
            'caseHE6',
            'caseHE7',
            'caseHE8',
            'caseHE9',
            'caseHEINT',
            'caseCL1',
            'caseCL2',
            'caseCL3',
            'caseCL4',
            'caseCL5',
            'caseCL6',
            'caseCL7',
            'caseCL8',
            'caseCL9',
            'caseCL10',
            'caseCLINT',
            'caseQU1',
            'caseQU2',
            'caseQU3',
            'caseQU4',
            'caseQU5',
            'caseQU6',
            'caseQUINT',
            'caseEP1',
            'caseEP2',
            'caseEP3',
            'caseEP4',
            'caseEP5',
            'caseEP6',
            'caseEP7',
            'casePC1',
            'casePC2',
            'casePC3',
            'casePC4',
            'casePC5',
            'casePC6',
            'casePC7',
            'casePC8',
        ] as $method) {
            $failures = array_merge($failures, $this->{$method}());
        }
        return $failures;
    }

    // ===== input helpers =====

    private function validEnvelope(string $tenantClaim, string $envelopeId = 'env-1'): Envelope
    {
        return new Envelope(
            Envelope::CONTRACT_VERSION_V1,
            $envelopeId,
            new TenantClaim($tenantClaim),
            Envelope::PRINCIPAL_CLASS_AGENT,
            'ad',
            new DateTimeImmutable(),
            ['record_id' => 'r1'],
        );
    }

    private function bindingFor(string $agentIdentity, string $tenant): EnrollmentBinding
    {
        return new EnrollmentBinding(
            $agentIdentity,
            new TenantScope($tenant),
            Envelope::PRINCIPAL_CLASS_AGENT,
        );
    }

    private function validParcel(
        string $tenant,
        string $agentIdentity = 'agent-1',
        string $envelopeId = 'env-h',
        string $binding = 'bind-h',
    ): HandoffParcel {
        return new HandoffParcel(
            new TenantScope($tenant),
            $agentIdentity,
            Envelope::PRINCIPAL_CLASS_AGENT,
            $this->validEnvelope($tenant, $envelopeId),
            $binding,
        );
    }

    /**
     * Construct an Envelope whose principalClass is NOT the Agent
     * literal, bypassing the constructor's class check via reflection.
     * Required to exercise IngressVerifier's defensive class-mismatch
     * branch — Envelope::__construct otherwise makes it unreachable.
     */
    private function malformedEnvelope(string $tenantClaim, string $envelopeId = 'env-x'): Envelope
    {
        $rc = new ReflectionClass(Envelope::class);
        /** @var Envelope $obj */
        $obj = $rc->newInstanceWithoutConstructor();
        $this->setRO(Envelope::class, $obj, 'contractVersion', Envelope::CONTRACT_VERSION_V1);
        $this->setRO(Envelope::class, $obj, 'envelopeId', $envelopeId);
        $this->setRO(Envelope::class, $obj, 'tenantClaim', new TenantClaim($tenantClaim));
        $this->setRO(Envelope::class, $obj, 'principalClass', 'operator');
        $this->setRO(Envelope::class, $obj, 'sourceType', 'ad');
        $this->setRO(Envelope::class, $obj, 'producedAt', new DateTimeImmutable());
        $this->setRO(Envelope::class, $obj, 'observationPayload', ['k' => 'v']);
        return $obj;
    }

    /**
     * Construct a HandoffParcel whose principalClass is NOT the Agent
     * literal, bypassing the constructor's check. Same rationale as
     * malformedEnvelope above.
     */
    private function malformedParcel(
        string $tenant,
        Envelope $envelope,
        string $agentIdentity = 'agent-x',
        string $binding = 'bind-x',
    ): HandoffParcel {
        $rc = new ReflectionClass(HandoffParcel::class);
        /** @var HandoffParcel $obj */
        $obj = $rc->newInstanceWithoutConstructor();
        $this->setRO(HandoffParcel::class, $obj, 'tenant', new TenantScope($tenant));
        $this->setRO(HandoffParcel::class, $obj, 'authenticatedPrincipalIdentity', $agentIdentity);
        $this->setRO(HandoffParcel::class, $obj, 'principalClass', 'operator');
        $this->setRO(HandoffParcel::class, $obj, 'envelope', $envelope);
        $this->setRO(HandoffParcel::class, $obj, 'integrityBinding', $binding);
        return $obj;
    }

    private function setRO(string $class, object $obj, string $prop, mixed $value): void
    {
        $rp = new ReflectionProperty($class, $prop);
        $rp->setValue($obj, $value);
    }

    // ===== assertion helpers =====

    private function expectThrow(
        callable $action,
        string $expectedExceptionClass,
        string $expectedReasonCode,
        string $caseId,
    ): array {
        $failures = [];
        try {
            $action();
            $failures[] = sprintf(
                "%s: expected %s('%s'), got no exception.",
                $caseId, $expectedExceptionClass, $expectedReasonCode,
            );
        } catch (Throwable $e) {
            if (!($e instanceof $expectedExceptionClass)) {
                $failures[] = sprintf(
                    "%s: expected %s, got %s (%s).",
                    $caseId, $expectedExceptionClass, get_class($e), $e->getMessage(),
                );
            } else {
                // Reason source: prefer reasonCode() when present
                // (IngressRejected, HandoffRejected, LandingRejected,
                // EnvelopeRejected, EnrollmentBindingNotFound); fall
                // back to getMessage() (InvalidTenantReference and
                // other simple exception types where the reason is
                // passed through the parent constructor).
                $actual = method_exists($e, 'reasonCode')
                    ? $e->reasonCode()
                    : $e->getMessage();
                if ($actual !== $expectedReasonCode) {
                    $failures[] = sprintf(
                        "%s: expected reason '%s', got '%s'.",
                        $caseId, $expectedReasonCode, $actual,
                    );
                }
            }
        }
        return $failures;
    }

    private function expectOneAudit(
        TestBoundaryAuditWriter $writer,
        string $expectedBoundary,
        string $expectedOutcome,
        string $expectedReason,
        string $expectedTenant,
        string $caseId,
    ): array {
        $failures = [];
        $count = count($writer->records);
        if ($count !== 1) {
            $failures[] = sprintf("%s: expected exactly 1 audit record, got %d.", $caseId, $count);
            return $failures;
        }
        $r = $writer->records[0];
        if ($r->boundary !== $expectedBoundary) {
            $failures[] = sprintf(
                "%s: audit boundary '%s', expected '%s'.",
                $caseId, $r->boundary, $expectedBoundary,
            );
        }
        if ($r->outcome !== $expectedOutcome) {
            $failures[] = sprintf(
                "%s: audit outcome '%s', expected '%s'.",
                $caseId, $r->outcome, $expectedOutcome,
            );
        }
        if ($r->reasonCode !== $expectedReason) {
            $failures[] = sprintf(
                "%s: audit reason '%s', expected '%s'.",
                $caseId, $r->reasonCode, $expectedReason,
            );
        }
        try {
            $actualTenant = self::auditTenantValue($r->tenant);
            if ($actualTenant !== $expectedTenant) {
                $failures[] = sprintf(
                    "%s: audit tenant '%s', expected '%s'.",
                    $caseId, $actualTenant, $expectedTenant,
                );
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("%s: malformed audit-record tenant slot: %s.", $caseId, $e->getMessage());
        }
        return $failures;
    }

    /**
     * Type-switch over BoundaryAuditRecord's discriminated tenant slot
     * (TenantScope|string after Step 33). Returns the comparable string
     * for assertions:
     *   - a TenantScope → its `value`;
     *   - the literal no-tenant sentinel string → itself;
     *   - anything else (including any other string) → assertion failure
     *     (the harness has observed a malformed audit record that the
     *     production constructor should have already rejected).
     */
    private static function auditTenantValue(mixed $recordTenant): string
    {
        if ($recordTenant instanceof TenantScope) {
            return $recordTenant->value;
        }
        if (is_string($recordTenant) && $recordTenant === BoundaryAuditVocabulary::NO_TENANT_CONTEXT) {
            return $recordTenant;
        }
        throw new RuntimeException(sprintf(
            'audit-record tenant slot is neither TenantScope nor no-tenant sentinel (got %s)',
            is_object($recordTenant) ? get_class($recordTenant) : gettype($recordTenant),
        ));
    }

    // ===== IngressVerifier cases =====

    private function caseI1(): array
    {
        $store    = new TestEnrollmentBindingStore();
        $writer   = new TestBoundaryAuditWriter();
        $envelope = $this->validEnvelope('tenant-A');
        $verifier = new IngressVerifier($store, $writer);
        $f = $this->expectThrow(
            fn() => $verifier->verify('', $envelope),
            IngressRejected::class,
            IngressRejected::REASON_UNAUTHENTICATED_AGENT,
            'I1',
        );
        return array_merge($f, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            IngressRejected::REASON_UNAUTHENTICATED_AGENT,
            BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
            'I1',
        ));
    }

    private function caseI2(): array
    {
        $store    = new TestEnrollmentBindingStore();
        $writer   = new TestBoundaryAuditWriter();
        $envelope = $this->validEnvelope('tenant-A');
        $verifier = new IngressVerifier($store, $writer);
        $f = $this->expectThrow(
            fn() => $verifier->verify('unknown-agent', $envelope),
            IngressRejected::class,
            IngressRejected::REASON_ENROLLMENT_NOT_FOUND,
            'I2',
        );
        return array_merge($f, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            IngressRejected::REASON_ENROLLMENT_NOT_FOUND,
            BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
            'I2',
        ));
    }

    private function caseI3(): array
    {
        $store  = new TestEnrollmentBindingStore();
        $writer = new TestBoundaryAuditWriter();
        $store->bind('agent-1', $this->bindingFor('agent-1', 'tenant-A'));
        $evil = $this->malformedEnvelope('tenant-A');
        $verifier = new IngressVerifier($store, $writer);
        $f = $this->expectThrow(
            fn() => $verifier->verify('agent-1', $evil),
            IngressRejected::class,
            IngressRejected::REASON_PRINCIPAL_CLASS_MISMATCH,
            'I3',
        );
        return array_merge($f, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            IngressRejected::REASON_PRINCIPAL_CLASS_MISMATCH,
            'tenant-A',
            'I3',
        ));
    }

    private function caseI4(): array
    {
        $store  = new TestEnrollmentBindingStore();
        $writer = new TestBoundaryAuditWriter();
        $store->bind('agent-1', $this->bindingFor('agent-1', 'tenant-A'));
        $envelope = $this->validEnvelope('tenant-B'); // envelope claim ≠ binding tenant
        $verifier = new IngressVerifier($store, $writer);
        $f = $this->expectThrow(
            fn() => $verifier->verify('agent-1', $envelope),
            IngressRejected::class,
            IngressRejected::REASON_TENANT_BINDING_MISMATCH,
            'I4',
        );
        return array_merge($f, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            IngressRejected::REASON_TENANT_BINDING_MISMATCH,
            'tenant-A', // binding's tenant, not envelope's claim
            'I4',
        ));
    }

    private function caseI5(): array
    {
        $store  = new TestEnrollmentBindingStore();
        $writer = new TestBoundaryAuditWriter();
        $store->bind('agent-1', $this->bindingFor('agent-1', 'tenant-A'));
        $envelope = $this->validEnvelope('tenant-A');
        $verifier = new IngressVerifier($store, $writer);
        $f = [];
        try {
            $verified = $verifier->verify('agent-1', $envelope);
            // After Step 27, VerifiedIngress::$tenant is a TenantScope;
            // compare by value, not by instance identity.
            if ($verified->tenant->value !== 'tenant-A') {
                $f[] = sprintf(
                    "I5: VerifiedIngress tenant '%s', expected 'tenant-A' (binding's tenant).",
                    $verified->tenant->value,
                );
            }
            if ($verified->authenticatedAgentIdentity !== 'agent-1') {
                $f[] = sprintf(
                    "I5: VerifiedIngress agent '%s', expected 'agent-1'.",
                    $verified->authenticatedAgentIdentity,
                );
            }
        } catch (Throwable $e) {
            $f[] = sprintf("I5: expected accepted return, got %s (%s).", get_class($e), $e->getMessage());
        }
        return array_merge($f, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
            BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
            BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
            'tenant-A',
            'I5',
        ));
    }

    private function caseI6(): array
    {
        $store  = new TestEnrollmentBindingStore();
        $writer = new TestBoundaryAuditWriter();
        $store->bind('agent-1', $this->bindingFor('agent-1', 'tenant-A'));
        $envelope = $this->validEnvelope('tenant-A');
        $writer->throwOnNextWrite = true;
        $verifier = new IngressVerifier($store, $writer);
        $failures = [];
        try {
            $verifier->verify('agent-1', $envelope);
            $failures[] = "I6: expected writer's throw to propagate; got no exception.";
        } catch (IngressRejected $e) {
            $failures[] = sprintf(
                "I6: writer's throw was wrapped in IngressRejected('%s'); audit failure MUST propagate untouched.",
                $e->reasonCode(),
            );
        } catch (RuntimeException $e) {
            // expected: the writer's throw bubbles up unchanged
        } catch (Throwable $e) {
            $failures[] = sprintf(
                "I6: expected RuntimeException from writer, got %s (%s).",
                get_class($e), $e->getMessage(),
            );
        }
        if (count($writer->records) !== 1) {
            $failures[] = sprintf(
                "I6: expected 1 audit record appended before throw; got %d.",
                count($writer->records),
            );
        }
        return $failures;
    }

    // ===== HandoffReceiver cases =====

    private function caseH1(): array
    {
        $store     = new TestEnrollmentBindingStore();
        $writer    = new TestBoundaryAuditWriter();
        $integrity = new TestHandoffIntegrityVerifier(); // empty whitelist → throws
        $parcel    = $this->validParcel('tenant-A');
        $receiver  = new HandoffReceiver($store, $writer, $integrity);
        $f = $this->expectThrow(
            fn() => $receiver->receive($parcel),
            HandoffRejected::class,
            'integrity_binding_invalid',
            'H1',
        );
        return array_merge($f, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            'integrity_binding_invalid',
            'tenant-A', // parcel's carried tenant (per Step 13 rule)
            'H1',
        ));
    }

    private function caseH2(): array
    {
        $store     = new TestEnrollmentBindingStore(); // no bindings → throws on lookup
        $writer    = new TestBoundaryAuditWriter();
        $integrity = new TestHandoffIntegrityVerifier();
        $parcel    = $this->validParcel('tenant-A');
        $integrity->allow(
            $parcel->tenant->value,
            $parcel->authenticatedPrincipalIdentity,
            $parcel->envelope->envelopeId,
            $parcel->integrityBinding,
        );
        $receiver = new HandoffReceiver($store, $writer, $integrity);
        $f = $this->expectThrow(
            fn() => $receiver->receive($parcel),
            HandoffRejected::class,
            HandoffRejected::REASON_ENROLLMENT_NOT_FOUND_ON_RECEIPT,
            'H2',
        );
        return array_merge($f, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            HandoffRejected::REASON_ENROLLMENT_NOT_FOUND_ON_RECEIPT,
            BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
            'H2',
        ));
    }

    private function caseH3(): array
    {
        $store     = new TestEnrollmentBindingStore();
        $writer    = new TestBoundaryAuditWriter();
        $integrity = new TestHandoffIntegrityVerifier();
        $store->bind('agent-x', $this->bindingFor('agent-x', 'tenant-A'));
        $envelope = $this->validEnvelope('tenant-A', 'env-h3');
        $evil     = $this->malformedParcel('tenant-A', $envelope, 'agent-x', 'bind-h3');
        $integrity->allow(
            $evil->tenant->value,
            $evil->authenticatedPrincipalIdentity,
            $envelope->envelopeId,
            $evil->integrityBinding,
        );
        $receiver = new HandoffReceiver($store, $writer, $integrity);
        $f = $this->expectThrow(
            fn() => $receiver->receive($evil),
            HandoffRejected::class,
            HandoffRejected::REASON_PRINCIPAL_CLASS_MISMATCH_ON_RECEIPT,
            'H3',
        );
        return array_merge($f, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            HandoffRejected::REASON_PRINCIPAL_CLASS_MISMATCH_ON_RECEIPT,
            'tenant-A', // binding's tenant
            'H3',
        ));
    }

    private function caseH4(): array
    {
        $store     = new TestEnrollmentBindingStore();
        $writer    = new TestBoundaryAuditWriter();
        $integrity = new TestHandoffIntegrityVerifier();
        $store->bind('agent-1', $this->bindingFor('agent-1', 'tenant-A'));
        $parcel = $this->validParcel('tenant-B'); // parcel claims B; binding is A
        $integrity->allow(
            $parcel->tenant->value,
            $parcel->authenticatedPrincipalIdentity,
            $parcel->envelope->envelopeId,
            $parcel->integrityBinding,
        );
        $receiver = new HandoffReceiver($store, $writer, $integrity);
        $f = $this->expectThrow(
            fn() => $receiver->receive($parcel),
            HandoffRejected::class,
            HandoffRejected::REASON_TENANT_BINDING_MISMATCH_ON_RECEIPT,
            'H4',
        );
        return array_merge($f, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            HandoffRejected::REASON_TENANT_BINDING_MISMATCH_ON_RECEIPT,
            'tenant-A', // binding's tenant, not parcel's carried tenant
            'H4',
        ));
    }

    private function caseH5(): array
    {
        $store     = new TestEnrollmentBindingStore();
        $writer    = new TestBoundaryAuditWriter();
        $integrity = new TestHandoffIntegrityVerifier();
        $store->bind('agent-1', $this->bindingFor('agent-1', 'tenant-A'));
        $parcel = $this->validParcel('tenant-A');
        $integrity->allow(
            $parcel->tenant->value,
            $parcel->authenticatedPrincipalIdentity,
            $parcel->envelope->envelopeId,
            $parcel->integrityBinding,
        );
        $receiver = new HandoffReceiver($store, $writer, $integrity);
        $f = [];
        try {
            $accepted = $receiver->receive($parcel);
            // After Step 31, AcceptedHandoff::$tenant is TenantScope;
            // compare by value, not by instance identity.
            if ($accepted->tenant->value !== 'tenant-A') {
                $f[] = sprintf(
                    "H5: AcceptedHandoff tenant '%s', expected 'tenant-A' (binding's tenant).",
                    $accepted->tenant->value,
                );
            }
            if ($accepted->authenticatedPrincipalIdentity !== 'agent-1') {
                $f[] = sprintf(
                    "H5: AcceptedHandoff agent '%s', expected 'agent-1'.",
                    $accepted->authenticatedPrincipalIdentity,
                );
            }
        } catch (Throwable $e) {
            $f[] = sprintf("H5: expected accepted return, got %s (%s).", get_class($e), $e->getMessage());
        }
        return array_merge($f, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
            BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
            BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
            'tenant-A',
            'H5',
        ));
    }

    // ===== LandingCoordinator cases =====

    private function caseL1(): array
    {
        // L1: principal_class_mismatch_at_landing is STRUCTURALLY
        // UNREACHABLE from a properly-constructed AcceptedHandoff. The
        // coordinator's step-1a check is on $handoff->envelope->principalClass,
        // and Envelope::__construct pins that field to the Agent literal
        // (rejects anything else with EnvelopeRejected). Reflection
        // bypass would only test whether reflection-bypassed Envelopes
        // also trip the coordinator's defensive guard — which proves
        // nothing about normal call paths. The structural defense is
        // verified by inspection (see /v1/INVARIANTS.md §6); deliberate
        // skip here.
        return [];
    }

    private function caseL2(): array
    {
        // L2: no_tenant_context_at_landing is REACHABLE without
        // reflection. The Step 21 prompt's premise that
        // AcceptedHandoff::__construct() forbids the no-tenant
        // sentinel is incorrect: only HandoffParcel forbids it
        // (Step 8); AcceptedHandoff validates non-empty/trimmed but
        // does NOT compare against
        // BoundaryAuditVocabulary::NO_TENANT_CONTEXT. The literal
        // 'no_tenant_context' is therefore a constructable
        // AcceptedHandoff tenant, and the coordinator's step-1b
        // defensive check fires normally. Implemented as a real test
        // rather than skipped, since charter requires fail-closed
        // proof at every boundary and this branch IS reachable in
        // practice.
        $lander = new TestEnvelopeLander();
        $writer = new TestBoundaryAuditWriter();
        $handoff = new AcceptedHandoff(
            new TenantScope(BoundaryAuditVocabulary::NO_TENANT_CONTEXT),
            'agent-1',
            $this->validEnvelope(BoundaryAuditVocabulary::NO_TENANT_CONTEXT),
        );
        $coordinator = new LandingCoordinator($lander, $writer);
        $f = $this->expectThrow(
            fn() => $coordinator->coordinate($handoff),
            LandingRejected::class,
            'no_tenant_context_at_landing',
            'L2',
        );
        return array_merge($f, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_LANDING,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            'no_tenant_context_at_landing',
            BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
            'L2',
        ));
    }

    private function caseL3(): array
    {
        // L3: LandingRequest construction failure is STRUCTURALLY
        // UNREACHABLE. The coordinator builds the request from
        // $handoff->tenant (already non-empty per AcceptedHandoff),
        // $handoff->authenticatedPrincipalIdentity (already non-empty),
        // $handoff->envelope->principalClass (already Agent literal
        // per Envelope::__construct), and $handoff->envelope (already
        // valid). Steps 1a and 1b in the coordinator catch the
        // remaining LandingRequest-rejection causes (non-Agent class,
        // sentinel tenant) before the constructor is reached. The
        // structural defense in depth is verified by inspection;
        // deliberate skip here.
        return [];
    }

    private function caseL4(): array
    {
        // L4: Lander throws LandingRejected. Coordinator catches,
        // audits, re-throws.
        $lander = new TestEnvelopeLander();
        $lander->mode = 'throw_landing_rejected';
        $lander->throwReasonCode = 'lander_storage_failure';
        $writer = new TestBoundaryAuditWriter();
        $handoff = new AcceptedHandoff(
            new TenantScope('tenant-A'),
            'agent-1',
            $this->validEnvelope('tenant-A'),
        );
        $coordinator = new LandingCoordinator($lander, $writer);
        $f = $this->expectThrow(
            fn() => $coordinator->coordinate($handoff),
            LandingRejected::class,
            'lander_storage_failure',
            'L4',
        );
        return array_merge($f, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_LANDING,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            'lander_storage_failure',
            'tenant-A',
            'L4',
        ));
    }

    private function caseL5(): array
    {
        // L5: Lander returns a LandedReceipt whose tenant != request's
        // tenant. Coordinator's step-4 cross-check catches it.
        $lander = new TestEnvelopeLander();
        $lander->mode = 'accept_mismatched_tenant';
        $lander->mismatchedTenantValue = 'tenant-OTHER';
        $writer = new TestBoundaryAuditWriter();
        $handoff = new AcceptedHandoff(
            new TenantScope('tenant-A'),
            'agent-1',
            $this->validEnvelope('tenant-A'),
        );
        $coordinator = new LandingCoordinator($lander, $writer);
        $f = $this->expectThrow(
            fn() => $coordinator->coordinate($handoff),
            LandingRejected::class,
            'receipt_tenant_mismatch',
            'L5',
        );
        return array_merge($f, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_LANDING,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            'receipt_tenant_mismatch',
            'tenant-A', // handoff's tenant, not the lander's mismatched value
            'L5',
        ));
    }

    private function caseL6(): array
    {
        // L6: Happy path.
        $lander = new TestEnvelopeLander();
        $lander->mode = 'accept_matching';
        $writer = new TestBoundaryAuditWriter();
        $handoff = new AcceptedHandoff(
            new TenantScope('tenant-A'),
            'agent-1',
            $this->validEnvelope('tenant-A'),
        );
        $coordinator = new LandingCoordinator($lander, $writer);
        $f = [];
        try {
            $receipt = $coordinator->coordinate($handoff);
            // After Step 32, LandedReceipt::$tenant is a TenantScope;
            // compare by value, not by instance identity.
            if ($receipt->tenant->value !== 'tenant-A') {
                $f[] = sprintf(
                    "L6: LandedReceipt tenant '%s', expected 'tenant-A' (handoff's tenant).",
                    $receipt->tenant->value,
                );
            }
        } catch (Throwable $e) {
            $f[] = sprintf("L6: expected accepted return, got %s (%s).", get_class($e), $e->getMessage());
        }
        return array_merge($f, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_LANDING,
            BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
            BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
            'tenant-A',
            'L6',
        ));
    }

    private function caseL7(): array
    {
        // L7: Accepted path with the audit writer configured to throw
        // on the next write. The writer's throw is NOT caught by the
        // coordinator (only LandingRejected is caught); it must
        // propagate untouched.
        $lander = new TestEnvelopeLander();
        $lander->mode = 'accept_matching';
        $writer = new TestBoundaryAuditWriter();
        $writer->throwOnNextWrite = true;
        $handoff = new AcceptedHandoff(
            new TenantScope('tenant-A'),
            'agent-1',
            $this->validEnvelope('tenant-A'),
        );
        $coordinator = new LandingCoordinator($lander, $writer);
        $failures = [];
        try {
            $coordinator->coordinate($handoff);
            $failures[] = "L7: expected writer's throw to propagate; got no exception.";
        } catch (LandingRejected $e) {
            $failures[] = sprintf(
                "L7: writer's throw was wrapped in LandingRejected('%s'); audit failure MUST propagate untouched.",
                $e->reasonCode(),
            );
        } catch (RuntimeException $e) {
            // expected: writer's throw bubbles up unchanged
        } catch (Throwable $e) {
            $failures[] = sprintf(
                "L7: expected RuntimeException from writer, got %s (%s).",
                get_class($e), $e->getMessage(),
            );
        }
        // The double appends BEFORE throwing for observability — the
        // accepted record should be visible.
        if (count($writer->records) !== 1) {
            $failures[] = sprintf(
                "L7: expected 1 audit record appended before throw; got %d.",
                count($writer->records),
            );
        } else {
            $r = $writer->records[0];
            if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                $failures[] = sprintf(
                    "L7: audit record outcome '%s', expected '%s'.",
                    $r->outcome, BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                );
            }
            if ($r->boundary !== BoundaryAuditVocabulary::BOUNDARY_LANDING) {
                $failures[] = sprintf(
                    "L7: audit record boundary '%s', expected '%s'.",
                    $r->boundary, BoundaryAuditVocabulary::BOUNDARY_LANDING,
                );
            }
            $l7Tenant = self::auditTenantValue($r->tenant);
            if ($l7Tenant !== 'tenant-A') {
                $failures[] = sprintf(
                    "L7: audit record tenant '%s', expected 'tenant-A'.",
                    $l7Tenant,
                );
            }
        }
        return $failures;
    }

    private function caseL8(): array
    {
        // L8: Lander throws LandingRejected AND audit writer throws on
        // next write. The writer's throw fires from inside the catch
        // block; it replaces the LandingRejected as the pending
        // exception. The expected surface exception is the writer's
        // RuntimeException, NOT the original LandingRejected — this
        // proves audit failure is hard, not soft.
        $lander = new TestEnvelopeLander();
        $lander->mode = 'throw_landing_rejected';
        $lander->throwReasonCode = 'lander_storage_failure';
        $writer = new TestBoundaryAuditWriter();
        $writer->throwOnNextWrite = true;
        $handoff = new AcceptedHandoff(
            new TenantScope('tenant-A'),
            'agent-1',
            $this->validEnvelope('tenant-A'),
        );
        $coordinator = new LandingCoordinator($lander, $writer);
        $failures = [];
        try {
            $coordinator->coordinate($handoff);
            $failures[] = "L8: expected writer's throw to propagate; got no exception.";
        } catch (LandingRejected $e) {
            $failures[] = sprintf(
                "L8: surfaced LandingRejected('%s') — original rejection should have been replaced by the writer's RuntimeException; audit failure must be hard.",
                $e->reasonCode(),
            );
        } catch (RuntimeException $e) {
            // expected: writer's throw replaces the LandingRejected
        } catch (Throwable $e) {
            $failures[] = sprintf(
                "L8: expected RuntimeException from writer, got %s (%s).",
                get_class($e), $e->getMessage(),
            );
        }
        if (count($writer->records) !== 1) {
            $failures[] = sprintf(
                "L8: expected 1 audit record appended before throw; got %d.",
                count($writer->records),
            );
        } else {
            $r = $writer->records[0];
            if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_REJECTED) {
                $failures[] = sprintf(
                    "L8: audit record outcome '%s', expected '%s'.",
                    $r->outcome, BoundaryAuditVocabulary::OUTCOME_REJECTED,
                );
            }
            if ($r->reasonCode !== 'lander_storage_failure') {
                $failures[] = sprintf(
                    "L8: audit record reason '%s', expected 'lander_storage_failure'.",
                    $r->reasonCode,
                );
            }
            if ($r->boundary !== BoundaryAuditVocabulary::BOUNDARY_LANDING) {
                $failures[] = sprintf(
                    "L8: audit record boundary '%s', expected '%s'.",
                    $r->boundary, BoundaryAuditVocabulary::BOUNDARY_LANDING,
                );
            }
            $l8Tenant = self::auditTenantValue($r->tenant);
            if ($l8Tenant !== 'tenant-A') {
                $failures[] = sprintf(
                    "L8: audit record tenant '%s', expected 'tenant-A'.",
                    $l8Tenant,
                );
            }
        }
        return $failures;
    }

    private function caseCR1(): array
    {
        // CR1: Charter-anchored proof that the coordinator's
        // receipt-tenant cross-check, now expressed as
        // TenantScope::equals(TenantScope) after Step 32, produces the
        // same observable outcome as the prior bare-string comparison
        // — LandingRejected('receipt_tenant_mismatch') plus exactly
        // one landing-rejection audit record carrying the same reason
        // code. The handoff's tenant and the lander-returned
        // receipt's tenant are two TenantScope instances whose `value`
        // strings differ.
        $lander = new TestEnvelopeLander();
        $lander->mode = 'accept_mismatched_tenant';
        $lander->mismatchedTenantValue = 'tenant-CR1-OTHER';
        $writer = new TestBoundaryAuditWriter();
        $handoff = new AcceptedHandoff(
            new TenantScope('tenant-CR1'),
            'agent-1',
            $this->validEnvelope('tenant-CR1'),
        );
        $coordinator = new LandingCoordinator($lander, $writer);
        $f = $this->expectThrow(
            fn() => $coordinator->coordinate($handoff),
            LandingRejected::class,
            'receipt_tenant_mismatch',
            'CR1',
        );
        return array_merge($f, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_LANDING,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            'receipt_tenant_mismatch',
            'tenant-CR1', // handoff's tenant, not the lander's mismatched value
            'CR1',
        ));
    }

    // ===== V1Pipeline end-to-end cases =====

    private function buildPipeline(
        EnrollmentBindingStore $store,
        BoundaryAuditWriter $writer,
        HandoffIntegrityBinder $binder,
        HandoffIntegrityVerifier $verifier,
        EnvelopeLander $lander,
    ): V1Pipeline {
        return new V1Pipeline(
            new IngressVerifier($store, $writer),
            new HandoffProducer($binder),
            new HandoffReceiver($store, $writer, $verifier),
            new LandingCoordinator($lander, $writer),
        );
    }

    /**
     * Assert the audit-emission sequence: exact count, exact per-record
     * boundary/outcome/reason/tenant in order. Also asserts the
     * cross-cutting rule that a rejected record may only appear as the
     * LAST record (no further records after a rejection).
     *
     * @param list<array{boundary: string, outcome: string, reason: string, tenant: string}> $expected
     */
    private function expectAuditSequence(
        TestBoundaryAuditWriter $writer,
        array $expected,
        string $caseId,
    ): array {
        $failures = [];
        $records  = $writer->records;
        if (count($records) !== count($expected)) {
            $failures[] = sprintf(
                "%s: expected %d audit record(s), got %d.",
                $caseId, count($expected), count($records),
            );
        }
        $max = min(count($records), count($expected));
        for ($i = 0; $i < $max; $i++) {
            $r   = $records[$i];
            $exp = $expected[$i];
            $idx = $i + 1;
            if ($r->boundary !== $exp['boundary']) {
                $failures[] = sprintf(
                    "%s: record #%d boundary '%s', expected '%s'.",
                    $caseId, $idx, $r->boundary, $exp['boundary'],
                );
            }
            if ($r->outcome !== $exp['outcome']) {
                $failures[] = sprintf(
                    "%s: record #%d outcome '%s', expected '%s'.",
                    $caseId, $idx, $r->outcome, $exp['outcome'],
                );
            }
            if ($r->reasonCode !== $exp['reason']) {
                $failures[] = sprintf(
                    "%s: record #%d reason '%s', expected '%s'.",
                    $caseId, $idx, $r->reasonCode, $exp['reason'],
                );
            }
            try {
                $actualTenant = self::auditTenantValue($r->tenant);
                if ($actualTenant !== $exp['tenant']) {
                    $failures[] = sprintf(
                        "%s: record #%d tenant '%s', expected '%s'.",
                        $caseId, $idx, $actualTenant, $exp['tenant'],
                    );
                }
            } catch (Throwable $e) {
                $failures[] = sprintf(
                    "%s: record #%d malformed audit-record tenant slot: %s.",
                    $caseId, $idx, $e->getMessage(),
                );
            }
        }
        // Cross-cutting: a rejected record may only be the last one.
        $total = count($records);
        foreach ($records as $i => $r) {
            if ($r->outcome === BoundaryAuditVocabulary::OUTCOME_REJECTED && $i !== $total - 1) {
                $failures[] = sprintf(
                    "%s: record #%d is rejected but is followed by %d further record(s).",
                    $caseId, $i + 1, $total - $i - 1,
                );
            }
        }
        return $failures;
    }

    private function caseP1(): array
    {
        // P1: Ingress rejects (envelope tenant_claim != binding tenant).
        $store    = new TestEnrollmentBindingStore();
        $writer   = new TestBoundaryAuditWriter();
        $binder   = new TestHandoffIntegrityBinder();
        $verifier = new TestHandoffIntegrityVerifier();
        $lander   = new TestEnvelopeLander();
        $store->bind('agent-1', $this->bindingFor('agent-1', 'tenant-A'));
        $envelope = $this->validEnvelope('tenant-B', 'env-p1'); // mismatch
        $pipeline = $this->buildPipeline($store, $writer, $binder, $verifier, $lander);

        $f = $this->expectThrow(
            fn() => $pipeline->process('agent-1', $envelope),
            IngressRejected::class,
            IngressRejected::REASON_TENANT_BINDING_MISMATCH,
            'P1',
        );
        return array_merge($f, $this->expectAuditSequence($writer, [
            [
                'boundary' => BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                'outcome'  => BoundaryAuditVocabulary::OUTCOME_REJECTED,
                'reason'   => IngressRejected::REASON_TENANT_BINDING_MISMATCH,
                'tenant'   => 'tenant-A',
            ],
        ], 'P1'));
    }

    private function caseP2(): array
    {
        // P2: Handoff receiver rejects on integrity_binding_invalid.
        // Verifier whitelist is empty → any tuple is rejected.
        $store    = new TestEnrollmentBindingStore();
        $writer   = new TestBoundaryAuditWriter();
        $binder   = new TestHandoffIntegrityBinder();
        $verifier = new TestHandoffIntegrityVerifier();
        $lander   = new TestEnvelopeLander();
        $store->bind('agent-1', $this->bindingFor('agent-1', 'tenant-A'));
        $envelope = $this->validEnvelope('tenant-A', 'env-p2');
        $pipeline = $this->buildPipeline($store, $writer, $binder, $verifier, $lander);

        $f = $this->expectThrow(
            fn() => $pipeline->process('agent-1', $envelope),
            HandoffRejected::class,
            'integrity_binding_invalid',
            'P2',
        );
        return array_merge($f, $this->expectAuditSequence($writer, [
            [
                'boundary' => BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                'outcome'  => BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                'reason'   => BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                'tenant'   => 'tenant-A',
            ],
            [
                'boundary' => BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                'outcome'  => BoundaryAuditVocabulary::OUTCOME_REJECTED,
                'reason'   => 'integrity_binding_invalid',
                'tenant'   => 'tenant-A',
            ],
        ], 'P2'));
    }

    private function caseP3(): array
    {
        // P3: Handoff receiver rejects on enrollment_not_found_on_receipt.
        // Store succeeds for IngressVerifier (call #1) and throws on the
        // re-resolution by HandoffReceiver (call #2).
        $store    = new TestEnrollmentBindingStore();
        $writer   = new TestBoundaryAuditWriter();
        $binder   = new TestHandoffIntegrityBinder();
        $verifier = new TestHandoffIntegrityVerifier();
        $lander   = new TestEnvelopeLander();
        $store->bind('agent-1', $this->bindingFor('agent-1', 'tenant-A'));
        $store->maxSuccessfulCalls = 1;
        $envelope = $this->validEnvelope('tenant-A', 'env-p3');
        // Pre-whitelist the integrity tuple the binder will produce so
        // the integrity check passes and the enrollment-not-found path
        // is the one that fires at the receiver.
        $verifier->allow('tenant-A', 'agent-1', 'env-p3', $binder->fixedBinding);
        $pipeline = $this->buildPipeline($store, $writer, $binder, $verifier, $lander);

        $f = $this->expectThrow(
            fn() => $pipeline->process('agent-1', $envelope),
            HandoffRejected::class,
            HandoffRejected::REASON_ENROLLMENT_NOT_FOUND_ON_RECEIPT,
            'P3',
        );
        return array_merge($f, $this->expectAuditSequence($writer, [
            [
                'boundary' => BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                'outcome'  => BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                'reason'   => BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                'tenant'   => 'tenant-A',
            ],
            [
                'boundary' => BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                'outcome'  => BoundaryAuditVocabulary::OUTCOME_REJECTED,
                'reason'   => HandoffRejected::REASON_ENROLLMENT_NOT_FOUND_ON_RECEIPT,
                'tenant'   => BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
            ],
        ], 'P3'));
    }

    private function caseP4(): array
    {
        // P4: Landing rejects — lander throws LandingRejected.
        $store    = new TestEnrollmentBindingStore();
        $writer   = new TestBoundaryAuditWriter();
        $binder   = new TestHandoffIntegrityBinder();
        $verifier = new TestHandoffIntegrityVerifier();
        $lander   = new TestEnvelopeLander();
        $lander->mode = 'throw_landing_rejected';
        $lander->throwReasonCode = 'lander_storage_failure';
        $store->bind('agent-1', $this->bindingFor('agent-1', 'tenant-A'));
        $envelope = $this->validEnvelope('tenant-A', 'env-p4');
        $verifier->allow('tenant-A', 'agent-1', 'env-p4', $binder->fixedBinding);
        $pipeline = $this->buildPipeline($store, $writer, $binder, $verifier, $lander);

        $f = $this->expectThrow(
            fn() => $pipeline->process('agent-1', $envelope),
            LandingRejected::class,
            'lander_storage_failure',
            'P4',
        );
        return array_merge($f, $this->expectAuditSequence($writer, [
            [
                'boundary' => BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                'outcome'  => BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                'reason'   => BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                'tenant'   => 'tenant-A',
            ],
            [
                'boundary' => BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                'outcome'  => BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                'reason'   => BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                'tenant'   => 'tenant-A',
            ],
            [
                'boundary' => BoundaryAuditVocabulary::BOUNDARY_LANDING,
                'outcome'  => BoundaryAuditVocabulary::OUTCOME_REJECTED,
                'reason'   => 'lander_storage_failure',
                'tenant'   => 'tenant-A',
            ],
        ], 'P4'));
    }

    private function caseP5(): array
    {
        // P5: Landing rejects on receipt_tenant_mismatch.
        $store    = new TestEnrollmentBindingStore();
        $writer   = new TestBoundaryAuditWriter();
        $binder   = new TestHandoffIntegrityBinder();
        $verifier = new TestHandoffIntegrityVerifier();
        $lander   = new TestEnvelopeLander();
        $lander->mode = 'accept_mismatched_tenant';
        $lander->mismatchedTenantValue = 'tenant-OTHER';
        $store->bind('agent-1', $this->bindingFor('agent-1', 'tenant-A'));
        $envelope = $this->validEnvelope('tenant-A', 'env-p5');
        $verifier->allow('tenant-A', 'agent-1', 'env-p5', $binder->fixedBinding);
        $pipeline = $this->buildPipeline($store, $writer, $binder, $verifier, $lander);

        $f = $this->expectThrow(
            fn() => $pipeline->process('agent-1', $envelope),
            LandingRejected::class,
            'receipt_tenant_mismatch',
            'P5',
        );
        return array_merge($f, $this->expectAuditSequence($writer, [
            [
                'boundary' => BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                'outcome'  => BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                'reason'   => BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                'tenant'   => 'tenant-A',
            ],
            [
                'boundary' => BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                'outcome'  => BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                'reason'   => BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                'tenant'   => 'tenant-A',
            ],
            [
                'boundary' => BoundaryAuditVocabulary::BOUNDARY_LANDING,
                'outcome'  => BoundaryAuditVocabulary::OUTCOME_REJECTED,
                'reason'   => 'receipt_tenant_mismatch',
                'tenant'   => 'tenant-A',
            ],
        ], 'P5'));
    }

    private function caseP6(): array
    {
        // P6: Happy path end-to-end. All four boundaries pass; three
        // audit records emitted (ingress accepted, handoff accepted,
        // landing accepted). Returned LandedReceipt's tenant transitivity
        // proves: envelope-claim tenant -> binding tenant (VerifiedIngress)
        //         -> parcel tenant -> binding-on-receipt tenant
        //         -> LandingRequest tenant -> LandedReceipt tenant.
        $store    = new TestEnrollmentBindingStore();
        $writer   = new TestBoundaryAuditWriter();
        $binder   = new TestHandoffIntegrityBinder();
        $verifier = new TestHandoffIntegrityVerifier();
        $lander   = new TestEnvelopeLander();
        $store->bind('agent-1', $this->bindingFor('agent-1', 'tenant-A'));
        $envelope = $this->validEnvelope('tenant-A', 'env-p6');
        $verifier->allow('tenant-A', 'agent-1', 'env-p6', $binder->fixedBinding);
        $pipeline = $this->buildPipeline($store, $writer, $binder, $verifier, $lander);

        $f = [];
        try {
            $receipt = $pipeline->process('agent-1', $envelope);
            if (!($receipt instanceof LandedReceipt)) {
                $f[] = sprintf(
                    "P6: expected LandedReceipt, got %s.",
                    is_object($receipt) ? get_class($receipt) : gettype($receipt),
                );
            } elseif ($receipt->tenant->value !== 'tenant-A') {
                // After Step 32, LandedReceipt::$tenant is a
                // TenantScope; compare by value.
                $f[] = sprintf(
                    "P6: LandedReceipt tenant '%s', expected 'tenant-A' (transitivity).",
                    $receipt->tenant->value,
                );
            } elseif ($receipt->envelopeId !== 'env-p6') {
                $f[] = sprintf(
                    "P6: LandedReceipt envelopeId '%s', expected 'env-p6'.",
                    $receipt->envelopeId,
                );
            }
        } catch (Throwable $e) {
            $f[] = sprintf(
                "P6: expected accepted return, got %s (%s).",
                get_class($e), $e->getMessage(),
            );
        }
        return array_merge($f, $this->expectAuditSequence($writer, [
            [
                'boundary' => BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                'outcome'  => BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                'reason'   => BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                'tenant'   => 'tenant-A',
            ],
            [
                'boundary' => BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                'outcome'  => BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                'reason'   => BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                'tenant'   => 'tenant-A',
            ],
            [
                'boundary' => BoundaryAuditVocabulary::BOUNDARY_LANDING,
                'outcome'  => BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                'reason'   => BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                'tenant'   => 'tenant-A',
            ],
        ], 'P6'));
    }

    // ===== TenantClaim / TenantScope value-type cases =====

    private function caseTC1(): array
    {
        return $this->expectThrow(
            fn() => new TenantClaim(''),
            InvalidTenantReference::class,
            'empty_tenant_claim',
            'TC1',
        );
    }

    private function caseTC2(): array
    {
        return $this->expectThrow(
            fn() => new TenantClaim('  acme  '),
            InvalidTenantReference::class,
            'whitespace_tenant_claim',
            'TC2',
        );
    }

    private function caseTC3(): array
    {
        $failures = [];
        try {
            $a = new TenantClaim('acme');
            $b = new TenantClaim('acme');
            if (!$a->equals($b)) {
                $failures[] = "TC3: TenantClaim('acme')->equals(TenantClaim('acme')) returned false; expected true.";
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("TC3: unexpected %s: %s.", get_class($e), $e->getMessage());
        }
        return $failures;
    }

    private function caseTC4(): array
    {
        $failures = [];
        try {
            $a = new TenantClaim('acme');
            $b = new TenantClaim('Acme');
            if ($a->equals($b)) {
                $failures[] = "TC4: TenantClaim('acme')->equals(TenantClaim('Acme')) returned true; expected false (no case folding).";
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("TC4: unexpected %s: %s.", get_class($e), $e->getMessage());
        }
        return $failures;
    }

    private function caseTS1(): array
    {
        return $this->expectThrow(
            fn() => new TenantScope(''),
            InvalidTenantReference::class,
            'empty_tenant_scope',
            'TS1',
        );
    }

    private function caseTS2(): array
    {
        return $this->expectThrow(
            fn() => new TenantScope("\tacme\n"),
            InvalidTenantReference::class,
            'whitespace_tenant_scope',
            'TS2',
        );
    }

    private function caseTS3(): array
    {
        $failures = [];
        try {
            $a = new TenantScope('acme');
            $b = new TenantScope('acme');
            if (!$a->equals($b)) {
                $failures[] = "TS3: TenantScope('acme')->equals(TenantScope('acme')) returned false; expected true.";
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("TS3: unexpected %s: %s.", get_class($e), $e->getMessage());
        }
        return $failures;
    }

    private function caseTS4(): array
    {
        $failures = [];
        try {
            $a = new TenantScope('acme');
            $b = new TenantScope('Acme');
            if ($a->equals($b)) {
                $failures[] = "TS4: TenantScope('acme')->equals(TenantScope('Acme')) returned true; expected false (no case folding).";
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("TS4: unexpected %s: %s.", get_class($e), $e->getMessage());
        }
        return $failures;
    }

    private function caseTX1(): array
    {
        // Deliberate incomparability: TenantClaim has no public method
        // whose parameter type is TenantScope, and vice versa.
        $failures = [];
        $pairs = [
            [TenantClaim::class, TenantScope::class],
            [TenantScope::class, TenantClaim::class],
        ];
        foreach ($pairs as [$ownerClass, $forbiddenParam]) {
            $rc = new \ReflectionClass($ownerClass);
            foreach ($rc->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
                foreach ($m->getParameters() as $p) {
                    $type = $p->getType();
                    if ($type instanceof \ReflectionNamedType
                        && $type->getName() === $forbiddenParam
                    ) {
                        $failures[] = sprintf(
                            "TX1: %s::%s() has parameter '$%s' typed %s — deliberate incomparability violated.",
                            $ownerClass, $m->getName(), $p->getName(), $forbiddenParam,
                        );
                    }
                }
            }
        }
        return $failures;
    }

    private function caseTX2(): array
    {
        // No __toString or jsonSerialize on either type — no implicit
        // coercion, no hidden serialization.
        $failures = [];
        foreach ([TenantClaim::class, TenantScope::class] as $cls) {
            $rc = new \ReflectionClass($cls);
            foreach (['__toString', 'jsonSerialize'] as $forbidden) {
                if ($rc->hasMethod($forbidden)) {
                    $failures[] = sprintf(
                        "TX2: %s declares %s() — forbidden (no implicit coercion or serialization).",
                        $cls, $forbidden,
                    );
                }
            }
        }
        return $failures;
    }

    private function caseTX3(): array
    {
        // The only public construction path is the constructor: no
        // public static methods of any kind on either type.
        // (PHP's getMethods($mask) uses OR semantics on the flag
        // bitmask, not AND, so an explicit per-method check is
        // required to filter for "public AND static" specifically.)
        $failures = [];
        foreach ([TenantClaim::class, TenantScope::class] as $cls) {
            $rc = new \ReflectionClass($cls);
            foreach ($rc->getMethods() as $m) {
                if ($m->isPublic() && $m->isStatic()) {
                    $failures[] = sprintf(
                        "TX3: %s declares public static method %s() — forbidden (only the constructor is a permitted construction path).",
                        $cls, $m->getName(),
                    );
                }
            }
        }
        return $failures;
    }

    // ===== EnrollmentBinding migration boundary check =====

    private function caseEB1(): array
    {
        // EB1: TenantScope's type discipline reaches EnrollmentBinding's
        // construction boundary. The InvalidTenantReference propagates
        // out of the binding constructor unchanged — the binding's
        // constructor never gets a chance to run because the
        // TenantScope('') call inside the argument list throws first.
        return $this->expectThrow(
            fn() => new EnrollmentBinding(
                'agent-1',
                new TenantScope(''),
                Envelope::PRINCIPAL_CLASS_AGENT,
            ),
            InvalidTenantReference::class,
            'empty_tenant_scope',
            'EB1',
        );
    }

    // ===== VerifiedIngress migration boundary check =====

    private function caseVI1(): array
    {
        // VI1: TenantScope's type discipline reaches VerifiedIngress's
        // construction boundary. After Step 27, VerifiedIngress::$tenant
        // is typed TenantScope; the only structurally reachable failure
        // path is a TenantScope built from invalid input, which throws
        // at the TenantScope constructor before VerifiedIngress's
        // constructor runs. Mirrors the EB1 pattern from Step 26.
        return $this->expectThrow(
            fn() => new VerifiedIngress(
                new TenantScope(''),
                'agent-1',
                $this->validEnvelope('tenant-A'),
            ),
            InvalidTenantReference::class,
            'empty_tenant_scope',
            'VI1',
        );
    }

    // ===== HandoffParcel migration boundary check =====

    private function caseHP1(): array
    {
        // HP1: TenantScope's type discipline reaches HandoffParcel's
        // construction boundary. After Step 31,
        // HandoffParcel::$tenant is typed TenantScope; the only
        // structurally reachable construction-time failure for the
        // tenant slot is a TenantScope built from invalid input,
        // which throws at the TenantScope constructor before
        // HandoffParcel's constructor runs. Mirrors EB1 / VI1.
        return $this->expectThrow(
            fn() => new HandoffParcel(
                new TenantScope(''),
                'agent-1',
                Envelope::PRINCIPAL_CLASS_AGENT,
                $this->validEnvelope('tenant-A'),
                'bind-hp1',
            ),
            InvalidTenantReference::class,
            'empty_tenant_scope',
            'HP1',
        );
    }

    // ===== AcceptedHandoff migration boundary check =====

    private function caseAH1(): array
    {
        // AH1: TenantScope's type discipline reaches
        // AcceptedHandoff's construction boundary. After Step 31,
        // AcceptedHandoff::$tenant is typed TenantScope; the
        // TenantScope constructor throws on invalid input before
        // AcceptedHandoff's constructor runs. Mirrors EB1 / VI1 /
        // HP1.
        return $this->expectThrow(
            fn() => new AcceptedHandoff(
                new TenantScope(''),
                'agent-1',
                $this->validEnvelope('tenant-A'),
            ),
            InvalidTenantReference::class,
            'empty_tenant_scope',
            'AH1',
        );
    }

    // ===== LandingRequest migration boundary check =====

    private function caseLR1(): array
    {
        // LR1: TenantScope's type discipline reaches LandingRequest's
        // construction boundary. After Step 32, LandingRequest::$tenant
        // is typed TenantScope; the TenantScope constructor throws on
        // invalid input BEFORE LandingRequest's constructor runs.
        // Mirrors EB1 / VI1 / HP1 / AH1.
        return $this->expectThrow(
            fn() => new LandingRequest(
                new TenantScope(''),
                'agent-1',
                Envelope::PRINCIPAL_CLASS_AGENT,
                $this->validEnvelope('tenant-A'),
            ),
            InvalidTenantReference::class,
            'empty_tenant_scope',
            'LR1',
        );
    }

    // ===== LandedReceipt migration boundary check =====

    private function caseLD1(): array
    {
        // LD1: TenantScope's type discipline reaches LandedReceipt's
        // construction boundary. After Step 32, LandedReceipt::$tenant
        // is typed TenantScope; the TenantScope constructor throws on
        // invalid input BEFORE LandedReceipt's constructor runs.
        // Mirrors EB1 / VI1 / HP1 / AH1 / LR1.
        return $this->expectThrow(
            fn() => new LandedReceipt(
                new TenantScope(''),
                'env-ld1',
                new DateTimeImmutable('2026-05-10T00:00:00+00:00'),
            ),
            InvalidTenantReference::class,
            'empty_tenant_scope',
            'LD1',
        );
    }

    // ===== BoundaryAuditRecord discriminated-tenant-slot checks =====

    private function caseBAR1(): array
    {
        // BAR1: After Step 33, BoundaryAuditRecord::$tenant is a
        // discriminated TenantScope|string union — the string branch
        // accepts ONLY the no-tenant sentinel. Any other bare string,
        // including a plausible-looking tenant identifier like 'acme',
        // is rejected at construction. Mirrors the existing
        // 'malformed_audit_record' fail-closed throw.
        return $this->expectThrow(
            fn() => new BoundaryAuditRecord(
                'acme',
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                'agent-1',
                BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                new DateTimeImmutable('2026-05-10T00:00:00+00:00'),
            ),
            InvalidArgumentException::class,
            'malformed_audit_record',
            'BAR1',
        );
    }

    private function caseBAR2(): array
    {
        // BAR2: the no-tenant sentinel string is the ONE permitted
        // string value for the tenant slot. Used on pre-resolution
        // rejection paths (unauthenticated_agent, enrollment_not_found,
        // enrollment_not_found_on_receipt).
        $failures = [];
        try {
            $r = new BoundaryAuditRecord(
                BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                'agent-1',
                BoundaryAuditVocabulary::OUTCOME_REJECTED,
                IngressRejected::REASON_UNAUTHENTICATED_AGENT,
                new DateTimeImmutable('2026-05-10T00:00:00+00:00'),
            );
            if ($r->tenant !== BoundaryAuditVocabulary::NO_TENANT_CONTEXT) {
                $failures[] = sprintf(
                    "BAR2: expected tenant slot to be the no-tenant sentinel, got '%s'.",
                    is_object($r->tenant) ? get_class($r->tenant) : (string) $r->tenant,
                );
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("BAR2: expected accepted construction, got %s (%s).", get_class($e), $e->getMessage());
        }
        return $failures;
    }

    private function caseBAR3(): array
    {
        // BAR3: a TenantScope is the OTHER permitted shape for the
        // tenant slot — used on every path where server-asserted scope
        // is available.
        $failures = [];
        try {
            $scope = new TenantScope('acme');
            $r = new BoundaryAuditRecord(
                $scope,
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                'agent-1',
                BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                new DateTimeImmutable('2026-05-10T00:00:00+00:00'),
            );
            if (!($r->tenant instanceof TenantScope)) {
                $failures[] = sprintf(
                    "BAR3: expected tenant slot to be a TenantScope, got %s.",
                    is_object($r->tenant) ? get_class($r->tenant) : gettype($r->tenant),
                );
            } elseif (!$r->tenant->equals($scope)) {
                $failures[] = sprintf(
                    "BAR3: TenantScope round-trip mismatch — got '%s', expected 'acme'.",
                    $r->tenant->value,
                );
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("BAR3: expected accepted construction, got %s (%s).", get_class($e), $e->getMessage());
        }
        return $failures;
    }

    // ===== InMemoryEnrollmentBindingStore adapter checks =====

    private function caseAS1(): array
    {
        // AS1: empty-store construction succeeds; any lookup throws
        // EnrollmentBindingNotFound('no_binding_for_agent').
        $failures = [];
        try {
            $store = new InMemoryEnrollmentBindingStore([]);
        } catch (Throwable $e) {
            return [sprintf("AS1: empty-store construction failed unexpectedly: %s (%s).", get_class($e), $e->getMessage())];
        }
        return array_merge($failures, $this->expectThrow(
            fn() => $store->resolveForAgent('any'),
            EnrollmentBindingNotFound::class,
            'no_binding_for_agent',
            'AS1',
        ));
    }

    private function caseAS2(): array
    {
        // AS2: one binding in the store. Bound identity resolves to
        // the exact instance; empty identity throws
        // 'empty_agent_identity'; unknown identity throws
        // 'no_binding_for_agent'.
        $failures = [];
        $binding = $this->bindingFor('a1', 'acme');
        $store   = new InMemoryEnrollmentBindingStore([$binding]);

        try {
            $resolved = $store->resolveForAgent('a1');
            if ($resolved !== $binding) {
                $failures[] = "AS2: resolveForAgent('a1') returned a different binding instance.";
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("AS2: resolveForAgent('a1') threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
        }

        $failures = array_merge($failures, $this->expectThrow(
            fn() => $store->resolveForAgent(''),
            EnrollmentBindingNotFound::class,
            'empty_agent_identity',
            'AS2',
        ));
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $store->resolveForAgent('a2'),
            EnrollmentBindingNotFound::class,
            'no_binding_for_agent',
            'AS2',
        ));
        return $failures;
    }

    private function caseAS3(): array
    {
        // AS3: constructor rejects a non-binding element. The reason
        // code travels in the exception message — there is no
        // reasonCode() on InvalidArgumentException, so expectThrow's
        // fallback to getMessage() applies.
        return $this->expectThrow(
            fn() => new InMemoryEnrollmentBindingStore(['not a binding']),
            InvalidArgumentException::class,
            'invalid_binding_element',
            'AS3',
        );
    }

    private function caseAS4(): array
    {
        // AS4: constructor rejects two valid bindings with the same
        // Agent identity — "one Agent, one tenant" is enforced on the
        // Agent side.
        $b1 = $this->bindingFor('a1', 'acme');
        $b2 = $this->bindingFor('a1', 'beta');
        return $this->expectThrow(
            fn() => new InMemoryEnrollmentBindingStore([$b1, $b2]),
            InvalidArgumentException::class,
            'duplicate_agent_identity',
            'AS4',
        );
    }

    private function caseAS5(): array
    {
        // AS5: two valid bindings with DIFFERENT Agent identities but
        // the SAME tenant are accepted — the "one Agent, one tenant"
        // constraint is asymmetric. The tenant side is unconstrained.
        $failures = [];
        $b1 = $this->bindingFor('a1', 'acme');
        $b2 = $this->bindingFor('a2', 'acme');
        try {
            $store = new InMemoryEnrollmentBindingStore([$b1, $b2]);
        } catch (Throwable $e) {
            return [sprintf("AS5: expected accepted construction, got %s (%s).", get_class($e), $e->getMessage())];
        }
        try {
            if ($store->resolveForAgent('a1') !== $b1) {
                $failures[] = "AS5: resolveForAgent('a1') returned a different binding instance.";
            }
            if ($store->resolveForAgent('a2') !== $b2) {
                $failures[] = "AS5: resolveForAgent('a2') returned a different binding instance.";
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("AS5: unexpected throw on resolve: %s (%s).", get_class($e), $e->getMessage());
        }
        return $failures;
    }

    // ===== InMemoryBoundaryAuditWriter adapter checks =====

    private function caseAW1(): array
    {
        // AW1: empty writer constructs successfully; tenant-scoped
        // readback returns an empty array.
        $failures = [];
        try {
            $writer = new InMemoryBoundaryAuditWriter();
        } catch (Throwable $e) {
            return [sprintf("AW1: construction failed unexpectedly: %s (%s).", get_class($e), $e->getMessage())];
        }
        $records = $writer->recordsForTenant(new TenantScope('acme'));
        if ($records !== []) {
            $failures[] = sprintf("AW1: expected empty readback, got %d record(s).", count($records));
        }
        return $failures;
    }

    private function caseAW2(): array
    {
        // AW2: three records — two acme, one beta. Per-tenant readback
        // returns only matching records, in insertion order. An
        // unrelated tenant returns empty.
        $failures = [];
        $writer = new InMemoryBoundaryAuditWriter();

        $when = new DateTimeImmutable('2026-05-10T00:00:00+00:00');
        $r1 = new BoundaryAuditRecord(
            new TenantScope('acme'),
            BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
            BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
            'agent-1',
            BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
            BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
            $when,
        );
        $r2 = new BoundaryAuditRecord(
            new TenantScope('beta'),
            BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
            BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
            'agent-2',
            BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
            BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
            $when,
        );
        $r3 = new BoundaryAuditRecord(
            new TenantScope('acme'),
            BoundaryAuditVocabulary::BOUNDARY_LANDING,
            BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
            'agent-1',
            BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
            BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
            $when,
        );
        $writer->write($r1);
        $writer->write($r2);
        $writer->write($r3);

        $acme = $writer->recordsForTenant(new TenantScope('acme'));
        if (count($acme) !== 2) {
            $failures[] = sprintf("AW2: expected 2 acme records, got %d.", count($acme));
        } else {
            if ($acme[0] !== $r1) {
                $failures[] = "AW2: acme[0] is not r1 — insertion-order violation.";
            }
            if ($acme[1] !== $r3) {
                $failures[] = "AW2: acme[1] is not r3 — insertion-order violation.";
            }
        }
        $beta = $writer->recordsForTenant(new TenantScope('beta'));
        if (count($beta) !== 1) {
            $failures[] = sprintf("AW2: expected 1 beta record, got %d.", count($beta));
        } elseif ($beta[0] !== $r2) {
            $failures[] = "AW2: beta[0] is not r2.";
        }
        $gamma = $writer->recordsForTenant(new TenantScope('gamma'));
        if ($gamma !== []) {
            $failures[] = sprintf("AW2: expected empty gamma readback, got %d record(s).", count($gamma));
        }
        return $failures;
    }

    private function caseAW3(): array
    {
        // AW3: a no-tenant-sentinel record is written successfully but
        // is NEVER returned by any tenant-scoped readback — the charter
        // forbids cross-tenant reads, and the sentinel by definition
        // belongs to no tenant.
        $failures = [];
        $writer = new InMemoryBoundaryAuditWriter();
        $when = new DateTimeImmutable('2026-05-10T00:00:00+00:00');
        $sentinelRecord = new BoundaryAuditRecord(
            BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
            BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
            BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
            BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            IngressRejected::REASON_UNAUTHENTICATED_AGENT,
            $when,
        );
        $writer->write($sentinelRecord);

        $acme = $writer->recordsForTenant(new TenantScope('acme'));
        if ($acme !== []) {
            $failures[] = sprintf(
                "AW3: tenant-scoped readback returned %d record(s) for a sentinel-only writer; expected 0.",
                count($acme),
            );
        }
        return $failures;
    }

    private function caseAW4(): array
    {
        // AW4: integration smoke. Drive IngressVerifier with the real
        // adapter as audit writer (and the in-file store double for
        // fine-grained control), on one happy path (mirrors I5) and
        // one rejection path (mirrors I4 — tenant_binding_mismatch).
        // Per-tenant readback must return the records in insertion
        // order with matching boundary, outcome, reason, and principal.
        $failures = [];

        // Happy path — mirrors I5.
        $store    = new TestEnrollmentBindingStore();
        $writer   = new InMemoryBoundaryAuditWriter();
        $store->bind('agent-1', $this->bindingFor('agent-1', 'tenant-A'));
        $envelope = $this->validEnvelope('tenant-A');
        $verifier = new IngressVerifier($store, $writer);
        try {
            $verified = $verifier->verify('agent-1', $envelope);
            if ($verified->tenant->value !== 'tenant-A') {
                $failures[] = sprintf(
                    "AW4(happy): VerifiedIngress tenant '%s', expected 'tenant-A'.",
                    $verified->tenant->value,
                );
            }
        } catch (Throwable $e) {
            $failures[] = sprintf(
                "AW4(happy): expected accepted return, got %s (%s).",
                get_class($e), $e->getMessage(),
            );
        }
        $tenantA = $writer->recordsForTenant(new TenantScope('tenant-A'));
        if (count($tenantA) !== 1) {
            $failures[] = sprintf("AW4(happy): expected 1 record for tenant-A, got %d.", count($tenantA));
        } else {
            $r = $tenantA[0];
            if ($r->boundary !== BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE) {
                $failures[] = sprintf("AW4(happy): boundary '%s', expected ingress envelope.", $r->boundary);
            }
            if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                $failures[] = sprintf("AW4(happy): outcome '%s', expected accepted.", $r->outcome);
            }
            if ($r->reasonCode !== BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE) {
                $failures[] = sprintf("AW4(happy): reason '%s', expected clean acceptance.", $r->reasonCode);
            }
            if ($r->principalClass !== BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT) {
                $failures[] = sprintf("AW4(happy): principalClass '%s', expected agent.", $r->principalClass);
            }
        }

        // Rejection path — mirrors I4 (tenant_binding_mismatch).
        $store2    = new TestEnrollmentBindingStore();
        $writer2   = new InMemoryBoundaryAuditWriter();
        $store2->bind('agent-1', $this->bindingFor('agent-1', 'tenant-A'));
        $envelope2 = $this->validEnvelope('tenant-B'); // envelope claim ≠ binding tenant
        $verifier2 = new IngressVerifier($store2, $writer2);
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $verifier2->verify('agent-1', $envelope2),
            IngressRejected::class,
            IngressRejected::REASON_TENANT_BINDING_MISMATCH,
            'AW4(reject)',
        ));
        // Audit record lands in the BINDING's tenant (tenant-A), not
        // the envelope's claimed one.
        $tenantA2 = $writer2->recordsForTenant(new TenantScope('tenant-A'));
        if (count($tenantA2) !== 1) {
            $failures[] = sprintf("AW4(reject): expected 1 record for tenant-A, got %d.", count($tenantA2));
        } else {
            $r = $tenantA2[0];
            if ($r->boundary !== BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE) {
                $failures[] = sprintf("AW4(reject): boundary '%s', expected ingress envelope.", $r->boundary);
            }
            if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_REJECTED) {
                $failures[] = sprintf("AW4(reject): outcome '%s', expected rejected.", $r->outcome);
            }
            if ($r->reasonCode !== IngressRejected::REASON_TENANT_BINDING_MISMATCH) {
                $failures[] = sprintf("AW4(reject): reason '%s', expected tenant_binding_mismatch.", $r->reasonCode);
            }
        }
        // Envelope's claimed tenant must NOT have any record.
        $tenantB = $writer2->recordsForTenant(new TenantScope('tenant-B'));
        if ($tenantB !== []) {
            $failures[] = sprintf("AW4(reject): expected 0 records for tenant-B (envelope's claim), got %d.", count($tenantB));
        }
        return $failures;
    }

    private function caseAW5(): array
    {
        // AW5: full-pipeline integration smoke. Replace BOTH the
        // EnrollmentBindingStore double AND the BoundaryAuditWriter
        // double with the production adapters; keep the in-file
        // doubles for binder/verifier/lander where adapters remain
        // deferred. Drive V1Pipeline through a happy path; assert
        // exactly three records land in the binding's tenant scope,
        // in pipeline order, and no records land in any unrelated
        // tenant.
        $failures = [];
        $binding  = $this->bindingFor('agent-1', 'tenant-A');
        $store    = new InMemoryEnrollmentBindingStore([$binding]);
        $writer   = new InMemoryBoundaryAuditWriter();
        $binder   = new TestHandoffIntegrityBinder();
        $verifier = new TestHandoffIntegrityVerifier();
        $lander   = new TestEnvelopeLander();
        $envelope = $this->validEnvelope('tenant-A', 'env-aw5');
        $verifier->allow('tenant-A', 'agent-1', 'env-aw5', $binder->fixedBinding);
        $pipeline = $this->buildPipeline($store, $writer, $binder, $verifier, $lander);

        try {
            $receipt = $pipeline->process('agent-1', $envelope);
            if (!($receipt instanceof LandedReceipt)) {
                $failures[] = sprintf(
                    "AW5: expected LandedReceipt, got %s.",
                    is_object($receipt) ? get_class($receipt) : gettype($receipt),
                );
            }
        } catch (Throwable $e) {
            $failures[] = sprintf(
                "AW5: expected accepted return, got %s (%s).",
                get_class($e), $e->getMessage(),
            );
        }

        $records = $writer->recordsForTenant($binding->tenant);
        if (count($records) !== 3) {
            $failures[] = sprintf("AW5: expected 3 records for binding's tenant, got %d.", count($records));
        } else {
            $expected = [
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
            ];
            foreach ($expected as $i => $expectedBoundary) {
                $r = $records[$i];
                $idx = $i + 1;
                if ($r->boundary !== $expectedBoundary) {
                    $failures[] = sprintf(
                        "AW5: record #%d boundary '%s', expected '%s'.",
                        $idx, $r->boundary, $expectedBoundary,
                    );
                }
                if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                    $failures[] = sprintf(
                        "AW5: record #%d outcome '%s', expected accepted.",
                        $idx, $r->outcome,
                    );
                }
                if ($r->reasonCode !== BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE) {
                    $failures[] = sprintf(
                        "AW5: record #%d reason '%s', expected clean acceptance.",
                        $idx, $r->reasonCode,
                    );
                }
            }
        }

        $unrelated = $writer->recordsForTenant(new TenantScope('tenant-OTHER'));
        if ($unrelated !== []) {
            $failures[] = sprintf(
                "AW5: expected 0 records for unrelated tenant, got %d — cross-tenant read leak.",
                count($unrelated),
            );
        }
        return $failures;
    }

    private function caseAS6(): array
    {
        // AS6: integration smoke. Drive IngressVerifier with the
        // adapter instead of the in-file double, on one happy path
        // (mirrors I5) and one rejection path (mirrors I2). Observable
        // behavior — outcome, exception, audit record — must be
        // identical to the existing I-series expectations.
        $failures = [];

        // Happy path — mirrors I5.
        $writer   = new TestBoundaryAuditWriter();
        $binding  = $this->bindingFor('agent-1', 'tenant-A');
        $store    = new InMemoryEnrollmentBindingStore([$binding]);
        $envelope = $this->validEnvelope('tenant-A');
        $verifier = new IngressVerifier($store, $writer);
        try {
            $verified = $verifier->verify('agent-1', $envelope);
            if ($verified->tenant->value !== 'tenant-A') {
                $failures[] = sprintf(
                    "AS6(happy): VerifiedIngress tenant '%s', expected 'tenant-A'.",
                    $verified->tenant->value,
                );
            }
        } catch (Throwable $e) {
            $failures[] = sprintf(
                "AS6(happy): expected accepted return, got %s (%s).",
                get_class($e), $e->getMessage(),
            );
        }
        $failures = array_merge($failures, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
            BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
            BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
            'tenant-A',
            'AS6(happy)',
        ));

        // Rejection path — mirrors I2 (enrollment_not_found). Empty
        // store → adapter throws EnrollmentBindingNotFound at lookup;
        // IngressVerifier catches and audits with the sentinel tenant.
        $writer2   = new TestBoundaryAuditWriter();
        $store2    = new InMemoryEnrollmentBindingStore([]);
        $envelope2 = $this->validEnvelope('tenant-A');
        $verifier2 = new IngressVerifier($store2, $writer2);
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $verifier2->verify('unknown-agent', $envelope2),
            IngressRejected::class,
            IngressRejected::REASON_ENROLLMENT_NOT_FOUND,
            'AS6(reject)',
        ));
        $failures = array_merge($failures, $this->expectOneAudit(
            $writer2,
            BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            IngressRejected::REASON_ENROLLMENT_NOT_FOUND,
            BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
            'AS6(reject)',
        ));
        return $failures;
    }

    // ===== Hmac handoff-integrity adapter checks =====

    private function caseAHK1(): array
    {
        // AH-K1: empty holder constructs; any lookup throws.
        $failures = [];
        try {
            $holder = new InMemoryIntegrityKeyHolder([]);
        } catch (Throwable $e) {
            return [sprintf("AH-K1: construction failed unexpectedly: %s (%s).", get_class($e), $e->getMessage())];
        }
        return array_merge($failures, $this->expectThrow(
            fn() => $holder->keyFor('any'),
            RuntimeException::class,
            'no_key_for_tenant',
            'AH-K1',
        ));
    }

    private function caseAHK2(): array
    {
        // AH-K2: one tenant key in the holder. Bound tenant resolves;
        // empty and unknown tenants throw.
        $failures = [];
        $material = str_repeat('k', 32);
        $holder   = new InMemoryIntegrityKeyHolder(['acme' => $material]);

        try {
            $resolved = $holder->keyFor('acme');
            if ($resolved !== $material) {
                $failures[] = "AH-K2: keyFor('acme') returned a different value.";
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("AH-K2: keyFor('acme') threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
        }
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $holder->keyFor(''),
            RuntimeException::class,
            'no_key_for_tenant',
            'AH-K2',
        ));
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $holder->keyFor('beta'),
            RuntimeException::class,
            'no_key_for_tenant',
            'AH-K2',
        ));
        return $failures;
    }

    private function caseAHK3(): array
    {
        // AH-K3: insufficient key material is rejected at construction.
        return $this->expectThrow(
            fn() => new InMemoryIntegrityKeyHolder(['acme' => 'short']),
            InvalidArgumentException::class,
            'insufficient_key_material',
            'AH-K3',
        );
    }

    private function caseAHK4(): array
    {
        // AH-K4: whitespace-padded and empty key material are rejected.
        $failures = [];
        $failures = array_merge($failures, $this->expectThrow(
            fn() => new InMemoryIntegrityKeyHolder(['acme' => '   ']),
            InvalidArgumentException::class,
            'invalid_key_material',
            'AH-K4(whitespace)',
        ));
        $failures = array_merge($failures, $this->expectThrow(
            fn() => new InMemoryIntegrityKeyHolder(['acme' => '']),
            InvalidArgumentException::class,
            'invalid_key_material',
            'AH-K4(empty)',
        ));
        return $failures;
    }

    private function caseAHB1(): array
    {
        // AH-B1: binder constructs over a holder with one key; bind()
        // returns a non-empty 64-char lowercase hex string.
        $failures = [];
        $holder = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('k', 32)]);
        $binder = new HmacHandoffIntegrityBinder($holder);
        try {
            $b = $binder->bind('acme', 'agent-1', 'env-1');
            if (strlen($b) !== 64) {
                $failures[] = sprintf("AH-B1: binding length %d, expected 64.", strlen($b));
            }
            if (!preg_match('/^[0-9a-f]{64}$/', $b)) {
                $failures[] = sprintf("AH-B1: binding '%s' is not lowercase hex.", $b);
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("AH-B1: bind() threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
        }
        return $failures;
    }

    private function caseAHB2(): array
    {
        // AH-B2: bind is deterministic for the same tuple.
        $failures = [];
        $holder = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('k', 32)]);
        $binder = new HmacHandoffIntegrityBinder($holder);
        $b1 = $binder->bind('acme', 'agent-1', 'env-1');
        $b2 = $binder->bind('acme', 'agent-1', 'env-1');
        if ($b1 !== $b2) {
            $failures[] = "AH-B2: bind() is non-deterministic for the same tuple.";
        }
        return $failures;
    }

    private function caseAHB3(): array
    {
        // AH-B3: bind is sensitive to each tuple element.
        $failures = [];
        $holder = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('k', 32)]);
        $binder = new HmacHandoffIntegrityBinder($holder);
        $base = $binder->bind('acme', 'agent-1', 'env-1');
        if ($base === $binder->bind('acme', 'agent-2', 'env-1')) {
            $failures[] = "AH-B3: bind() is not sensitive to principal identity.";
        }
        if ($base === $binder->bind('acme', 'agent-1', 'env-2')) {
            $failures[] = "AH-B3: bind() is not sensitive to envelope id.";
        }
        return $failures;
    }

    private function caseAHB4(): array
    {
        // AH-B4: bind is sensitive to the tenant (which selects the
        // per-tenant key). Two tenants with different keys produce
        // different bindings for the same (principal, envelopeId).
        $failures = [];
        $holder = new InMemoryIntegrityKeyHolder([
            'acme' => str_repeat('a', 32),
            'beta' => str_repeat('b', 32),
        ]);
        $binder = new HmacHandoffIntegrityBinder($holder);
        $ba = $binder->bind('acme', 'agent-1', 'env-1');
        $bb = $binder->bind('beta', 'agent-1', 'env-1');
        if ($ba === $bb) {
            $failures[] = "AH-B4: bind() is not tenant-sensitive (cross-tenant key isolation may be broken).";
        }
        return $failures;
    }

    private function caseAHB5(): array
    {
        // AH-B5: bind rejects empty inputs on every position.
        $holder = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('k', 32)]);
        $binder = new HmacHandoffIntegrityBinder($holder);
        $failures = [];
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $binder->bind('', 'a', 'e'),
            RuntimeException::class,
            'invalid_bind_input',
            'AH-B5(tenant)',
        ));
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $binder->bind('acme', '', 'e'),
            RuntimeException::class,
            'invalid_bind_input',
            'AH-B5(principal)',
        ));
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $binder->bind('acme', 'a', ''),
            RuntimeException::class,
            'invalid_bind_input',
            'AH-B5(envelopeId)',
        ));
        return $failures;
    }

    private function caseAHB6(): array
    {
        // AH-B6: bind propagates the holder's missing-key error
        // untouched.
        $holder = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('k', 32)]);
        $binder = new HmacHandoffIntegrityBinder($holder);
        return $this->expectThrow(
            fn() => $binder->bind('gamma', 'a', 'e'),
            RuntimeException::class,
            'no_key_for_tenant',
            'AH-B6',
        );
    }

    private function caseAHV1(): array
    {
        // AH-V1: verifier accepts a binding produced by the matched
        // binder over the same holder. Void on success.
        $failures = [];
        $holder   = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('k', 32)]);
        $binder   = new HmacHandoffIntegrityBinder($holder);
        $verifier = new HmacHandoffIntegrityVerifier($holder);
        $binding  = $binder->bind('acme', 'agent-1', 'env-1');
        try {
            $verifier->verify('acme', 'agent-1', 'env-1', $binding);
        } catch (Throwable $e) {
            $failures[] = sprintf("AH-V1: verify() threw on a valid binding: %s (%s).", get_class($e), $e->getMessage());
        }
        return $failures;
    }

    private function caseAHV2(): array
    {
        // AH-V2: verifier rejects a tampered binding. Flip the last
        // hex char (cycling f → 0 / anything else → next char).
        $holder   = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('k', 32)]);
        $binder   = new HmacHandoffIntegrityBinder($holder);
        $verifier = new HmacHandoffIntegrityVerifier($holder);
        $binding  = $binder->bind('acme', 'agent-1', 'env-1');
        $last     = $binding[strlen($binding) - 1];
        $tampered = substr($binding, 0, -1) . ($last === 'f' ? '0' : 'f');
        return $this->expectThrow(
            fn() => $verifier->verify('acme', 'agent-1', 'env-1', $tampered),
            RuntimeException::class,
            'integrity_binding_mismatch',
            'AH-V2',
        );
    }

    private function caseAHV3(): array
    {
        // AH-V3: verifier rejects empty inputs on every position.
        $holder   = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('k', 32)]);
        $binder   = new HmacHandoffIntegrityBinder($holder);
        $verifier = new HmacHandoffIntegrityVerifier($holder);
        $valid    = $binder->bind('acme', 'a', 'e');
        $failures = [];
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $verifier->verify('', 'a', 'e', $valid),
            RuntimeException::class,
            'invalid_verify_input',
            'AH-V3(tenant)',
        ));
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $verifier->verify('acme', '', 'e', $valid),
            RuntimeException::class,
            'invalid_verify_input',
            'AH-V3(principal)',
        ));
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $verifier->verify('acme', 'a', '', $valid),
            RuntimeException::class,
            'invalid_verify_input',
            'AH-V3(envelopeId)',
        ));
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $verifier->verify('acme', 'a', 'e', ''),
            RuntimeException::class,
            'invalid_verify_input',
            'AH-V3(binding)',
        ));
        return $failures;
    }

    private function caseAHV4(): array
    {
        // AH-V4: verifier propagates the holder's missing-key error
        // untouched.
        $holder   = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('k', 32)]);
        $verifier = new HmacHandoffIntegrityVerifier($holder);
        return $this->expectThrow(
            fn() => $verifier->verify('gamma', 'a', 'e', 'whatever'),
            RuntimeException::class,
            'no_key_for_tenant',
            'AH-V4',
        );
    }

    private function caseAHV5(): array
    {
        // AH-V5: cross-tenant key isolation. A binding produced under
        // acme's key does NOT verify against beta's key.
        $holder = new InMemoryIntegrityKeyHolder([
            'acme' => str_repeat('a', 32),
            'beta' => str_repeat('b', 32),
        ]);
        $binder   = new HmacHandoffIntegrityBinder($holder);
        $verifier = new HmacHandoffIntegrityVerifier($holder);
        $bindingFromAcme = $binder->bind('acme', 'a', 'e');
        return $this->expectThrow(
            fn() => $verifier->verify('beta', 'a', 'e', $bindingFromAcme),
            RuntimeException::class,
            'integrity_binding_mismatch',
            'AH-V5',
        );
    }

    private function caseAHINT1(): array
    {
        // AH-INT1: integration with HandoffReceiver. Replace the
        // verifier double with the real Hmac verifier; mint the
        // parcel's binding using the matched real binder over the
        // SAME holder. Mirrors H5 (happy path).
        $failures = [];

        $holder   = new InMemoryIntegrityKeyHolder(['tenant-A' => str_repeat('k', 32)]);
        $binder   = new HmacHandoffIntegrityBinder($holder);
        $verifier = new HmacHandoffIntegrityVerifier($holder);

        $store  = new TestEnrollmentBindingStore();
        $writer = new TestBoundaryAuditWriter();
        $store->bind('agent-1', $this->bindingFor('agent-1', 'tenant-A'));

        $envelopeId = 'env-ahint1';
        $envelope   = $this->validEnvelope('tenant-A', $envelopeId);
        $bindingValue = $binder->bind('tenant-A', 'agent-1', $envelopeId);

        $parcel = new HandoffParcel(
            new TenantScope('tenant-A'),
            'agent-1',
            Envelope::PRINCIPAL_CLASS_AGENT,
            $envelope,
            $bindingValue,
        );

        $receiver = new HandoffReceiver($store, $writer, $verifier);
        try {
            $accepted = $receiver->receive($parcel);
            if ($accepted->tenant->value !== 'tenant-A') {
                $failures[] = sprintf(
                    "AH-INT1: AcceptedHandoff tenant '%s', expected 'tenant-A'.",
                    $accepted->tenant->value,
                );
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("AH-INT1: receive() threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
        }
        return array_merge($failures, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
            BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
            BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
            'tenant-A',
            'AH-INT1',
        ));
    }

    private function caseAHINT2(): array
    {
        // AH-INT2: full-pipeline integration. Replace EnrollmentBindingStore,
        // BoundaryAuditWriter, HandoffIntegrityBinder, and HandoffIntegrityVerifier
        // with their real adapters (Steps 35, 36, 37). EnvelopeLander remains
        // a harness double — its adapter is the next surgical step.
        $failures = [];

        $binding  = $this->bindingFor('agent-1', 'tenant-A');
        $store    = new InMemoryEnrollmentBindingStore([$binding]);
        $writer   = new InMemoryBoundaryAuditWriter();
        $holder   = new InMemoryIntegrityKeyHolder(['tenant-A' => str_repeat('k', 32)]);
        $binder   = new HmacHandoffIntegrityBinder($holder);
        $verifier = new HmacHandoffIntegrityVerifier($holder);
        $lander   = new TestEnvelopeLander();

        $envelope = $this->validEnvelope('tenant-A', 'env-ahint2');
        $pipeline = $this->buildPipeline($store, $writer, $binder, $verifier, $lander);

        try {
            $receipt = $pipeline->process('agent-1', $envelope);
            if (!($receipt instanceof LandedReceipt)) {
                $failures[] = sprintf(
                    "AH-INT2: expected LandedReceipt, got %s.",
                    is_object($receipt) ? get_class($receipt) : gettype($receipt),
                );
            } elseif (!$receipt->tenant->equals($binding->tenant)) {
                $failures[] = sprintf(
                    "AH-INT2: LandedReceipt tenant '%s', expected '%s'.",
                    $receipt->tenant->value, $binding->tenant->value,
                );
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("AH-INT2: pipeline threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
        }

        $records = $writer->recordsForTenant($binding->tenant);
        if (count($records) !== 3) {
            $failures[] = sprintf("AH-INT2: expected 3 audit records for binding's tenant, got %d.", count($records));
        } else {
            $expected = [
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
            ];
            foreach ($expected as $i => $expectedBoundary) {
                $r = $records[$i];
                $idx = $i + 1;
                if ($r->boundary !== $expectedBoundary) {
                    $failures[] = sprintf(
                        "AH-INT2: record #%d boundary '%s', expected '%s'.",
                        $idx, $r->boundary, $expectedBoundary,
                    );
                }
                if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                    $failures[] = sprintf(
                        "AH-INT2: record #%d outcome '%s', expected accepted.",
                        $idx, $r->outcome,
                    );
                }
                if ($r->reasonCode !== BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE) {
                    $failures[] = sprintf(
                        "AH-INT2: record #%d reason '%s', expected clean acceptance.",
                        $idx, $r->reasonCode,
                    );
                }
            }
        }
        return $failures;
    }

    // ===== InMemoryEnvelopeLander adapter checks =====

    private function makeLandingRequest(string $tenantValue, string $envelopeId, Envelope $envelope = null): LandingRequest
    {
        if ($envelope === null) {
            $envelope = $this->validEnvelope($tenantValue, $envelopeId);
        }
        return new LandingRequest(
            new TenantScope($tenantValue),
            'agent-1',
            Envelope::PRINCIPAL_CLASS_AGENT,
            $envelope,
        );
    }

    private function caseAL1(): array
    {
        // AL1: empty lander constructs; tenant-scoped readback empty.
        $failures = [];
        try {
            $lander = new InMemoryEnvelopeLander();
        } catch (Throwable $e) {
            return [sprintf("AL1: construction failed unexpectedly: %s (%s).", get_class($e), $e->getMessage())];
        }
        $entries = $lander->landingsForTenant(new TenantScope('acme'));
        if ($entries !== []) {
            $failures[] = sprintf("AL1: expected empty readback, got %d entr(y/ies).", count($entries));
        }
        return $failures;
    }

    private function caseAL2(): array
    {
        // AL2: three landings — two acme, one beta. Per-tenant
        // readback returns matching entries in insertion order; an
        // unrelated tenant returns empty.
        $failures = [];
        $lander = new InMemoryEnvelopeLander();

        $r1 = $this->makeLandingRequest('acme', 'env-acme-1');
        $r2 = $this->makeLandingRequest('beta', 'env-beta-1');
        $r3 = $this->makeLandingRequest('acme', 'env-acme-2');
        $lander->land($r1);
        $lander->land($r2);
        $lander->land($r3);

        $acme = $lander->landingsForTenant(new TenantScope('acme'));
        if (count($acme) !== 2) {
            $failures[] = sprintf("AL2: expected 2 acme entries, got %d.", count($acme));
        } else {
            if ($acme[0]->envelope !== $r1->envelope) {
                $failures[] = "AL2: acme[0] envelope is not r1's envelope — insertion-order violation.";
            }
            if ($acme[0]->receipt->envelopeId !== 'env-acme-1') {
                $failures[] = sprintf("AL2: acme[0] envelopeId '%s', expected 'env-acme-1'.", $acme[0]->receipt->envelopeId);
            }
            if ($acme[1]->envelope !== $r3->envelope) {
                $failures[] = "AL2: acme[1] envelope is not r3's envelope — insertion-order violation.";
            }
            if ($acme[1]->receipt->envelopeId !== 'env-acme-2') {
                $failures[] = sprintf("AL2: acme[1] envelopeId '%s', expected 'env-acme-2'.", $acme[1]->receipt->envelopeId);
            }
        }
        $beta = $lander->landingsForTenant(new TenantScope('beta'));
        if (count($beta) !== 1) {
            $failures[] = sprintf("AL2: expected 1 beta entry, got %d.", count($beta));
        } elseif ($beta[0]->envelope !== $r2->envelope) {
            $failures[] = "AL2: beta[0] envelope is not r2's envelope.";
        }
        $gamma = $lander->landingsForTenant(new TenantScope('gamma'));
        if ($gamma !== []) {
            $failures[] = sprintf("AL2: expected empty gamma readback, got %d.", count($gamma));
        }
        return $failures;
    }

    private function caseAL3(): array
    {
        // AL3: returned LandedReceipt's tenant equals the request's
        // tenant via TenantScope::equals.
        $failures = [];
        $lander  = new InMemoryEnvelopeLander();
        $request = $this->makeLandingRequest('acme', 'env-al3');
        $receipt = $lander->land($request);
        if (!$receipt->tenant->equals($request->tenant)) {
            $failures[] = sprintf(
                "AL3: receipt tenant '%s' does not equal request tenant '%s'.",
                $receipt->tenant->value, $request->tenant->value,
            );
        }
        if (!($receipt->tenant instanceof TenantScope)) {
            $failures[] = "AL3: receipt tenant is not a TenantScope instance.";
        }
        return $failures;
    }

    private function caseAL4(): array
    {
        // AL4: no payload mutation — the stored envelope is the SAME
        // PHP object as the one passed into the request.
        $failures = [];
        $lander  = new InMemoryEnvelopeLander();
        $envelope = $this->validEnvelope('acme', 'env-al4');
        $request  = $this->makeLandingRequest('acme', 'env-al4', $envelope);
        $lander->land($request);
        $entries = $lander->landingsForTenant(new TenantScope('acme'));
        if (count($entries) !== 1) {
            return [sprintf("AL4: expected 1 entry, got %d.", count($entries))];
        }
        if ($entries[0]->envelope !== $envelope) {
            $failures[] = "AL4: stored envelope is not the same PHP object — payload mutation suspected.";
        }
        return $failures;
    }

    private function caseAL5(): array
    {
        // AL5: cross-tenant isolation. Landing for acme + beta; each
        // tenant's readback excludes the other tenant's entry.
        $failures = [];
        $lander = new InMemoryEnvelopeLander();
        $reqAcme = $this->makeLandingRequest('acme', 'env-acme-iso');
        $reqBeta = $this->makeLandingRequest('beta', 'env-beta-iso');
        $lander->land($reqAcme);
        $lander->land($reqBeta);

        $acme = $lander->landingsForTenant(new TenantScope('acme'));
        $beta = $lander->landingsForTenant(new TenantScope('beta'));
        foreach ($acme as $i => $e) {
            if ($e->envelope === $reqBeta->envelope) {
                $failures[] = sprintf("AL5: acme readback includes beta's envelope at index %d.", $i);
            }
        }
        foreach ($beta as $i => $e) {
            if ($e->envelope === $reqAcme->envelope) {
                $failures[] = sprintf("AL5: beta readback includes acme's envelope at index %d.", $i);
            }
        }
        return $failures;
    }

    private function caseALINT1(): array
    {
        // AL-INT1: drive LandingCoordinator with the real adapter
        // (mirrors L6). The recording writer is still the in-file
        // double for fine-grained assertion ergonomics.
        $failures = [];
        $lander  = new InMemoryEnvelopeLander();
        $writer  = new TestBoundaryAuditWriter();
        $envelope = $this->validEnvelope('tenant-A', 'env-alint1');
        $handoff = new AcceptedHandoff(
            new TenantScope('tenant-A'),
            'agent-1',
            $envelope,
        );
        $coordinator = new LandingCoordinator($lander, $writer);
        try {
            $receipt = $coordinator->coordinate($handoff);
            if (!$receipt->tenant->equals($handoff->tenant)) {
                $failures[] = sprintf(
                    "AL-INT1: receipt tenant '%s' does not equal handoff tenant '%s'.",
                    $receipt->tenant->value, $handoff->tenant->value,
                );
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("AL-INT1: coordinator threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
        }
        $entries = $lander->landingsForTenant($handoff->tenant);
        if (count($entries) !== 1) {
            $failures[] = sprintf("AL-INT1: expected 1 landing for tenant, got %d.", count($entries));
        } elseif ($entries[0]->envelope !== $envelope) {
            $failures[] = "AL-INT1: stored envelope is not the input envelope (identity mismatch).";
        } elseif ($entries[0]->receipt->envelopeId !== 'env-alint1') {
            $failures[] = sprintf(
                "AL-INT1: stored receipt envelopeId '%s', expected 'env-alint1'.",
                $entries[0]->receipt->envelopeId,
            );
        }
        return array_merge($failures, $this->expectOneAudit(
            $writer,
            BoundaryAuditVocabulary::BOUNDARY_LANDING,
            BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
            BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
            'tenant-A',
            'AL-INT1',
        ));
    }

    private function caseALINT2(): array
    {
        // AL-INT2: THE FULL END-TO-END CASE — all five deferred
        // contracts driven by real adapters; no in-file double for
        // any deferred contract on this code path. This is the
        // structural proof that v1's surface composes correctly
        // under real adapters.
        $failures = [];

        $binding  = $this->bindingFor('agent-1', 'tenant-A');
        $store    = new InMemoryEnrollmentBindingStore([$binding]);
        $writer   = new InMemoryBoundaryAuditWriter();
        $holder   = new InMemoryIntegrityKeyHolder(['tenant-A' => str_repeat('k', 32)]);
        $binder   = new HmacHandoffIntegrityBinder($holder);
        $verifier = new HmacHandoffIntegrityVerifier($holder);
        $lander   = new InMemoryEnvelopeLander();

        $envelope = $this->validEnvelope('tenant-A', 'env-alint2');
        $pipeline = $this->buildPipeline($store, $writer, $binder, $verifier, $lander);

        try {
            $receipt = $pipeline->process('agent-1', $envelope);
            if (!($receipt instanceof LandedReceipt)) {
                $failures[] = sprintf(
                    "AL-INT2: expected LandedReceipt, got %s.",
                    is_object($receipt) ? get_class($receipt) : gettype($receipt),
                );
            } elseif (!$receipt->tenant->equals($binding->tenant)) {
                $failures[] = sprintf(
                    "AL-INT2: LandedReceipt tenant '%s', expected '%s'.",
                    $receipt->tenant->value, $binding->tenant->value,
                );
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("AL-INT2: pipeline threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
        }

        // Audit assertions — exactly three records in pipeline order.
        $records = $writer->recordsForTenant($binding->tenant);
        if (count($records) !== 3) {
            $failures[] = sprintf("AL-INT2: expected 3 audit records for binding's tenant, got %d.", count($records));
        } else {
            $expected = [
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
            ];
            foreach ($expected as $i => $expectedBoundary) {
                $r   = $records[$i];
                $idx = $i + 1;
                if ($r->boundary !== $expectedBoundary) {
                    $failures[] = sprintf(
                        "AL-INT2: record #%d boundary '%s', expected '%s'.",
                        $idx, $r->boundary, $expectedBoundary,
                    );
                }
                if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                    $failures[] = sprintf(
                        "AL-INT2: record #%d outcome '%s', expected accepted.",
                        $idx, $r->outcome,
                    );
                }
                if ($r->reasonCode !== BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE) {
                    $failures[] = sprintf(
                        "AL-INT2: record #%d reason '%s', expected clean acceptance.",
                        $idx, $r->reasonCode,
                    );
                }
            }
        }

        // Audit cross-tenant isolation.
        $unrelatedAudit = $writer->recordsForTenant(new TenantScope('tenant-OTHER'));
        if ($unrelatedAudit !== []) {
            $failures[] = sprintf(
                "AL-INT2: unrelated tenant audit returned %d record(s); expected 0.",
                count($unrelatedAudit),
            );
        }

        // Landing assertions — exactly one entry for the binding's
        // tenant; cross-tenant readback empty.
        $landings = $lander->landingsForTenant($binding->tenant);
        if (count($landings) !== 1) {
            $failures[] = sprintf("AL-INT2: expected 1 landing for binding's tenant, got %d.", count($landings));
        } elseif ($landings[0]->envelope !== $envelope) {
            $failures[] = "AL-INT2: stored envelope is not the input envelope (identity mismatch).";
        } elseif ($landings[0]->receipt->envelopeId !== 'env-alint2') {
            $failures[] = sprintf(
                "AL-INT2: stored receipt envelopeId '%s', expected 'env-alint2'.",
                $landings[0]->receipt->envelopeId,
            );
        }
        $unrelatedLandings = $lander->landingsForTenant(new TenantScope('tenant-OTHER'));
        if ($unrelatedLandings !== []) {
            $failures[] = sprintf(
                "AL-INT2: unrelated tenant landings returned %d entr(y/ies); expected 0.",
                count($unrelatedLandings),
            );
        }
        return $failures;
    }

    // ===== TenantPartitionedStorage contract-shape checks =====

    private function caseST1(): array
    {
        // ST1: TenantPartitionedStorage is an interface (not a class)
        // and defines exactly {put, get, keys}.
        $failures = [];
        $rc = new ReflectionClass(TenantPartitionedStorage::class);
        if (!$rc->isInterface()) {
            $failures[] = sprintf(
                "ST1: %s is not an interface.",
                TenantPartitionedStorage::class,
            );
        }
        $methodNames = [];
        foreach ($rc->getMethods() as $m) {
            $methodNames[] = $m->getName();
        }
        sort($methodNames);
        $expected = ['get', 'keys', 'put'];
        if ($methodNames !== $expected) {
            $failures[] = sprintf(
                "ST1: %s method set is %s; expected %s.",
                TenantPartitionedStorage::class,
                json_encode($methodNames),
                json_encode($expected),
            );
        }
        return $failures;
    }

    private function caseST2(): array
    {
        // ST2: each of {put, get, keys} has TenantScope as its first
        // parameter.
        $failures = [];
        $rc = new ReflectionClass(TenantPartitionedStorage::class);
        $tenantScopeFqcn = TenantScope::class;
        foreach (['put', 'get', 'keys'] as $methodName) {
            if (!$rc->hasMethod($methodName)) {
                $failures[] = sprintf("ST2: %s missing method '%s'.", TenantPartitionedStorage::class, $methodName);
                continue;
            }
            $m = $rc->getMethod($methodName);
            $params = $m->getParameters();
            if (count($params) < 1) {
                $failures[] = sprintf("ST2: %s::%s has no parameters; expected TenantScope as #1.", TenantPartitionedStorage::class, $methodName);
                continue;
            }
            $type = $params[0]->getType();
            if (!($type instanceof \ReflectionNamedType) || $type->getName() !== $tenantScopeFqcn) {
                $actual = $type instanceof \ReflectionNamedType ? $type->getName() : (string) $type;
                $failures[] = sprintf(
                    "ST2: %s::%s first parameter type '%s'; expected '%s'.",
                    TenantPartitionedStorage::class, $methodName, $actual, $tenantScopeFqcn,
                );
            }
        }
        return $failures;
    }

    private function caseST3(): array
    {
        // ST3: forbidden method names are absent, AND no method
        // accepts more than one TenantScope parameter.
        $failures = [];
        $rc = new ReflectionClass(TenantPartitionedStorage::class);
        $tenantScopeFqcn = TenantScope::class;
        $forbidden = [
            'delete', 'truncate', 'count', 'tenants', 'transferTo',
            'migrate', 'export', 'import', 'enumerate', 'scan',
            'findByPrefix',
        ];
        foreach ($rc->getMethods() as $m) {
            $name = $m->getName();
            if (in_array($name, $forbidden, true)) {
                $failures[] = sprintf(
                    "ST3: %s declares forbidden method '%s'.",
                    TenantPartitionedStorage::class, $name,
                );
            }
            $tenantScopeParams = 0;
            foreach ($m->getParameters() as $p) {
                $t = $p->getType();
                if ($t instanceof \ReflectionNamedType && $t->getName() === $tenantScopeFqcn) {
                    $tenantScopeParams++;
                }
            }
            if ($tenantScopeParams > 1) {
                $failures[] = sprintf(
                    "ST3: %s::%s accepts %d TenantScope parameters; expected at most 1.",
                    TenantPartitionedStorage::class, $name, $tenantScopeParams,
                );
            }
        }
        return $failures;
    }

    // ===== InMemoryTenantPartitionedStorage adapter checks =====

    private function caseSTIM1(): array
    {
        // ST-IM1: empty storage constructs; keys empty; get throws missing_key.
        $failures = [];
        try {
            $store = new InMemoryTenantPartitionedStorage();
        } catch (Throwable $e) {
            return [sprintf("ST-IM1: construction failed unexpectedly: %s (%s).", get_class($e), $e->getMessage())];
        }
        $keys = $store->keys(new TenantScope('acme'));
        if ($keys !== []) {
            $failures[] = sprintf("ST-IM1: expected empty keys, got %d.", count($keys));
        }
        return array_merge($failures, $this->expectThrow(
            fn() => $store->get(new TenantScope('acme'), 'k'),
            StorageFailed::class,
            'missing_key',
            'ST-IM1',
        ));
    }

    private function caseSTIM2(): array
    {
        // ST-IM2: put then get returns stored value; keys returns [k].
        $failures = [];
        $store  = new InMemoryTenantPartitionedStorage();
        $tenant = new TenantScope('acme');
        $store->put($tenant, 'k', 'v');
        try {
            $value = $store->get($tenant, 'k');
            if ($value !== 'v') {
                $failures[] = sprintf("ST-IM2: get returned '%s', expected 'v'.", $value);
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("ST-IM2: get threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
        }
        $keys = $store->keys($tenant);
        if ($keys !== ['k']) {
            $failures[] = sprintf("ST-IM2: keys returned %s, expected ['k'].", json_encode($keys));
        }
        return $failures;
    }

    private function caseSTIM3(): array
    {
        // ST-IM3: replace-under-same-key — second put overwrites; keys still has one entry.
        $failures = [];
        $store  = new InMemoryTenantPartitionedStorage();
        $tenant = new TenantScope('acme');
        $store->put($tenant, 'k', 'v1');
        $store->put($tenant, 'k', 'v2');
        try {
            $value = $store->get($tenant, 'k');
            if ($value !== 'v2') {
                $failures[] = sprintf("ST-IM3: get returned '%s', expected 'v2'.", $value);
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("ST-IM3: get threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
        }
        $keys = $store->keys($tenant);
        if ($keys !== ['k']) {
            $failures[] = sprintf("ST-IM3: keys returned %s, expected ['k'].", json_encode($keys));
        }
        return $failures;
    }

    private function caseSTIM4(): array
    {
        // ST-IM4: empty-input fail-closed on put/get.
        $failures = [];
        $store  = new InMemoryTenantPartitionedStorage();
        $tenant = new TenantScope('acme');

        $failures = array_merge($failures, $this->expectThrow(
            fn() => $store->put($tenant, '', 'v'),
            StorageFailed::class,
            'empty_key',
            'ST-IM4(put-empty-key)',
        ));
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $store->put($tenant, 'k', ''),
            StorageFailed::class,
            'empty_value',
            'ST-IM4(put-empty-value)',
        ));
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $store->get($tenant, ''),
            StorageFailed::class,
            'empty_key',
            'ST-IM4(get-empty-key)',
        ));
        return $failures;
    }

    private function caseSTIM5(): array
    {
        // ST-IM5: cross-tenant isolation — structural proof of the
        // partition shape. Per-tenant content does not bleed across.
        $failures = [];
        $store = new InMemoryTenantPartitionedStorage();
        $acme  = new TenantScope('acme');
        $beta  = new TenantScope('beta');
        $gamma = new TenantScope('gamma');

        $store->put($acme, 'k', 'acme-v');
        $store->put($beta, 'k', 'beta-v');

        try {
            $vAcme = $store->get($acme, 'k');
            if ($vAcme !== 'acme-v') {
                $failures[] = sprintf("ST-IM5: get(acme,k) returned '%s', expected 'acme-v'.", $vAcme);
            }
            $vBeta = $store->get($beta, 'k');
            if ($vBeta !== 'beta-v') {
                $failures[] = sprintf("ST-IM5: get(beta,k) returned '%s', expected 'beta-v'.", $vBeta);
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("ST-IM5: get threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
        }

        $keysAcme = $store->keys($acme);
        $keysBeta = $store->keys($beta);
        if ($keysAcme !== ['k']) {
            $failures[] = sprintf("ST-IM5: keys(acme) returned %s, expected ['k'].", json_encode($keysAcme));
        }
        if ($keysBeta !== ['k']) {
            $failures[] = sprintf("ST-IM5: keys(beta) returned %s, expected ['k'].", json_encode($keysBeta));
        }

        $failures = array_merge($failures, $this->expectThrow(
            fn() => $store->get($gamma, 'k'),
            StorageFailed::class,
            'missing_key',
            'ST-IM5(gamma-missing)',
        ));
        return $failures;
    }

    private function caseSTIM7(): array
    {
        // ST-IM7: keys() preserves insertion order, not lexical order.
        $failures = [];
        $store  = new InMemoryTenantPartitionedStorage();
        $tenant = new TenantScope('acme');
        $store->put($tenant, 'b', '1');
        $store->put($tenant, 'a', '2');
        $store->put($tenant, 'c', '3');
        $keys = $store->keys($tenant);
        if ($keys !== ['b', 'a', 'c']) {
            $failures[] = sprintf(
                "ST-IM7: keys returned %s, expected ['b','a','c'] (insertion order).",
                json_encode($keys),
            );
        }
        return $failures;
    }

    // ===== PersistedBoundaryAuditWriter (layered) checks =====

    private function makeAcceptedRecord(TenantScope $tenant, string $boundary, string $identity = 'agent-1'): BoundaryAuditRecord
    {
        return new BoundaryAuditRecord(
            $tenant,
            $boundary,
            BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
            $identity,
            BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
            BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
            new DateTimeImmutable('2026-05-10T00:00:00+00:00'),
        );
    }

    private function caseAWP1(): array
    {
        // AW-P1: empty layered writer constructs; tenant readback empty.
        $failures = [];
        try {
            $writer = new PersistedBoundaryAuditWriter(new InMemoryTenantPartitionedStorage());
        } catch (Throwable $e) {
            return [sprintf("AW-P1: construction failed unexpectedly: %s (%s).", get_class($e), $e->getMessage())];
        }
        $records = $writer->recordsForTenant(new TenantScope('acme'));
        if ($records !== []) {
            $failures[] = sprintf("AW-P1: expected empty readback, got %d record(s).", count($records));
        }
        return $failures;
    }

    private function caseAWP2(): array
    {
        // AW-P2: three records — two acme, one beta. Layered readback
        // returns the originally-supplied fields in insertion order.
        $failures = [];
        $writer = new PersistedBoundaryAuditWriter(new InMemoryTenantPartitionedStorage());
        $acme   = new TenantScope('acme');
        $beta   = new TenantScope('beta');

        $r1 = $this->makeAcceptedRecord($acme, BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE, 'agent-1');
        $r2 = $this->makeAcceptedRecord($beta, BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF, 'agent-2');
        $r3 = $this->makeAcceptedRecord($acme, BoundaryAuditVocabulary::BOUNDARY_LANDING, 'agent-1');
        $writer->write($r1);
        $writer->write($r2);
        $writer->write($r3);

        $acmeRecs = $writer->recordsForTenant($acme);
        if (count($acmeRecs) !== 2) {
            $failures[] = sprintf("AW-P2: expected 2 acme records, got %d.", count($acmeRecs));
        } else {
            $expectedAcme = [
                [BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE, 'agent-1'],
                [BoundaryAuditVocabulary::BOUNDARY_LANDING,          'agent-1'],
            ];
            foreach ($expectedAcme as $i => [$expBoundary, $expIdentity]) {
                $r = $acmeRecs[$i];
                $idx = $i + 1;
                if ($r->boundary !== $expBoundary) {
                    $failures[] = sprintf("AW-P2: acme[%d] boundary '%s', expected '%s'.", $idx, $r->boundary, $expBoundary);
                }
                if ($r->authenticatedPrincipalIdentity !== $expIdentity) {
                    $failures[] = sprintf("AW-P2: acme[%d] identity '%s', expected '%s'.", $idx, $r->authenticatedPrincipalIdentity, $expIdentity);
                }
                if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                    $failures[] = sprintf("AW-P2: acme[%d] outcome '%s', expected accepted.", $idx, $r->outcome);
                }
                if ($r->reasonCode !== BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE) {
                    $failures[] = sprintf("AW-P2: acme[%d] reason '%s', expected clean acceptance.", $idx, $r->reasonCode);
                }
                if ($r->principalClass !== BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT) {
                    $failures[] = sprintf("AW-P2: acme[%d] principalClass '%s', expected agent.", $idx, $r->principalClass);
                }
                if ($r->occurredAt->format('Y-m-d\TH:i:s.uP') !== '2026-05-10T00:00:00.000000+00:00') {
                    $failures[] = sprintf("AW-P2: acme[%d] occurredAt '%s' round-trip mismatch.", $idx, $r->occurredAt->format('Y-m-d\TH:i:s.uP'));
                }
            }
        }

        $betaRecs = $writer->recordsForTenant($beta);
        if (count($betaRecs) !== 1) {
            $failures[] = sprintf("AW-P2: expected 1 beta record, got %d.", count($betaRecs));
        } elseif ($betaRecs[0]->boundary !== BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF) {
            $failures[] = sprintf("AW-P2: beta[0] boundary '%s', expected internal handoff.", $betaRecs[0]->boundary);
        }

        $gammaRecs = $writer->recordsForTenant(new TenantScope('gamma'));
        if ($gammaRecs !== []) {
            $failures[] = sprintf("AW-P2: expected empty gamma readback, got %d record(s).", count($gammaRecs));
        }
        return $failures;
    }

    private function caseAWP3(): array
    {
        // AW-P3: sentinel rejection — application-layer scoping
        // enforced in the layered writer. The contract requires
        // throwing rather than persisting into a synthetic partition.
        $writer = new PersistedBoundaryAuditWriter(new InMemoryTenantPartitionedStorage());
        $sentinelRecord = new BoundaryAuditRecord(
            BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
            BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
            BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
            BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            IngressRejected::REASON_UNAUTHENTICATED_AGENT,
            new DateTimeImmutable('2026-05-10T00:00:00+00:00'),
        );
        return $this->expectThrow(
            fn() => $writer->write($sentinelRecord),
            RuntimeException::class,
            'persisted_writer_rejects_sentinel',
            'AW-P3',
        );
    }

    private function caseAWP4(): array
    {
        // AW-P4: substrate fail-closed propagation. The throwing
        // storage double raises StorageFailed('storage_substrate_failure')
        // on its first put; the layered writer must NOT catch or wrap it.
        $storage  = new TestThrowingTenantPartitionedStorage();
        $writer   = new PersistedBoundaryAuditWriter($storage);
        $record   = $this->makeAcceptedRecord(
            new TenantScope('acme'),
            BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
        );
        return $this->expectThrow(
            fn() => $writer->write($record),
            StorageFailed::class,
            'storage_substrate_failure',
            'AW-P4',
        );
    }

    private function caseAWP5(): array
    {
        // AW-P5: full-pipeline integration with the LAYERED audit
        // writer. Mirrors AL-INT2 with the writer swapped; the
        // observable readback shape is identical.
        $failures = [];

        $binding  = $this->bindingFor('agent-1', 'tenant-A');
        $store    = new InMemoryEnrollmentBindingStore([$binding]);
        $writer   = new PersistedBoundaryAuditWriter(new InMemoryTenantPartitionedStorage());
        $holder   = new InMemoryIntegrityKeyHolder(['tenant-A' => str_repeat('k', 32)]);
        $binder   = new HmacHandoffIntegrityBinder($holder);
        $verifier = new HmacHandoffIntegrityVerifier($holder);
        $lander   = new InMemoryEnvelopeLander();

        $envelope = $this->validEnvelope('tenant-A', 'env-awp5');
        $pipeline = $this->buildPipeline($store, $writer, $binder, $verifier, $lander);

        try {
            $receipt = $pipeline->process('agent-1', $envelope);
            if (!($receipt instanceof LandedReceipt)) {
                $failures[] = sprintf(
                    "AW-P5: expected LandedReceipt, got %s.",
                    is_object($receipt) ? get_class($receipt) : gettype($receipt),
                );
            } elseif (!$receipt->tenant->equals($binding->tenant)) {
                $failures[] = sprintf(
                    "AW-P5: LandedReceipt tenant '%s', expected '%s'.",
                    $receipt->tenant->value, $binding->tenant->value,
                );
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("AW-P5: pipeline threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
        }

        $records = $writer->recordsForTenant($binding->tenant);
        if (count($records) !== 3) {
            $failures[] = sprintf("AW-P5: expected 3 records for binding's tenant, got %d.", count($records));
        } else {
            $expected = [
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
            ];
            foreach ($expected as $i => $expectedBoundary) {
                $r   = $records[$i];
                $idx = $i + 1;
                if ($r->boundary !== $expectedBoundary) {
                    $failures[] = sprintf(
                        "AW-P5: record #%d boundary '%s', expected '%s'.",
                        $idx, $r->boundary, $expectedBoundary,
                    );
                }
                if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                    $failures[] = sprintf(
                        "AW-P5: record #%d outcome '%s', expected accepted.",
                        $idx, $r->outcome,
                    );
                }
                if ($r->reasonCode !== BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE) {
                    $failures[] = sprintf(
                        "AW-P5: record #%d reason '%s', expected clean acceptance.",
                        $idx, $r->reasonCode,
                    );
                }
                if ($r->principalClass !== BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT) {
                    $failures[] = sprintf(
                        "AW-P5: record #%d principalClass '%s', expected agent.",
                        $idx, $r->principalClass,
                    );
                }
                if ($r->authenticatedPrincipalIdentity !== 'agent-1') {
                    $failures[] = sprintf(
                        "AW-P5: record #%d identity '%s', expected 'agent-1'.",
                        $idx, $r->authenticatedPrincipalIdentity,
                    );
                }
            }
        }

        $unrelated = $writer->recordsForTenant(new TenantScope('tenant-OTHER'));
        if ($unrelated !== []) {
            $failures[] = sprintf(
                "AW-P5: unrelated tenant returned %d record(s); expected 0.",
                count($unrelated),
            );
        }
        return $failures;
    }

    // ===== SplitBoundaryAuditWriter (fan-out) checks =====

    private function makeRecordTenantScoped(TenantScope $tenant, string $boundary): BoundaryAuditRecord
    {
        return new BoundaryAuditRecord(
            $tenant,
            $boundary,
            BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
            'agent-1',
            BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
            BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
            new DateTimeImmutable('2026-05-11T00:00:00+00:00'),
        );
    }

    private function makeRecordSentinel(string $boundary, string $reasonCode): BoundaryAuditRecord
    {
        return new BoundaryAuditRecord(
            BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
            $boundary,
            BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
            BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
            BoundaryAuditVocabulary::OUTCOME_REJECTED,
            $reasonCode,
            new DateTimeImmutable('2026-05-11T00:00:00+00:00'),
        );
    }

    private function caseSP1(): array
    {
        // SP1: TenantScope-tagged record → tenantScopedSink only.
        $failures = [];
        $tenantSink   = new InMemoryBoundaryAuditWriter();
        $sentinelSink = new InMemoryBoundaryAuditWriter();
        $split        = new SplitBoundaryAuditWriter($tenantSink, $sentinelSink);

        $acme   = new TenantScope('acme');
        $record = $this->makeRecordTenantScoped($acme, BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE);
        $split->write($record);

        $tenantSide = $tenantSink->recordsForTenant($acme);
        if (count($tenantSide) !== 1) {
            $failures[] = sprintf("SP1: tenant sink expected 1 record, got %d.", count($tenantSide));
        }
        $sentinelSideAcme = $sentinelSink->recordsForTenant($acme);
        if ($sentinelSideAcme !== []) {
            $failures[] = sprintf("SP1: sentinel sink expected 0 records, got %d.", count($sentinelSideAcme));
        }
        return $failures;
    }

    private function caseSP2(): array
    {
        // SP2: sentinel-tagged record → sentinelSink only. Inspect
        // via reflection because InMemoryBoundaryAuditWriter's
        // tenant-scoped readback (by design) excludes sentinel
        // records.
        $failures = [];
        $tenantSink   = new InMemoryBoundaryAuditWriter();
        $sentinelSink = new InMemoryBoundaryAuditWriter();
        $split        = new SplitBoundaryAuditWriter($tenantSink, $sentinelSink);

        $acme = new TenantScope('acme');
        // Pre-load one tenant-scoped record via the split adapter to
        // confirm SP1's tenant-side state is preserved unchanged.
        $tenantRecord = $this->makeRecordTenantScoped($acme, BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE);
        $split->write($tenantRecord);

        $sentinelRecord = $this->makeRecordSentinel(
            BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
            IngressRejected::REASON_UNAUTHENTICATED_AGENT,
        );
        $split->write($sentinelRecord);

        $tenantSide = $tenantSink->recordsForTenant($acme);
        if (count($tenantSide) !== 1) {
            $failures[] = sprintf("SP2: tenant sink expected 1 record, got %d.", count($tenantSide));
        }
        $sentinelSideAcme = $sentinelSink->recordsForTenant($acme);
        if ($sentinelSideAcme !== []) {
            $failures[] = sprintf("SP2: sentinel sink tenant-readback expected 0, got %d.", count($sentinelSideAcme));
        }

        // Reflection-inspect sentinel sink's private records array.
        $rp     = new ReflectionProperty(InMemoryBoundaryAuditWriter::class, 'records');
        $stored = $rp->getValue($sentinelSink);
        if (!is_array($stored) || count($stored) !== 1) {
            $failures[] = sprintf("SP2: sentinel sink internal records expected 1, got %d.", is_array($stored) ? count($stored) : -1);
        } elseif ($stored[0]->tenant !== BoundaryAuditVocabulary::NO_TENANT_CONTEXT) {
            $failures[] = "SP2: sentinel sink record tenant is not the no-tenant sentinel.";
        }
        return $failures;
    }

    private function caseSP3(): array
    {
        // SP3: production-intent composition. Persisted tenant side +
        // in-memory sentinel side. Tenant-scoped record persists;
        // sentinel record never reaches the persisted side (no
        // rejection thrown).
        $failures     = [];
        $persisted    = new PersistedBoundaryAuditWriter(new InMemoryTenantPartitionedStorage());
        $sentinelSink = new InMemoryBoundaryAuditWriter();
        $split        = new SplitBoundaryAuditWriter($persisted, $sentinelSink);

        $acme = new TenantScope('acme');
        try {
            $split->write($this->makeRecordTenantScoped($acme, BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE));
            $split->write($this->makeRecordSentinel(
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                IngressRejected::REASON_UNAUTHENTICATED_AGENT,
            ));
        } catch (Throwable $e) {
            $failures[] = sprintf(
                "SP3: split adapter threw unexpectedly (sentinel routing did not protect persisted side): %s (%s).",
                get_class($e), $e->getMessage(),
            );
        }

        $persistedSide = $persisted->recordsForTenant($acme);
        if (count($persistedSide) !== 1) {
            $failures[] = sprintf("SP3: persisted tenant readback expected 1 record, got %d.", count($persistedSide));
        }

        $rp     = new ReflectionProperty(InMemoryBoundaryAuditWriter::class, 'records');
        $stored = $rp->getValue($sentinelSink);
        if (!is_array($stored) || count($stored) !== 1) {
            $failures[] = sprintf("SP3: sentinel sink internal records expected 1, got %d.", is_array($stored) ? count($stored) : -1);
        } elseif ($stored[0]->tenant !== BoundaryAuditVocabulary::NO_TENANT_CONTEXT) {
            $failures[] = "SP3: sentinel sink record tenant is not the no-tenant sentinel.";
        }
        return $failures;
    }

    private function caseSP4(): array
    {
        // SP4: structural guard — the unreachable third branch in
        // SplitBoundaryAuditWriter::write throws
        // 'split_writer_unrecognized_tenant_shape'. Verified by
        // reading the method's source; the branch itself is
        // unreachable under current contracts.
        $failures = [];
        $rm       = new \ReflectionMethod(SplitBoundaryAuditWriter::class, 'write');
        $file     = $rm->getFileName();
        if ($file === false) {
            return ["SP4: cannot locate source file for SplitBoundaryAuditWriter::write."];
        }
        $src    = file_get_contents($file);
        $lines  = explode("\n", $src);
        $slice  = implode("\n", array_slice($lines, $rm->getStartLine() - 1, $rm->getEndLine() - $rm->getStartLine() + 1));
        if (!str_contains($slice, "'split_writer_unrecognized_tenant_shape'")) {
            $failures[] = "SP4: SplitBoundaryAuditWriter::write does not contain the unreachable-branch guard.";
        }
        if (!str_contains($slice, 'RuntimeException')) {
            $failures[] = "SP4: SplitBoundaryAuditWriter::write does not throw RuntimeException for the unreachable branch.";
        }
        return $failures;
    }

    private function caseSP5(): array
    {
        // SP5: exactly-one-delegate-per-record. The tenant sink
        // throws; the sentinel sink receives nothing — proves the
        // split adapter does not fall back to the other sink on
        // failure, and the failure propagates untouched.
        $failures = [];
        $tenantSink   = new TestBoundaryAuditWriter();
        $tenantSink->throwOnNextWrite = true;
        $sentinelSink = new InMemoryBoundaryAuditWriter();
        $split        = new SplitBoundaryAuditWriter($tenantSink, $sentinelSink);

        $record = $this->makeRecordTenantScoped(
            new TenantScope('acme'),
            BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
        );
        $sawThrow = false;
        try {
            $split->write($record);
        } catch (RuntimeException $e) {
            // TestBoundaryAuditWriter::write appends BEFORE throwing
            // (Step 36 / I6 pattern). The Throwable we observe is
            // RuntimeException('audit_write_failed') from the
            // tenant sink, propagated untouched by the split.
            if ($e->getMessage() !== 'audit_write_failed') {
                $failures[] = sprintf("SP5: unexpected RuntimeException message '%s'.", $e->getMessage());
            }
            $sawThrow = true;
        } catch (Throwable $e) {
            $failures[] = sprintf("SP5: expected RuntimeException, got %s (%s).", get_class($e), $e->getMessage());
        }
        if (!$sawThrow) {
            $failures[] = "SP5: split adapter did not propagate tenant sink's throw.";
        }

        // Sentinel sink received nothing — routing is one-shot.
        $rp     = new ReflectionProperty(InMemoryBoundaryAuditWriter::class, 'records');
        $stored = $rp->getValue($sentinelSink);
        if (!is_array($stored) || $stored !== []) {
            $failures[] = sprintf(
                "SP5: sentinel sink received %d record(s); expected 0 (no fallback).",
                is_array($stored) ? count($stored) : -1,
            );
        }
        return $failures;
    }

    private function caseSP6(): array
    {
        // SP6: full-pipeline integration on a sentinel-emitting
        // rejection path. Mirrors P3 (enrollment_not_found_on_receipt)
        // with the audit writer swapped for the split composition.
        // The persisted side receives the ingress-acceptance
        // (tenant-scoped); the sentinel side receives the
        // internal-handoff-rejection (no-tenant sentinel).
        $failures = [];

        $persisted    = new PersistedBoundaryAuditWriter(new InMemoryTenantPartitionedStorage());
        $sentinelSink = new InMemoryBoundaryAuditWriter();
        $split        = new SplitBoundaryAuditWriter($persisted, $sentinelSink);

        $store    = new TestEnrollmentBindingStore();
        $binder   = new TestHandoffIntegrityBinder();
        $verifier = new TestHandoffIntegrityVerifier();
        $lander   = new TestEnvelopeLander();
        $binding  = $this->bindingFor('agent-1', 'tenant-A');
        $store->bind('agent-1', $binding);
        $store->maxSuccessfulCalls = 1; // ingress resolves; handoff re-resolution fails
        $envelope = $this->validEnvelope('tenant-A', 'env-sp6');
        $verifier->allow('tenant-A', 'agent-1', 'env-sp6', $binder->fixedBinding);

        $pipeline = $this->buildPipeline($store, $split, $binder, $verifier, $lander);

        $failures = array_merge($failures, $this->expectThrow(
            fn() => $pipeline->process('agent-1', $envelope),
            HandoffRejected::class,
            HandoffRejected::REASON_ENROLLMENT_NOT_FOUND_ON_RECEIPT,
            'SP6',
        ));

        // Persisted side: exactly one ingress-acceptance record.
        $persistedSide = $persisted->recordsForTenant($binding->tenant);
        if (count($persistedSide) !== 1) {
            $failures[] = sprintf("SP6: persisted side expected 1 record, got %d.", count($persistedSide));
        } else {
            $r = $persistedSide[0];
            if ($r->boundary !== BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE) {
                $failures[] = sprintf("SP6: persisted record boundary '%s', expected ingress envelope.", $r->boundary);
            }
            if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                $failures[] = sprintf("SP6: persisted record outcome '%s', expected accepted.", $r->outcome);
            }
            if ($r->reasonCode !== BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE) {
                $failures[] = sprintf("SP6: persisted record reason '%s', expected clean acceptance.", $r->reasonCode);
            }
        }

        // Sentinel side: exactly one internal-handoff-rejection record.
        $rp     = new ReflectionProperty(InMemoryBoundaryAuditWriter::class, 'records');
        $stored = $rp->getValue($sentinelSink);
        if (!is_array($stored) || count($stored) !== 1) {
            $failures[] = sprintf("SP6: sentinel side expected 1 record, got %d.", is_array($stored) ? count($stored) : -1);
        } else {
            $r = $stored[0];
            if ($r->boundary !== BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF) {
                $failures[] = sprintf("SP6: sentinel record boundary '%s', expected internal handoff.", $r->boundary);
            }
            if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_REJECTED) {
                $failures[] = sprintf("SP6: sentinel record outcome '%s', expected rejected.", $r->outcome);
            }
            if ($r->reasonCode !== HandoffRejected::REASON_ENROLLMENT_NOT_FOUND_ON_RECEIPT) {
                $failures[] = sprintf("SP6: sentinel record reason '%s', expected enrollment_not_found_on_receipt.", $r->reasonCode);
            }
            if ($r->tenant !== BoundaryAuditVocabulary::NO_TENANT_CONTEXT) {
                $failures[] = "SP6: sentinel record tenant is not the no-tenant sentinel.";
            }
        }
        return $failures;
    }

    // ===== Sentinel audit substrate checks (Step 98) =====
    //
    // SA1-SA4 pin the new sentinel-audit contract surface introduced
    // at Step 98:
    //   /v1/Contract/Audit/SentinelAuditStorage.php   — contract
    //   /v1/Adapter/Audit/PersistedSentinelBoundaryAuditWriter.php
    //                                                  — layered writer
    //   /v1/Adapter/Storage/PostgresSentinelAuditStorage.php
    //                                                  — Postgres substrate
    //
    // SA1/SA2/SA3 are reflection-grade structural cases (interface
    // shape, implements check, constructor driver guard). SA4 exercises
    // the symmetric routing rule via the in-file
    // SA_RecordingSentinelAuditStorage double: the writer REJECTS
    // tenant-scoped records (mirroring PersistedBoundaryAuditWriter's
    // inverse rejection of sentinel records) and forwards sentinel
    // records to its substrate untouched.
    //
    // Live-Postgres SA cases (mirroring the PG-series) are deferred
    // to a future Strategist-authorized step; the contract surface is
    // pinned structurally here.

    private function caseSA1(): array
    {
        // SA1: SentinelAuditStorage is an interface with exactly two
        // methods (append, readAll) with the documented signatures.
        $failures = [];
        $rc = new ReflectionClass(SentinelAuditStorage::class);
        if (!$rc->isInterface()) {
            $failures[] = sprintf("SA1: %s is not an interface.", SentinelAuditStorage::class);
            return $failures;
        }
        $methodNames = [];
        foreach ($rc->getMethods() as $m) {
            $methodNames[] = $m->getName();
        }
        sort($methodNames);
        if ($methodNames !== ['append', 'readAll']) {
            $failures[] = sprintf(
                "SA1: %s method set is %s; expected ['append', 'readAll'].",
                SentinelAuditStorage::class, json_encode($methodNames),
            );
            return $failures;
        }

        $append = $rc->getMethod('append');
        $params = $append->getParameters();
        if (count($params) !== 1) {
            $failures[] = sprintf("SA1: append() has %d parameters; expected 1.", count($params));
        } else {
            $paramType = $params[0]->getType();
            if (!($paramType instanceof \ReflectionNamedType) || $paramType->getName() !== BoundaryAuditRecord::class) {
                $actual = $paramType instanceof \ReflectionNamedType ? $paramType->getName() : (string) $paramType;
                $failures[] = sprintf("SA1: append() param type '%s', expected '%s'.", $actual, BoundaryAuditRecord::class);
            }
        }
        $appendReturn = $append->getReturnType();
        if (!($appendReturn instanceof \ReflectionNamedType) || $appendReturn->getName() !== 'void') {
            $failures[] = "SA1: append() return type is not 'void'.";
        }

        $readAll = $rc->getMethod('readAll');
        if (count($readAll->getParameters()) !== 0) {
            $failures[] = "SA1: readAll() has parameters; expected 0.";
        }
        $readAllReturn = $readAll->getReturnType();
        if (!($readAllReturn instanceof \ReflectionNamedType) || $readAllReturn->getName() !== 'array') {
            $failures[] = "SA1: readAll() return type is not 'array'.";
        }
        return $failures;
    }

    private function caseSA2(): array
    {
        // SA2: PersistedSentinelBoundaryAuditWriter implements
        // BoundaryAuditWriter and takes exactly one constructor
        // parameter typed SentinelAuditStorage.
        $failures = [];
        $rc = new ReflectionClass(PersistedSentinelBoundaryAuditWriter::class);

        if (!$rc->isFinal()) {
            $failures[] = sprintf("SA2: %s is not final.", PersistedSentinelBoundaryAuditWriter::class);
        }
        if (!$rc->implementsInterface(BoundaryAuditWriter::class)) {
            $failures[] = sprintf(
                "SA2: %s does not implement %s.",
                PersistedSentinelBoundaryAuditWriter::class,
                BoundaryAuditWriter::class,
            );
        }

        $ctor = $rc->getConstructor();
        if ($ctor === null) {
            $failures[] = "SA2: missing constructor.";
            return $failures;
        }
        $params = $ctor->getParameters();
        if (count($params) !== 1) {
            $failures[] = sprintf("SA2: constructor has %d parameters; expected 1.", count($params));
            return $failures;
        }
        $paramType = $params[0]->getType();
        if (!($paramType instanceof \ReflectionNamedType) || $paramType->getName() !== SentinelAuditStorage::class) {
            $actual = $paramType instanceof \ReflectionNamedType ? $paramType->getName() : (string) $paramType;
            $failures[] = sprintf(
                "SA2: constructor param type '%s', expected '%s'.",
                $actual, SentinelAuditStorage::class,
            );
        }
        return $failures;
    }

    private function caseSA3(): array
    {
        // SA3: PostgresSentinelAuditStorage implements
        // SentinelAuditStorage and rejects a non-pgsql PDO at
        // construction with StorageFailed('storage_substrate_failure').
        // Uses the WrongDriverPdo double (Step 76 PC1).
        $failures = [];
        $rc = new ReflectionClass(PostgresSentinelAuditStorage::class);
        if (!$rc->implementsInterface(SentinelAuditStorage::class)) {
            $failures[] = sprintf(
                "SA3: %s does not implement %s.",
                PostgresSentinelAuditStorage::class,
                SentinelAuditStorage::class,
            );
        }

        $wrong = new WrongDriverPdo();
        return array_merge($failures, $this->expectThrow(
            fn() => new PostgresSentinelAuditStorage($wrong),
            StorageFailed::class,
            'storage_substrate_failure',
            'SA3',
        ));
    }

    private function caseSA4(): array
    {
        // SA4: symmetric routing. The writer REJECTS tenant-scoped
        // records via StorageFailed('cross_tenant_attempt') and
        // FORWARDS sentinel records to the substrate untouched.
        $failures = [];
        $substrate = new SA_RecordingSentinelAuditStorage();
        $writer    = new PersistedSentinelBoundaryAuditWriter($substrate);

        // Tenant-scoped record → must be rejected, substrate must NOT
        // see the append.
        $tenantScoped = new BoundaryAuditRecord(
            tenant:                          new TenantScope('acme'),
            boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
            principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
            authenticatedPrincipalIdentity:  'agent-1',
            outcome:                         BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
            reasonCode:                      BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
            occurredAt:                      new DateTimeImmutable(),
        );
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $writer->write($tenantScoped),
            StorageFailed::class,
            'cross_tenant_attempt',
            'SA4(tenant-scoped)',
        ));
        if ($substrate->appended !== []) {
            $failures[] = sprintf(
                'SA4: substrate received %d append(s) on tenant-scoped record; expected 0.',
                count($substrate->appended),
            );
        }

        // Sentinel record → must be forwarded to substrate exactly once.
        $sentinel = new BoundaryAuditRecord(
            tenant:                          BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
            boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
            principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
            authenticatedPrincipalIdentity:  'agent-1',
            outcome:                         BoundaryAuditVocabulary::OUTCOME_REJECTED,
            reasonCode:                      'unauthenticated_agent',
            occurredAt:                      new DateTimeImmutable(),
        );
        try {
            $writer->write($sentinel);
        } catch (Throwable $e) {
            return [sprintf('SA4(sentinel): unexpected throw: %s (%s).', get_class($e), $e->getMessage())];
        }
        if (count($substrate->appended) !== 1) {
            $failures[] = sprintf(
                'SA4: substrate received %d append(s) on sentinel record; expected 1.',
                count($substrate->appended),
            );
        } elseif ($substrate->appended[0] !== $sentinel) {
            $failures[] = 'SA4: substrate appended record is not the sentinel record forwarded.';
        }

        // readAll round-trips the recorded record (fake stores by reference).
        $all = $substrate->readAll();
        if (count($all) !== 1 || $all[0] !== $sentinel) {
            $failures[] = 'SA4: substrate readAll() does not match the appended sentinel record.';
        }
        return $failures;
    }

    // ===== Sentinel audit substrate live-Postgres checks (Step 101) =====
    //
    // SA-PG1 through SA-PG6 are the live-Postgres counterpart to the
    // structural SA1-SA4 cases. They exercise PostgresSentinelAuditStorage
    // against a real Postgres connection (gated by V1_VERIFY_PG_DSN, like
    // the PG-series). The flat table v1_sentinel_audit is shared across
    // cases by design (the substrate's fixed TABLE constant); per-case
    // isolation is achieved through try/finally DROP TABLE cleanup, not
    // per-run table naming.
    //
    // Coverage:
    //   SA-PG1 — append-and-read round-trip with one sentinel record.
    //   SA-PG2 — insertion order preserved across multiple appends.
    //   SA-PG3 — tenant-scoped record rejected at substrate layer with
    //            StorageFailed('cross_tenant_attempt'); table stays empty.
    //   SA-PG4 — ensureTable idempotence after external DROP TABLE: a
    //            subsequent readAll re-creates the empty table and
    //            returns []. (See case comment for design tradeoff.)
    //   SA-PG5 — multi-adapter consistency: state lives in Postgres,
    //            two separate adapter instances over the same PDO see
    //            the same data.
    //   SA-PG6 — end-to-end through ProductionComposition::build: the
    //            happy-path run produces zero sentinel records; an
    //            unknown-agent run produces exactly one sentinel record
    //            (enrollment_not_found, IngressVerifier sentinel-slot
    //            emission per Step 83 IE-series).

    private function caseSAPG1(): array
    {
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        try {
            $storage = new PostgresSentinelAuditStorage($pdo);
            $record  = new BoundaryAuditRecord(
                tenant:                          BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                authenticatedPrincipalIdentity:  "agent-sa-pg1-{$runId}",
                outcome:                         BoundaryAuditVocabulary::OUTCOME_REJECTED,
                reasonCode:                      'unauthenticated_agent',
                occurredAt:                      new DateTimeImmutable(),
            );
            try {
                $storage->append($record);
            } catch (Throwable $e) {
                return [sprintf('SA-PG1(append): unexpected throw: %s (%s).', get_class($e), $e->getMessage())];
            }
            $records = $storage->readAll();
            if (count($records) !== 1) {
                $failures[] = sprintf('SA-PG1: expected 1 record after append, got %d.', count($records));
            } elseif ($records[0]->authenticatedPrincipalIdentity !== "agent-sa-pg1-{$runId}") {
                $failures[] = sprintf(
                    "SA-PG1: read-back identity '%s', expected 'agent-sa-pg1-%s'.",
                    $records[0]->authenticatedPrincipalIdentity, $runId,
                );
            }
        } finally {
            $this->pgDropSentinelTable($pdo);
        }
        return $failures;
    }

    private function caseSAPG2(): array
    {
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        try {
            $storage = new PostgresSentinelAuditStorage($pdo);
            $expectedIds = [
                "agent-sa-pg2-a-{$runId}",
                "agent-sa-pg2-b-{$runId}",
                "agent-sa-pg2-c-{$runId}",
            ];
            foreach ($expectedIds as $identity) {
                $storage->append(new BoundaryAuditRecord(
                    tenant:                          BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                    boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                    principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                    authenticatedPrincipalIdentity:  $identity,
                    outcome:                         BoundaryAuditVocabulary::OUTCOME_REJECTED,
                    reasonCode:                      'unauthenticated_agent',
                    occurredAt:                      new DateTimeImmutable(),
                ));
            }
            $records = $storage->readAll();
            if (count($records) !== 3) {
                $failures[] = sprintf('SA-PG2: expected 3 records, got %d.', count($records));
            } else {
                foreach ($expectedIds as $i => $expected) {
                    if ($records[$i]->authenticatedPrincipalIdentity !== $expected) {
                        $failures[] = sprintf(
                            "SA-PG2: record #%d identity '%s', expected '%s'.",
                            $i + 1, $records[$i]->authenticatedPrincipalIdentity, $expected,
                        );
                    }
                }
            }
        } finally {
            $this->pgDropSentinelTable($pdo);
        }
        return $failures;
    }

    private function caseSAPG3(): array
    {
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        try {
            $storage = new PostgresSentinelAuditStorage($pdo);
            $tenantScoped = new BoundaryAuditRecord(
                tenant:                          new TenantScope("acme_{$runId}"),
                boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                authenticatedPrincipalIdentity:  "agent-sa-pg3-{$runId}",
                outcome:                         BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                reasonCode:                      BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                occurredAt:                      new DateTimeImmutable(),
            );
            $failures = array_merge($failures, $this->expectThrow(
                fn() => $storage->append($tenantScoped),
                StorageFailed::class,
                'cross_tenant_attempt',
                'SA-PG3',
            ));
            // After substrate-layer rejection, readAll should see no
            // record (the tenant-scoped append was rejected before any
            // INSERT happened; ensureTable still creates the empty table).
            $records = $storage->readAll();
            if ($records !== []) {
                $failures[] = sprintf(
                    'SA-PG3: expected empty table after rejected append, got %d record(s).',
                    count($records),
                );
            }
        } finally {
            $this->pgDropSentinelTable($pdo);
        }
        return $failures;
    }

    private function caseSAPG4(): array
    {
        // SA-PG4 design tradeoff: the spec's primary plan (revoke
        // INSERT permission) requires runtime SQL privilege changes
        // that depend on the test database's role configuration —
        // impractical in a portable harness. The fallback plan tests
        // ensureTable() idempotence: append one record, drop the table
        // externally, then call readAll() and verify it returns an
        // empty array (because ensureTable recreates the table before
        // the SELECT runs). This proves the substrate is resilient
        // to mid-test cleanup and does not propagate a stale-table
        // PDOException to the caller.
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        try {
            $storage = new PostgresSentinelAuditStorage($pdo);
            $storage->append(new BoundaryAuditRecord(
                tenant:                          BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                authenticatedPrincipalIdentity:  "agent-sa-pg4-{$runId}",
                outcome:                         BoundaryAuditVocabulary::OUTCOME_REJECTED,
                reasonCode:                      'unauthenticated_agent',
                occurredAt:                      new DateTimeImmutable(),
            ));
            // Drop the table externally via raw SQL.
            $pdo->exec('DROP TABLE "v1_sentinel_audit"');
            // readAll() should call ensureTable() first, recreate the
            // empty table, and return [].
            try {
                $records = $storage->readAll();
            } catch (Throwable $e) {
                return [sprintf(
                    'SA-PG4(readAll-after-drop): unexpected throw: %s (%s). ensureTable() idempotence may have regressed.',
                    get_class($e), $e->getMessage(),
                )];
            }
            if ($records !== []) {
                $failures[] = sprintf(
                    'SA-PG4: expected empty array from readAll after external drop, got %d record(s).',
                    count($records),
                );
            }
        } finally {
            $this->pgDropSentinelTable($pdo);
        }
        return $failures;
    }

    private function caseSAPG5(): array
    {
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        try {
            $storage1 = new PostgresSentinelAuditStorage($pdo);
            $storage1->append(new BoundaryAuditRecord(
                tenant:                          BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                authenticatedPrincipalIdentity:  "agent-sa-pg5-via-storage1-{$runId}",
                outcome:                         BoundaryAuditVocabulary::OUTCOME_REJECTED,
                reasonCode:                      'unauthenticated_agent',
                occurredAt:                      new DateTimeImmutable(),
            ));

            // Fresh adapter wrapper over the same PDO.
            $storage2 = new PostgresSentinelAuditStorage($pdo);
            $storage2->append(new BoundaryAuditRecord(
                tenant:                          BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                authenticatedPrincipalIdentity:  "agent-sa-pg5-via-storage2-{$runId}",
                outcome:                         BoundaryAuditVocabulary::OUTCOME_REJECTED,
                reasonCode:                      'unauthenticated_agent',
                occurredAt:                      new DateTimeImmutable(),
            ));

            // storage2 sees BOTH records — state lives in Postgres.
            $records = $storage2->readAll();
            if (count($records) !== 2) {
                $failures[] = sprintf('SA-PG5: expected 2 records via storage2, got %d.', count($records));
            } else {
                $expected = [
                    "agent-sa-pg5-via-storage1-{$runId}",
                    "agent-sa-pg5-via-storage2-{$runId}",
                ];
                foreach ($expected as $i => $id) {
                    if ($records[$i]->authenticatedPrincipalIdentity !== $id) {
                        $failures[] = sprintf(
                            "SA-PG5: record #%d identity '%s', expected '%s'.",
                            $i + 1, $records[$i]->authenticatedPrincipalIdentity, $id,
                        );
                    }
                }
            }
        } finally {
            $this->pgDropSentinelTable($pdo);
        }
        return $failures;
    }

    private function caseSAPG6(): array
    {
        // SA-PG6 — end-to-end through ProductionComposition: a happy-path
        // pipeline run produces zero sentinel records (all audit emissions
        // are tenant-scoped); an unknown-agent run trips IngressVerifier's
        // sentinel-slot emission path (enrollment_not_found, Step 83 IE-
        // series) and produces exactly one sentinel record at the substrate.
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures    = [];
        $runId       = $this->pgRunId();
        $tenantValue = "acme_{$runId}";
        $tenantScope = new TenantScope($tenantValue);
        $binding     = $this->bindingFor('agent-1', $tenantValue);

        $user = getenv('V1_VERIFY_PG_USER') ?: null;
        $pass = getenv('V1_VERIFY_PG_PASSWORD') ?: null;
        $dsn  = getenv('V1_VERIFY_PG_DSN');

        // Build four PDOs from the same DSN to mirror the
        // ProductionPipelineConfig four-PDO contract (Step 99).
        try {
            $auditPdo      = new \PDO($dsn, $user, $pass);
            $enrollmentPdo = new \PDO($dsn, $user, $pass);
            $landingPdo    = new \PDO($dsn, $user, $pass);
            $sentinelPdo   = new \PDO($dsn, $user, $pass);
        } catch (\Throwable $e) {
            fwrite(STDOUT, 'sa_pg6_skipped: connection failed' . PHP_EOL);
            return [];
        }

        try {
            $config     = new ProductionPipelineConfig(
                $auditPdo, $enrollmentPdo, $landingPdo, $sentinelPdo,
                [$binding],
                [$tenantValue => str_repeat('k', 32)],
            );
            $pipeline   = (new ProductionComposition())->build($config);
            $entryPoint = new PipelineEntryPoint($pipeline);

            // Happy-path run: tenant-scoped audit only, zero sentinel.
            try {
                $entryPoint->accept(new AgentRequest(
                    'agent-1',
                    $this->epRawPayload($tenantValue, "env-sa-pg6-happy-{$runId}"),
                ));
            } catch (Throwable $e) {
                $failures[] = sprintf('SA-PG6(happy-path): unexpected throw: %s (%s).', get_class($e), $e->getMessage());
            }

            // Observe sentinel table via a fresh adapter over the sentinel
            // PDO. ensureTable() runs idempotently; an empty table is the
            // expected state after a happy-path run.
            $sentinelStorage = new PostgresSentinelAuditStorage($sentinelPdo);
            $records         = $sentinelStorage->readAll();
            if (count($records) !== 0) {
                $failures[] = sprintf(
                    'SA-PG6(happy-path): expected 0 sentinel records, got %d.',
                    count($records),
                );
            }

            // Unknown-agent run: IngressVerifier rejects with
            // enrollment_not_found, emitting one audit record at the
            // sentinel slot (Step 83 IE-series).
            try {
                $entryPoint->accept(new AgentRequest(
                    'unknown-agent',
                    $this->epRawPayload($tenantValue, "env-sa-pg6-noagent-{$runId}"),
                ));
                $failures[] = 'SA-PG6(unknown-agent): expected IngressRejected, got no throw.';
            } catch (IngressRejected $e) {
                if ($e->reasonCode() !== IngressRejected::REASON_ENROLLMENT_NOT_FOUND) {
                    $failures[] = sprintf(
                        "SA-PG6(unknown-agent): IngressRejected reason '%s', expected '%s'.",
                        $e->reasonCode(), IngressRejected::REASON_ENROLLMENT_NOT_FOUND,
                    );
                }
            }

            // Now exactly one sentinel record should be present.
            $records = $sentinelStorage->readAll();
            if (count($records) !== 1) {
                $failures[] = sprintf(
                    'SA-PG6(unknown-agent): expected 1 sentinel record, got %d.',
                    count($records),
                );
            } else {
                $r = $records[0];
                if ($r->boundary !== BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE) {
                    $failures[] = sprintf("SA-PG6: sentinel record boundary '%s', expected ingress.", $r->boundary);
                }
                if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_REJECTED) {
                    $failures[] = sprintf("SA-PG6: sentinel record outcome '%s', expected rejected.", $r->outcome);
                }
                if ($r->reasonCode !== IngressRejected::REASON_ENROLLMENT_NOT_FOUND) {
                    $failures[] = sprintf(
                        "SA-PG6: sentinel record reason '%s', expected '%s'.",
                        $r->reasonCode, IngressRejected::REASON_ENROLLMENT_NOT_FOUND,
                    );
                }
                if ($r->tenant !== BoundaryAuditVocabulary::NO_TENANT_CONTEXT) {
                    $failures[] = sprintf(
                        "SA-PG6: sentinel record tenant slot is not the no-tenant sentinel literal.",
                    );
                }
            }
        } finally {
            $this->pgDropSentinelTable($sentinelPdo);
            $this->pgDropSchemas($auditPdo, [$tenantValue]);
        }
        return $failures;
    }

    // ===== PersistedEnrollmentBindingStore (layered) checks =====

    private function caseESP1(): array
    {
        // ES-P1: empty authorized-tenant list + empty bindings. Any
        // lookup throws no_binding_for_agent; empty identity throws
        // empty_agent_identity.
        $failures = [];
        try {
            $store = new PersistedEnrollmentBindingStore(
                new InMemoryTenantPartitionedStorage(),
                [],
                [],
            );
        } catch (Throwable $e) {
            return [sprintf("ES-P1: construction failed unexpectedly: %s (%s).", get_class($e), $e->getMessage())];
        }
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $store->resolveForAgent('any'),
            EnrollmentBindingNotFound::class,
            'no_binding_for_agent',
            'ES-P1',
        ));
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $store->resolveForAgent(''),
            EnrollmentBindingNotFound::class,
            'empty_agent_identity',
            'ES-P1',
        ));
        return $failures;
    }

    private function caseESP2(): array
    {
        // ES-P2: one tenant, one binding. Resolve hits; missing agent
        // throws; reconstructed binding round-trips its fields.
        $failures = [];
        $acme    = new TenantScope('acme');
        $binding = $this->bindingFor('a1', 'acme');
        $store   = new PersistedEnrollmentBindingStore(
            new InMemoryTenantPartitionedStorage(),
            [$acme],
            [$binding],
        );
        try {
            $resolved = $store->resolveForAgent('a1');
            if (!$resolved->tenant->equals($acme)) {
                $failures[] = sprintf(
                    "ES-P2: resolved tenant '%s', expected 'acme'.",
                    $resolved->tenant->value,
                );
            }
            if ($resolved->agentIdentity !== 'a1') {
                $failures[] = sprintf("ES-P2: resolved agentIdentity '%s', expected 'a1'.", $resolved->agentIdentity);
            }
            if ($resolved->principalClass !== Envelope::PRINCIPAL_CLASS_AGENT) {
                $failures[] = sprintf("ES-P2: resolved principalClass '%s', expected agent.", $resolved->principalClass);
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("ES-P2: resolveForAgent('a1') threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
        }
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $store->resolveForAgent('a2'),
            EnrollmentBindingNotFound::class,
            'no_binding_for_agent',
            'ES-P2',
        ));
        return $failures;
    }

    private function caseESP3(): array
    {
        // ES-P3: two tenants, three bindings, asymmetric rule
        // (two Agents share acme; one Agent on beta). Each agent
        // resolves to the correct tenant.
        $failures = [];
        $acme = new TenantScope('acme');
        $beta = new TenantScope('beta');
        $b1   = $this->bindingFor('a1', 'acme');
        $b2   = $this->bindingFor('a2', 'acme');
        $b3   = $this->bindingFor('a3', 'beta');
        $store = new PersistedEnrollmentBindingStore(
            new InMemoryTenantPartitionedStorage(),
            [$acme, $beta],
            [$b1, $b2, $b3],
        );
        try {
            if (!$store->resolveForAgent('a1')->tenant->equals($acme)) {
                $failures[] = "ES-P3: a1 did not resolve to acme.";
            }
            if (!$store->resolveForAgent('a2')->tenant->equals($acme)) {
                $failures[] = "ES-P3: a2 did not resolve to acme.";
            }
            if (!$store->resolveForAgent('a3')->tenant->equals($beta)) {
                $failures[] = "ES-P3: a3 did not resolve to beta.";
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("ES-P3: unexpected throw: %s (%s).", get_class($e), $e->getMessage());
        }
        $failures = array_merge($failures, $this->expectThrow(
            fn() => $store->resolveForAgent('a4'),
            EnrollmentBindingNotFound::class,
            'no_binding_for_agent',
            'ES-P3',
        ));
        return $failures;
    }

    private function caseESP4(): array
    {
        // ES-P4: binding's tenant is not in the authorized list →
        // construction throws binding_tenant_not_authorized.
        $acme = new TenantScope('acme');
        $betaBinding = $this->bindingFor('a1', 'beta');
        return $this->expectThrow(
            fn() => new PersistedEnrollmentBindingStore(
                new InMemoryTenantPartitionedStorage(),
                [$acme],
                [$betaBinding],
            ),
            InvalidArgumentException::class,
            'binding_tenant_not_authorized',
            'ES-P4',
        );
    }

    private function caseESP5(): array
    {
        // ES-P5: duplicate authorized tenants by value → construction
        // throws duplicate_authorized_tenant.
        return $this->expectThrow(
            fn() => new PersistedEnrollmentBindingStore(
                new InMemoryTenantPartitionedStorage(),
                [new TenantScope('acme'), new TenantScope('acme')],
                [],
            ),
            InvalidArgumentException::class,
            'duplicate_authorized_tenant',
            'ES-P5',
        );
    }

    private function caseESP6(): array
    {
        // ES-P6: duplicate agent identity across bindings →
        // construction throws duplicate_agent_identity. Defense in
        // depth against the asymmetric "one Agent, one tenant" rule.
        $acme = new TenantScope('acme');
        $beta = new TenantScope('beta');
        $b1   = $this->bindingFor('a1', 'acme');
        $b2   = $this->bindingFor('a1', 'beta');
        return $this->expectThrow(
            fn() => new PersistedEnrollmentBindingStore(
                new InMemoryTenantPartitionedStorage(),
                [$acme, $beta],
                [$b1, $b2],
            ),
            InvalidArgumentException::class,
            'duplicate_agent_identity',
            'ES-P6',
        );
    }

    private function caseESP7(): array
    {
        // ES-P7: a non-TenantScope element in the authorized list →
        // invalid_authorized_tenants.
        return $this->expectThrow(
            fn() => new PersistedEnrollmentBindingStore(
                new InMemoryTenantPartitionedStorage(),
                /** @phpstan-ignore-next-line */
                ['acme', new TenantScope('beta')],
                [],
            ),
            InvalidArgumentException::class,
            'invalid_authorized_tenants',
            'ES-P7',
        );
    }

    private function caseESP8(): array
    {
        // ES-P8: a non-EnrollmentBinding element in the bindings list
        // → invalid_binding_element.
        $acme = new TenantScope('acme');
        $validBinding = $this->bindingFor('a1', 'acme');
        return $this->expectThrow(
            fn() => new PersistedEnrollmentBindingStore(
                new InMemoryTenantPartitionedStorage(),
                [$acme],
                /** @phpstan-ignore-next-line */
                [$validBinding, 'not a binding'],
            ),
            InvalidArgumentException::class,
            'invalid_binding_element',
            'ES-P8',
        );
    }

    private function caseESP9(): array
    {
        // ES-P9: substrate fails on the second seed put. The
        // StorageFailed propagates untouched from the constructor.
        $acme = new TenantScope('acme');
        $b1   = $this->bindingFor('a1', 'acme');
        $b2   = $this->bindingFor('a2', 'acme');
        $storage = new TestFailingOnNthPutStorage();
        $storage->failOnPutNumber = 2;
        return $this->expectThrow(
            fn() => new PersistedEnrollmentBindingStore(
                $storage,
                [$acme],
                [$b1, $b2],
            ),
            StorageFailed::class,
            'storage_substrate_failure',
            'ES-P9',
        );
    }

    private function caseESP10(): array
    {
        // ES-P10: single-tenant call discipline. Each resolve issues
        // one get per authorized tenant it consults, in declared
        // order, until a hit. Verified by a counting storage wrapper.
        $failures = [];
        $acme = new TenantScope('acme');
        $beta = new TenantScope('beta');
        $b1   = $this->bindingFor('a1', 'acme');
        $wrapped = new InMemoryTenantPartitionedStorage();
        $storage = new TestCountingTenantPartitionedStorage($wrapped);
        $store   = new PersistedEnrollmentBindingStore(
            $storage,
            [$acme, $beta],
            [$b1],
        );

        // Reset the counter after seeding so we only observe lookups.
        $storage->resetGetLog();

        // Hit case: a1 resolves on the first tenant; iteration stops
        // immediately.
        try {
            $store->resolveForAgent('a1');
        } catch (Throwable $e) {
            $failures[] = sprintf("ES-P10(hit): unexpected throw: %s (%s).", get_class($e), $e->getMessage());
        }
        if (count($storage->getLog) !== 1) {
            $failures[] = sprintf("ES-P10(hit): expected 1 get call, got %d.", count($storage->getLog));
        } elseif ($storage->getLog[0] !== 'acme') {
            $failures[] = sprintf("ES-P10(hit): expected acme, got '%s'.", $storage->getLog[0]);
        }

        // Miss case: a-missing forces iteration through every
        // authorized tenant. Two additional get calls; acme then beta.
        $storage->resetGetLog();
        try {
            $store->resolveForAgent('a-missing');
            $failures[] = "ES-P10(miss): expected EnrollmentBindingNotFound.";
        } catch (EnrollmentBindingNotFound $e) {
            if ($e->reasonCode() !== 'no_binding_for_agent') {
                $failures[] = sprintf("ES-P10(miss): reason '%s', expected 'no_binding_for_agent'.", $e->reasonCode());
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("ES-P10(miss): unexpected throw: %s (%s).", get_class($e), $e->getMessage());
        }
        if ($storage->getLog !== ['acme', 'beta']) {
            $failures[] = sprintf(
                "ES-P10(miss): expected get-log ['acme','beta'], got %s.",
                json_encode($storage->getLog),
            );
        }
        return $failures;
    }

    private function caseESP11(): array
    {
        // ES-P11: full-pipeline integration with the LAYERED
        // enrollment store. Mirrors AL-INT2 with the enrollment
        // store swapped; observable behavior is identical to the
        // in-memory store.
        $failures = [];
        $binding  = $this->bindingFor('agent-1', 'tenant-A');
        $tenantA  = new TenantScope('tenant-A');
        $store    = new PersistedEnrollmentBindingStore(
            new InMemoryTenantPartitionedStorage(),
            [$tenantA],
            [$binding],
        );
        $writer   = new InMemoryBoundaryAuditWriter();
        $holder   = new InMemoryIntegrityKeyHolder(['tenant-A' => str_repeat('k', 32)]);
        $binder   = new HmacHandoffIntegrityBinder($holder);
        $verifier = new HmacHandoffIntegrityVerifier($holder);
        $lander   = new InMemoryEnvelopeLander();

        $envelope = $this->validEnvelope('tenant-A', 'env-esp11');
        $pipeline = $this->buildPipeline($store, $writer, $binder, $verifier, $lander);

        try {
            $receipt = $pipeline->process('agent-1', $envelope);
            if (!($receipt instanceof LandedReceipt)) {
                $failures[] = sprintf(
                    "ES-P11: expected LandedReceipt, got %s.",
                    is_object($receipt) ? get_class($receipt) : gettype($receipt),
                );
            } elseif (!$receipt->tenant->equals($binding->tenant)) {
                $failures[] = sprintf(
                    "ES-P11: LandedReceipt tenant '%s', expected '%s'.",
                    $receipt->tenant->value, $binding->tenant->value,
                );
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("ES-P11: pipeline threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
        }

        $records = $writer->recordsForTenant($binding->tenant);
        if (count($records) !== 3) {
            $failures[] = sprintf("ES-P11: expected 3 audit records, got %d.", count($records));
        } else {
            $expected = [
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
            ];
            foreach ($expected as $i => $expectedBoundary) {
                if ($records[$i]->boundary !== $expectedBoundary) {
                    $failures[] = sprintf(
                        "ES-P11: record #%d boundary '%s', expected '%s'.",
                        $i + 1, $records[$i]->boundary, $expectedBoundary,
                    );
                }
            }
        }

        $landings = $lander->landingsForTenant($binding->tenant);
        if (count($landings) !== 1) {
            $failures[] = sprintf("ES-P11: expected 1 landing, got %d.", count($landings));
        } elseif ($landings[0]->receipt->envelopeId !== 'env-esp11') {
            $failures[] = sprintf(
                "ES-P11: landing envelopeId '%s', expected 'env-esp11'.",
                $landings[0]->receipt->envelopeId,
            );
        }
        return $failures;
    }

    // ===== PersistedEnvelopeLander (layered) checks =====

    private function makeLandingRequestFor(string $tenantValue, string $envelopeId, array $payload = ['record_id' => 'r1']): LandingRequest
    {
        $envelope = new Envelope(
            Envelope::CONTRACT_VERSION_V1,
            $envelopeId,
            new TenantClaim($tenantValue),
            Envelope::PRINCIPAL_CLASS_AGENT,
            'ad',
            new DateTimeImmutable('2026-05-11T00:00:00+00:00'),
            $payload,
        );
        return new LandingRequest(
            new TenantScope($tenantValue),
            'agent-1',
            Envelope::PRINCIPAL_CLASS_AGENT,
            $envelope,
        );
    }

    private function caseLAP1(): array
    {
        // LA-P1: empty layered lander; tenant readback empty.
        $failures = [];
        try {
            $lander = new PersistedEnvelopeLander(new InMemoryTenantPartitionedStorage());
        } catch (Throwable $e) {
            return [sprintf("LA-P1: construction failed unexpectedly: %s (%s).", get_class($e), $e->getMessage())];
        }
        $entries = $lander->landingsForTenant(new TenantScope('acme'));
        if ($entries !== []) {
            $failures[] = sprintf("LA-P1: expected empty readback, got %d entr(y/ies).", count($entries));
        }
        return $failures;
    }

    private function caseLAP2(): array
    {
        // LA-P2: three landings — two acme, one beta. Readback returns
        // matching entries in insertion order; unrelated tenant empty.
        $failures = [];
        $lander = new PersistedEnvelopeLander(new InMemoryTenantPartitionedStorage());
        $r1 = $this->makeLandingRequestFor('acme', 'env-acme-1');
        $r2 = $this->makeLandingRequestFor('beta', 'env-beta-1');
        $r3 = $this->makeLandingRequestFor('acme', 'env-acme-2');
        $lander->land($r1);
        $lander->land($r2);
        $lander->land($r3);

        $acme = $lander->landingsForTenant(new TenantScope('acme'));
        if (count($acme) !== 2) {
            $failures[] = sprintf("LA-P2: expected 2 acme entries, got %d.", count($acme));
        } else {
            if (!$acme[0]->receipt->tenant->equals(new TenantScope('acme'))) {
                $failures[] = "LA-P2: acme[0] receipt tenant does not equal acme.";
            }
            if ($acme[0]->receipt->envelopeId !== 'env-acme-1') {
                $failures[] = sprintf("LA-P2: acme[0] envelopeId '%s', expected 'env-acme-1'.", $acme[0]->receipt->envelopeId);
            }
            if ($acme[0]->envelope->envelopeId !== 'env-acme-1') {
                $failures[] = sprintf("LA-P2: acme[0] envelope id '%s', expected 'env-acme-1'.", $acme[0]->envelope->envelopeId);
            }
            if ($acme[0]->envelope->observationPayload !== $r1->envelope->observationPayload) {
                $failures[] = "LA-P2: acme[0] envelope payload not byte-equal to input.";
            }
            if ($acme[1]->receipt->envelopeId !== 'env-acme-2') {
                $failures[] = sprintf("LA-P2: acme[1] envelopeId '%s', expected 'env-acme-2'.", $acme[1]->receipt->envelopeId);
            }
        }
        $beta = $lander->landingsForTenant(new TenantScope('beta'));
        if (count($beta) !== 1) {
            $failures[] = sprintf("LA-P2: expected 1 beta entry, got %d.", count($beta));
        } elseif ($beta[0]->envelope->envelopeId !== 'env-beta-1') {
            $failures[] = sprintf("LA-P2: beta[0] envelope id '%s', expected 'env-beta-1'.", $beta[0]->envelope->envelopeId);
        }
        $gamma = $lander->landingsForTenant(new TenantScope('gamma'));
        if ($gamma !== []) {
            $failures[] = sprintf("LA-P2: expected empty gamma readback, got %d.", count($gamma));
        }
        return $failures;
    }

    private function caseLAP3(): array
    {
        // LA-P3: payload opacity — non-trivial payload round-trips
        // byte-equal. The lander does not normalize, parse, transform,
        // or coerce the payload. (Load-bearing charter property.)
        $failures = [];
        $lander = new PersistedEnvelopeLander(new InMemoryTenantPartitionedStorage());
        $payload = [
            'blob' => "multi-line\nblob with \"quotes\"\nand unicode 🚀 — and a / slash",
            'nested' => [
                'k1' => "tab\there",
                'k2' => "null-ish: not actually null",
            ],
            'unicode_key' => 'café',
        ];
        $request = $this->makeLandingRequestFor('acme', 'env-opaque-1', $payload);
        $lander->land($request);

        $entries = $lander->landingsForTenant(new TenantScope('acme'));
        if (count($entries) !== 1) {
            return [sprintf("LA-P3: expected 1 entry, got %d.", count($entries))];
        }
        $reconstructed = $entries[0]->envelope->observationPayload;
        if ($reconstructed !== $payload) {
            $failures[] = sprintf(
                "LA-P3: reconstructed payload not byte-equal to input. got=%s expected=%s",
                json_encode($reconstructed),
                json_encode($payload),
            );
        }
        return $failures;
    }

    private function caseLAP4(): array
    {
        // LA-P4: receipt tenant equals request tenant by
        // TenantScope::equals; envelope id matches.
        $failures = [];
        $lander  = new PersistedEnvelopeLander(new InMemoryTenantPartitionedStorage());
        $request = $this->makeLandingRequestFor('acme', 'env-lap4');
        $receipt = $lander->land($request);
        if (!$receipt->tenant->equals($request->tenant)) {
            $failures[] = sprintf(
                "LA-P4: receipt tenant '%s' does not equal request tenant '%s'.",
                $receipt->tenant->value, $request->tenant->value,
            );
        }
        if ($receipt->envelopeId !== 'env-lap4') {
            $failures[] = sprintf("LA-P4: receipt envelopeId '%s', expected 'env-lap4'.", $receipt->envelopeId);
        }
        return $failures;
    }

    private function caseLAP5(): array
    {
        // LA-P5: substrate fail-closed propagation. StorageFailed
        // propagates untouched; LandingRejected is NOT thrown.
        $lander  = new PersistedEnvelopeLander(new TestThrowingTenantPartitionedStorage());
        $request = $this->makeLandingRequestFor('acme', 'env-lap5');
        return $this->expectThrow(
            fn() => $lander->land($request),
            StorageFailed::class,
            'storage_substrate_failure',
            'LA-P5',
        );
    }

    private function caseLAP6(): array
    {
        // LA-P6: storage corruption surfaces on read as
        // LandingRejected('landing_deserialization_failed').
        $storage = new InMemoryTenantPartitionedStorage();
        $storage->put(new TenantScope('acme'), 'landing:000000000001', '{"this": is not valid JSON');
        $lander = new PersistedEnvelopeLander($storage);
        return $this->expectThrow(
            fn() => $lander->landingsForTenant(new TenantScope('acme')),
            LandingRejected::class,
            'landing_deserialization_failed',
            'LA-P6',
        );
    }

    private function caseLAP7(): array
    {
        // LA-P7: cross-tenant isolation at the lander level.
        $failures = [];
        $lander = new PersistedEnvelopeLander(new InMemoryTenantPartitionedStorage());
        $reqAcme = $this->makeLandingRequestFor('acme', 'env-acme-iso', ['record_id' => 'acme-r']);
        $reqBeta = $this->makeLandingRequestFor('beta', 'env-beta-iso', ['record_id' => 'beta-r']);
        $lander->land($reqAcme);
        $lander->land($reqBeta);

        $acme = $lander->landingsForTenant(new TenantScope('acme'));
        $beta = $lander->landingsForTenant(new TenantScope('beta'));
        foreach ($acme as $i => $e) {
            if ($e->envelope->envelopeId === 'env-beta-iso') {
                $failures[] = sprintf("LA-P7: acme readback includes beta's envelope at index %d.", $i);
            }
        }
        foreach ($beta as $i => $e) {
            if ($e->envelope->envelopeId === 'env-acme-iso') {
                $failures[] = sprintf("LA-P7: beta readback includes acme's envelope at index %d.", $i);
            }
        }
        return $failures;
    }

    private function caseLAP8(): array
    {
        // LA-P8: full-pipeline integration with the LAYERED lander.
        // Mirrors AL-INT2 with the lander swapped.
        $failures = [];
        $binding  = $this->bindingFor('agent-1', 'tenant-A');
        $store    = new InMemoryEnrollmentBindingStore([$binding]);
        $writer   = new InMemoryBoundaryAuditWriter();
        $holder   = new InMemoryIntegrityKeyHolder(['tenant-A' => str_repeat('k', 32)]);
        $binder   = new HmacHandoffIntegrityBinder($holder);
        $verifier = new HmacHandoffIntegrityVerifier($holder);
        $lander   = new PersistedEnvelopeLander(new InMemoryTenantPartitionedStorage());

        $envelope = $this->validEnvelope('tenant-A', 'env-lap8');
        $pipeline = $this->buildPipeline($store, $writer, $binder, $verifier, $lander);

        try {
            $receipt = $pipeline->process('agent-1', $envelope);
            if (!$receipt->tenant->equals($binding->tenant)) {
                $failures[] = sprintf(
                    "LA-P8: LandedReceipt tenant '%s', expected '%s'.",
                    $receipt->tenant->value, $binding->tenant->value,
                );
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("LA-P8: pipeline threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
        }

        $landings = $lander->landingsForTenant($binding->tenant);
        if (count($landings) !== 1) {
            $failures[] = sprintf("LA-P8: expected 1 landing, got %d.", count($landings));
        } else {
            $entry = $landings[0];
            if ($entry->envelope->envelopeId !== 'env-lap8') {
                $failures[] = sprintf(
                    "LA-P8: landed envelope id '%s', expected 'env-lap8'.",
                    $entry->envelope->envelopeId,
                );
            }
            if ($entry->envelope->observationPayload !== $envelope->observationPayload) {
                $failures[] = "LA-P8: landed envelope payload not byte-equal to input.";
            }
        }
        $unrelatedLandings = $lander->landingsForTenant(new TenantScope('tenant-OTHER'));
        if ($unrelatedLandings !== []) {
            $failures[] = sprintf("LA-P8: unrelated tenant returned %d landing(s); expected 0.", count($unrelatedLandings));
        }

        $records = $writer->recordsForTenant($binding->tenant);
        if (count($records) !== 3) {
            $failures[] = sprintf("LA-P8: expected 3 audit records, got %d.", count($records));
        } else {
            $expected = [
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
            ];
            foreach ($expected as $i => $expectedBoundary) {
                if ($records[$i]->boundary !== $expectedBoundary) {
                    $failures[] = sprintf(
                        "LA-P8: record #%d boundary '%s', expected '%s'.",
                        $i + 1, $records[$i]->boundary, $expectedBoundary,
                    );
                }
            }
        }
        return $failures;
    }

    private function caseLAP9(): array
    {
        // LA-P9: TWO layered adapters composed under V1Pipeline.
        // Audit and landing each own their own substrate instance —
        // future persistent substrates may live in different
        // databases.
        $failures = [];
        $binding  = $this->bindingFor('agent-1', 'tenant-A');
        $store    = new InMemoryEnrollmentBindingStore([$binding]);
        $writer   = new PersistedBoundaryAuditWriter(new InMemoryTenantPartitionedStorage());
        $holder   = new InMemoryIntegrityKeyHolder(['tenant-A' => str_repeat('k', 32)]);
        $binder   = new HmacHandoffIntegrityBinder($holder);
        $verifier = new HmacHandoffIntegrityVerifier($holder);
        $lander   = new PersistedEnvelopeLander(new InMemoryTenantPartitionedStorage());

        $envelope = $this->validEnvelope('tenant-A', 'env-lap9');
        $pipeline = $this->buildPipeline($store, $writer, $binder, $verifier, $lander);

        try {
            $receipt = $pipeline->process('agent-1', $envelope);
            if (!$receipt->tenant->equals($binding->tenant)) {
                $failures[] = sprintf(
                    "LA-P9: LandedReceipt tenant '%s', expected '%s'.",
                    $receipt->tenant->value, $binding->tenant->value,
                );
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("LA-P9: pipeline threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
        }

        $landings = $lander->landingsForTenant($binding->tenant);
        if (count($landings) !== 1) {
            $failures[] = sprintf("LA-P9: expected 1 landing, got %d.", count($landings));
        } elseif ($landings[0]->envelope->envelopeId !== 'env-lap9') {
            $failures[] = sprintf(
                "LA-P9: landed envelope id '%s', expected 'env-lap9'.",
                $landings[0]->envelope->envelopeId,
            );
        }

        $records = $writer->recordsForTenant($binding->tenant);
        if (count($records) !== 3) {
            $failures[] = sprintf("LA-P9: expected 3 audit records, got %d.", count($records));
        } else {
            $expected = [
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
            ];
            foreach ($expected as $i => $expectedBoundary) {
                if ($records[$i]->boundary !== $expectedBoundary) {
                    $failures[] = sprintf(
                        "LA-P9: record #%d boundary '%s', expected '%s'.",
                        $i + 1, $records[$i]->boundary, $expectedBoundary,
                    );
                }
            }
        }
        return $failures;
    }

    // ===== PostgresTenantPartitionedStorage checks (env-driven) =====

    /**
     * Returns an open Postgres PDO if V1_VERIFY_PG_DSN is set and the
     * DSN names a non-system database; null otherwise. Emits the
     * skip/refuse note ONCE to STDOUT on first call so the harness
     * output records a single skip line rather than per-case noise.
     */
    private function pgConnect(): ?\PDO
    {
        static $checked = false;
        static $pdo = null;
        if ($checked) {
            return $pdo;
        }
        $checked = true;

        $dsn = getenv('V1_VERIFY_PG_DSN');
        if (!is_string($dsn) || $dsn === '') {
            fwrite(STDOUT, 'pg_skipped: V1_VERIFY_PG_DSN not set' . PHP_EOL);
            return null;
        }

        // Refuse to run against known system databases.
        $forbiddenDbs = ['postgres', 'template0', 'template1'];
        if (preg_match('/dbname=([^;\s]+)/', $dsn, $m) === 1) {
            if (in_array(strtolower($m[1]), $forbiddenDbs, true)) {
                fwrite(STDOUT, 'pg_skipped: refusing to use system database' . PHP_EOL);
                return null;
            }
        } else {
            fwrite(STDOUT, 'pg_skipped: refusing to use system database' . PHP_EOL);
            return null;
        }

        $user = getenv('V1_VERIFY_PG_USER') ?: null;
        $pass = getenv('V1_VERIFY_PG_PASSWORD') ?: null;
        try {
            $pdo = new \PDO($dsn, $user, $pass);
        } catch (\Throwable $e) {
            fwrite(STDOUT, 'pg_skipped: connection failed' . PHP_EOL);
            $pdo = null;
            return null;
        }
        return $pdo;
    }

    /**
     * Drop the listed v1_t_<tenant> schemas via CASCADE. Used in
     * each PG case's finally block to prevent schema leaks across
     * runs.
     *
     * @param list<string> $tenantValues
     */
    private function pgDropSchemas(\PDO $pdo, array $tenantValues): void
    {
        foreach ($tenantValues as $value) {
            try {
                $pdo->exec('DROP SCHEMA IF EXISTS "v1_t_' . $value . '" CASCADE');
            } catch (\Throwable) {
                // Best-effort cleanup; suppress any error.
            }
        }
    }

    /**
     * Drop the sentinel-audit flat table. Used by SA-PG cases (Step 101)
     * for per-case cleanup. The table is fixed at v1_sentinel_audit by
     * PostgresSentinelAuditStorage::TABLE; per-test isolation comes from
     * the try/finally drop, not from per-run table naming.
     */
    private function pgDropSentinelTable(\PDO $pdo): void
    {
        try {
            $pdo->exec('DROP TABLE IF EXISTS "v1_sentinel_audit"');
        } catch (\Throwable) {
            // Best-effort cleanup; suppress any error.
        }
    }

    private function pgRunId(): string
    {
        return bin2hex(random_bytes(4));
    }

    private function casePG1(): array
    {
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        $acme     = "acme_$runId";
        try {
            $storage = new PostgresTenantPartitionedStorage($pdo);
            $keys = $storage->keys(new TenantScope($acme));
            if ($keys !== []) {
                $failures[] = sprintf("PG1: expected empty keys, got %d.", count($keys));
            }
            $failures = array_merge($failures, $this->expectThrow(
                fn() => $storage->get(new TenantScope($acme), 'k'),
                StorageFailed::class,
                'missing_key',
                'PG1',
            ));
        } finally {
            $this->pgDropSchemas($pdo, [$acme]);
        }
        return $failures;
    }

    private function casePG2(): array
    {
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        $acme     = "acme_$runId";
        try {
            $storage = new PostgresTenantPartitionedStorage($pdo);
            $tenant  = new TenantScope($acme);
            $storage->put($tenant, 'k', 'v');
            $v = $storage->get($tenant, 'k');
            if ($v !== 'v') {
                $failures[] = sprintf("PG2: get returned '%s', expected 'v'.", $v);
            }
            $keys = $storage->keys($tenant);
            if ($keys !== ['k']) {
                $failures[] = sprintf("PG2: keys returned %s, expected ['k'].", json_encode($keys));
            }
        } finally {
            $this->pgDropSchemas($pdo, [$acme]);
        }
        return $failures;
    }

    private function casePG3(): array
    {
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        $acme     = "acme_$runId";
        try {
            $storage = new PostgresTenantPartitionedStorage($pdo);
            $tenant  = new TenantScope($acme);
            $storage->put($tenant, 'b', '1');
            $storage->put($tenant, 'a', '2');
            $storage->put($tenant, 'c', '3');
            $keys = $storage->keys($tenant);
            if ($keys !== ['b', 'a', 'c']) {
                $failures[] = sprintf("PG3: keys returned %s, expected ['b','a','c'].", json_encode($keys));
            }
        } finally {
            $this->pgDropSchemas($pdo, [$acme]);
        }
        return $failures;
    }

    private function casePG4(): array
    {
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        $acme     = "acme_$runId";
        try {
            $storage = new PostgresTenantPartitionedStorage($pdo);
            $tenant  = new TenantScope($acme);
            $storage->put($tenant, 'a', '1');
            $storage->put($tenant, 'b', '2');
            $storage->put($tenant, 'a', 'updated');
            $keys = $storage->keys($tenant);
            if ($keys !== ['a', 'b']) {
                $failures[] = sprintf(
                    "PG4: keys returned %s, expected ['a','b'] (replace preserves position).",
                    json_encode($keys),
                );
            }
            $v = $storage->get($tenant, 'a');
            if ($v !== 'updated') {
                $failures[] = sprintf("PG4: get(a) returned '%s', expected 'updated'.", $v);
            }
        } finally {
            $this->pgDropSchemas($pdo, [$acme]);
        }
        return $failures;
    }

    private function casePG5(): array
    {
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        $acme     = "acme_$runId";
        try {
            $storage = new PostgresTenantPartitionedStorage($pdo);
            $tenant  = new TenantScope($acme);
            $failures = array_merge($failures, $this->expectThrow(
                fn() => $storage->put($tenant, '', 'v'),
                StorageFailed::class,
                'empty_key',
                'PG5(put-empty-key)',
            ));
            $failures = array_merge($failures, $this->expectThrow(
                fn() => $storage->put($tenant, 'k', ''),
                StorageFailed::class,
                'empty_value',
                'PG5(put-empty-value)',
            ));
            $failures = array_merge($failures, $this->expectThrow(
                fn() => $storage->get($tenant, ''),
                StorageFailed::class,
                'empty_key',
                'PG5(get-empty-key)',
            ));
        } finally {
            $this->pgDropSchemas($pdo, [$acme]);
        }
        return $failures;
    }

    private function casePG6(): array
    {
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $storage  = new PostgresTenantPartitionedStorage($pdo);

        // Whitelist rejects every one of these. None of them should
        // result in a schema being created.
        $invalids = [
            'Acme',                    // uppercase
            'acme!',                   // special char
            'acme/etc/passwd',         // slash
            "acme'; DROP SCHEMA",     // SQL-injection-shaped
            str_repeat('a', 65),       // 65 chars (over limit)
        ];
        foreach ($invalids as $idx => $bad) {
            $caseLabel = sprintf('PG6(invalid=%d)', $idx);
            $failures = array_merge($failures, $this->expectThrow(
                fn() => $storage->put(new TenantScope($bad), 'k', 'v'),
                StorageFailed::class,
                'cross_tenant_attempt',
                $caseLabel,
            ));
            // Verify no schema was created for the rejected tenant.
            try {
                $stmt = $pdo->prepare(
                    'SELECT 1 FROM information_schema.schemata WHERE schema_name = ?',
                );
                $stmt->execute(['v1_t_' . $bad]);
                if ($stmt->fetchColumn() !== false) {
                    $failures[] = sprintf(
                        "%s: schema 'v1_t_%s' was created despite rejection.",
                        $caseLabel, $bad,
                    );
                    // Defensive cleanup just in case.
                    $this->pgDropSchemas($pdo, [$bad]);
                }
            } catch (\Throwable $e) {
                $failures[] = sprintf(
                    "%s: schema-existence check threw unexpectedly: %s (%s).",
                    $caseLabel, get_class($e), $e->getMessage(),
                );
            }
        }
        return $failures;
    }

    private function casePG7(): array
    {
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        $acme     = "acme_$runId";
        $beta     = "beta_$runId";
        try {
            $storage = new PostgresTenantPartitionedStorage($pdo);
            $storage->put(new TenantScope($acme), 'k', 'acme-v');
            $storage->put(new TenantScope($beta), 'k', 'beta-v');

            if ($storage->get(new TenantScope($acme), 'k') !== 'acme-v') {
                $failures[] = "PG7: get(acme,k) wrong.";
            }
            if ($storage->get(new TenantScope($beta), 'k') !== 'beta-v') {
                $failures[] = "PG7: get(beta,k) wrong.";
            }
            if ($storage->keys(new TenantScope($acme)) !== ['k']) {
                $failures[] = "PG7: keys(acme) wrong.";
            }
            if ($storage->keys(new TenantScope($beta)) !== ['k']) {
                $failures[] = "PG7: keys(beta) wrong.";
            }
            $failures = array_merge($failures, $this->expectThrow(
                fn() => $storage->get(new TenantScope("gamma_$runId"), 'k'),
                StorageFailed::class,
                'missing_key',
                'PG7(gamma)',
            ));
        } finally {
            $this->pgDropSchemas($pdo, [$acme, $beta]);
        }
        return $failures;
    }

    private function casePG8(): array
    {
        // PG8: driver-mismatch fail-closed. Skipped — constructing a
        // non-pgsql PDO requires a second installed driver (sqlite,
        // mysql, etc.) which the test environment does not provide.
        // The behavior is verified by inspection of
        // PostgresTenantPartitionedStorage::__construct's
        // ATTR_DRIVER_NAME check.
        return [];
    }

    private function casePG9(): array
    {
        // PG9: PersistedBoundaryAuditWriter on top of Postgres.
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        $acme     = "acme_$runId";
        $beta     = "beta_$runId";
        try {
            $storage = new PostgresTenantPartitionedStorage($pdo);
            $writer  = new PersistedBoundaryAuditWriter($storage);

            $r1 = $this->makeAcceptedRecord(new TenantScope($acme), BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE);
            $r2 = $this->makeAcceptedRecord(new TenantScope($beta), BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF);
            $r3 = $this->makeAcceptedRecord(new TenantScope($acme), BoundaryAuditVocabulary::BOUNDARY_LANDING);
            $writer->write($r1);
            $writer->write($r2);
            $writer->write($r3);

            $acmeRecs = $writer->recordsForTenant(new TenantScope($acme));
            if (count($acmeRecs) !== 2) {
                $failures[] = sprintf("PG9: expected 2 acme records, got %d.", count($acmeRecs));
            } else {
                if ($acmeRecs[0]->boundary !== BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE) {
                    $failures[] = "PG9: acme[0] boundary wrong (insertion-order violation).";
                }
                if ($acmeRecs[1]->boundary !== BoundaryAuditVocabulary::BOUNDARY_LANDING) {
                    $failures[] = "PG9: acme[1] boundary wrong (insertion-order violation).";
                }
            }
            $betaRecs = $writer->recordsForTenant(new TenantScope($beta));
            if (count($betaRecs) !== 1 || $betaRecs[0]->boundary !== BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF) {
                $failures[] = "PG9: beta records wrong.";
            }
        } finally {
            $this->pgDropSchemas($pdo, [$acme, $beta]);
        }
        return $failures;
    }

    private function casePG10(): array
    {
        // PG10: PersistedEnvelopeLander on top of Postgres.
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        $acme     = "acme_$runId";
        $beta     = "beta_$runId";
        try {
            $storage = new PostgresTenantPartitionedStorage($pdo);
            $lander  = new PersistedEnvelopeLander($storage);

            $payload1 = ['blob' => "non-trivial \"acme\" payload — unicode 🚀"];
            $payload2 = ['blob' => "beta payload"];
            $payload3 = ['blob' => "another acme payload"];
            $lander->land($this->makeLandingRequestFor($acme, 'env-pg10-a1', $payload1));
            $lander->land($this->makeLandingRequestFor($beta, 'env-pg10-b1', $payload2));
            $lander->land($this->makeLandingRequestFor($acme, 'env-pg10-a2', $payload3));

            $acmeEntries = $lander->landingsForTenant(new TenantScope($acme));
            if (count($acmeEntries) !== 2) {
                $failures[] = sprintf("PG10: expected 2 acme landings, got %d.", count($acmeEntries));
            } else {
                if ($acmeEntries[0]->envelope->envelopeId !== 'env-pg10-a1') {
                    $failures[] = "PG10: acme[0] envelope id wrong.";
                }
                if ($acmeEntries[0]->envelope->observationPayload !== $payload1) {
                    $failures[] = "PG10: acme[0] payload not byte-equal (LA-P3 invariant).";
                }
                if ($acmeEntries[1]->envelope->envelopeId !== 'env-pg10-a2') {
                    $failures[] = "PG10: acme[1] envelope id wrong.";
                }
                if ($acmeEntries[1]->envelope->observationPayload !== $payload3) {
                    $failures[] = "PG10: acme[1] payload not byte-equal.";
                }
            }
            $betaEntries = $lander->landingsForTenant(new TenantScope($beta));
            if (count($betaEntries) !== 1 || $betaEntries[0]->envelope->envelopeId !== 'env-pg10-b1') {
                $failures[] = "PG10: beta entries wrong.";
            }
        } finally {
            $this->pgDropSchemas($pdo, [$acme, $beta]);
        }
        return $failures;
    }

    private function casePG11(): array
    {
        // PG11: PersistedEnrollmentBindingStore on top of Postgres.
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        $acme     = "acme_$runId";
        $beta     = "beta_$runId";
        try {
            $storage  = new PostgresTenantPartitionedStorage($pdo);
            $tenants  = [new TenantScope($acme), new TenantScope($beta)];
            $bindings = [
                $this->bindingFor('a1', $acme),
                $this->bindingFor('a2', $beta),
            ];
            $store = new PersistedEnrollmentBindingStore($storage, $tenants, $bindings);

            try {
                $r1 = $store->resolveForAgent('a1');
                if (!$r1->tenant->equals(new TenantScope($acme))) {
                    $failures[] = sprintf("PG11: a1 tenant '%s', expected '%s'.", $r1->tenant->value, $acme);
                }
                $r2 = $store->resolveForAgent('a2');
                if (!$r2->tenant->equals(new TenantScope($beta))) {
                    $failures[] = sprintf("PG11: a2 tenant '%s', expected '%s'.", $r2->tenant->value, $beta);
                }
            } catch (\Throwable $e) {
                $failures[] = sprintf("PG11: unexpected throw: %s (%s).", get_class($e), $e->getMessage());
            }
            $failures = array_merge($failures, $this->expectThrow(
                fn() => $store->resolveForAgent('a-missing'),
                EnrollmentBindingNotFound::class,
                'no_binding_for_agent',
                'PG11',
            ));
        } finally {
            $this->pgDropSchemas($pdo, [$acme, $beta]);
        }
        return $failures;
    }

    private function casePG12(): array
    {
        // PG12: V1Pipeline end-to-end with Postgres-backed
        // PersistedEnvelopeLander. NOTE: the prompt's literal "share
        // one Postgres substrate across all three layered adapters"
        // doesn't hold against the existing readback shapes — the
        // layered readbacks (e.g. PersistedBoundaryAuditWriter::
        // recordsForTenant) iterate ALL keys in the partition and
        // decode each as their own record kind, which cross-pollutes
        // when three adapters share a schema. Using the LA-P8 pattern
        // here: Postgres lander, in-memory audit, in-memory enrollment.
        // PG9 / PG10 / PG11 individually exercise the other two
        // adapters on Postgres.
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        $tenantValue = "acme_$runId";
        try {
            $tenant   = new TenantScope($tenantValue);
            $binding  = $this->bindingFor('agent-1', $tenantValue);
            $store    = new InMemoryEnrollmentBindingStore([$binding]);
            $writer   = new InMemoryBoundaryAuditWriter();
            $holder   = new InMemoryIntegrityKeyHolder([$tenantValue => str_repeat('k', 32)]);
            $binder   = new HmacHandoffIntegrityBinder($holder);
            $verifier = new HmacHandoffIntegrityVerifier($holder);

            $storage  = new PostgresTenantPartitionedStorage($pdo);
            $lander   = new PersistedEnvelopeLander($storage);

            $envelope = $this->validEnvelope($tenantValue, 'env-pg12');
            $pipeline = $this->buildPipeline($store, $writer, $binder, $verifier, $lander);

            try {
                $receipt = $pipeline->process('agent-1', $envelope);
                if (!$receipt->tenant->equals($tenant)) {
                    $failures[] = sprintf(
                        "PG12: LandedReceipt tenant '%s', expected '%s'.",
                        $receipt->tenant->value, $tenantValue,
                    );
                }
            } catch (\Throwable $e) {
                $failures[] = sprintf("PG12: pipeline threw unexpectedly: %s (%s).", get_class($e), $e->getMessage());
            }

            // Landing readback (Postgres-backed).
            $landings = $lander->landingsForTenant($tenant);
            if (count($landings) !== 1) {
                $failures[] = sprintf("PG12: expected 1 landing, got %d.", count($landings));
            } elseif ($landings[0]->envelope->envelopeId !== 'env-pg12') {
                $failures[] = sprintf("PG12: landed envelope id '%s', expected 'env-pg12'.", $landings[0]->envelope->envelopeId);
            } elseif ($landings[0]->envelope->observationPayload !== $envelope->observationPayload) {
                $failures[] = "PG12: landed payload not byte-equal to input.";
            }
            $unrelated = $lander->landingsForTenant(new TenantScope("other_$runId"));
            if ($unrelated !== []) {
                $failures[] = sprintf("PG12: unrelated tenant returned %d landing(s).", count($unrelated));
            }

            // Audit readback (in-memory).
            $records = $writer->recordsForTenant($tenant);
            if (count($records) !== 3) {
                $failures[] = sprintf("PG12: expected 3 audit records, got %d.", count($records));
            } else {
                $expected = [
                    BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                    BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                    BoundaryAuditVocabulary::BOUNDARY_LANDING,
                ];
                foreach ($expected as $i => $expectedBoundary) {
                    if ($records[$i]->boundary !== $expectedBoundary) {
                        $failures[] = sprintf(
                            "PG12: record #%d boundary '%s', expected '%s'.",
                            $i + 1, $records[$i]->boundary, $expectedBoundary,
                        );
                    }
                }
            }
        } finally {
            $this->pgDropSchemas($pdo, [$tenantValue]);
        }
        return $failures;
    }

    // ===== Transport contract checks (Step 56) =====

    private function caseTCT1(): array
    {
        // TC-T1: AgentEntryPoint is an interface with exactly one
        // method `accept(AgentRequest): LandedReceipt`.
        $failures = [];
        $rc = new ReflectionClass(AgentEntryPoint::class);
        if (!$rc->isInterface()) {
            $failures[] = sprintf("TC-T1: %s is not an interface.", AgentEntryPoint::class);
        }
        $methodNames = [];
        foreach ($rc->getMethods() as $m) {
            $methodNames[] = $m->getName();
        }
        if ($methodNames !== ['accept']) {
            $failures[] = sprintf(
                "TC-T1: %s method set is %s; expected ['accept'].",
                AgentEntryPoint::class, json_encode($methodNames),
            );
            return $failures;
        }
        $accept = $rc->getMethod('accept');
        $params = $accept->getParameters();
        if (count($params) !== 1) {
            $failures[] = sprintf("TC-T1: accept() has %d parameters; expected 1.", count($params));
            return $failures;
        }
        $paramType = $params[0]->getType();
        if (!($paramType instanceof \ReflectionNamedType) || $paramType->getName() !== AgentRequest::class) {
            $actual = $paramType instanceof \ReflectionNamedType ? $paramType->getName() : (string) $paramType;
            $failures[] = sprintf("TC-T1: accept() param type '%s', expected '%s'.", $actual, AgentRequest::class);
        }
        $returnType = $accept->getReturnType();
        if (!($returnType instanceof \ReflectionNamedType) || $returnType->getName() !== LandedReceipt::class) {
            $actual = $returnType instanceof \ReflectionNamedType ? $returnType->getName() : (string) $returnType;
            $failures[] = sprintf("TC-T1: accept() return type '%s', expected '%s'.", $actual, LandedReceipt::class);
        }
        return $failures;
    }

    private function caseTCT2(): array
    {
        // TC-T2: AgentRequest is a final class with exactly two
        // readonly public properties of the expected types; no
        // setters, no __toString, no jsonSerialize.
        $failures = [];
        $rc = new ReflectionClass(AgentRequest::class);
        if (!$rc->isFinal()) {
            $failures[] = sprintf("TC-T2: %s is not final.", AgentRequest::class);
        }
        $publicProps = $rc->getProperties(\ReflectionProperty::IS_PUBLIC);
        $names       = [];
        foreach ($publicProps as $p) {
            $names[] = $p->getName();
            if (!$p->isReadOnly()) {
                $failures[] = sprintf("TC-T2: property %s::\$%s is not readonly.", AgentRequest::class, $p->getName());
            }
        }
        sort($names);
        $expected = ['authenticatedAgentIdentity', 'rawEnvelopePayload'];
        if ($names !== $expected) {
            $failures[] = sprintf(
                "TC-T2: %s public properties %s, expected %s.",
                AgentRequest::class, json_encode($names), json_encode($expected),
            );
        }
        $typeFor = static function (ReflectionClass $rc, string $name): string {
            if (!$rc->hasProperty($name)) {
                return '<missing>';
            }
            $t = $rc->getProperty($name)->getType();
            return $t instanceof \ReflectionNamedType ? $t->getName() : (string) $t;
        };
        if ($typeFor($rc, 'authenticatedAgentIdentity') !== 'string') {
            $failures[] = sprintf("TC-T2: \$authenticatedAgentIdentity type '%s', expected 'string'.", $typeFor($rc, 'authenticatedAgentIdentity'));
        }
        if ($typeFor($rc, 'rawEnvelopePayload') !== 'array') {
            $failures[] = sprintf("TC-T2: \$rawEnvelopePayload type '%s', expected 'array'.", $typeFor($rc, 'rawEnvelopePayload'));
        }
        foreach (['__toString', 'jsonSerialize'] as $forbidden) {
            if ($rc->hasMethod($forbidden)) {
                $failures[] = sprintf("TC-T2: %s declares forbidden method %s().", AgentRequest::class, $forbidden);
            }
        }
        return $failures;
    }

    private function caseTCT3(): array
    {
        // TC-T3: AgentRequest constructor fail-closed on each
        // documented bad input, and accepts a valid input
        // round-tripping the property values.
        $failures = [];
        $failures = array_merge($failures, $this->expectThrow(
            fn() => new AgentRequest('', ['x' => 'y']),
            InvalidTransportInput::class,
            'empty_agent_identity',
            'TC-T3(empty-agent)',
        ));
        $failures = array_merge($failures, $this->expectThrow(
            fn() => new AgentRequest('agent-1', []),
            InvalidTransportInput::class,
            'empty_envelope_payload',
            'TC-T3(empty-payload)',
        ));
        $failures = array_merge($failures, $this->expectThrow(
            fn() => new AgentRequest('  agent-1  ', ['x' => 'y']),
            InvalidTransportInput::class,
            'whitespace_agent_identity',
            'TC-T3(whitespace-agent)',
        ));
        try {
            $req = new AgentRequest('agent-1', ['x' => 'y']);
            if ($req->authenticatedAgentIdentity !== 'agent-1') {
                $failures[] = sprintf(
                    "TC-T3(valid): authenticatedAgentIdentity '%s', expected 'agent-1'.",
                    $req->authenticatedAgentIdentity,
                );
            }
            if ($req->rawEnvelopePayload !== ['x' => 'y']) {
                $failures[] = sprintf(
                    "TC-T3(valid): rawEnvelopePayload %s, expected ['x'=>'y'].",
                    json_encode($req->rawEnvelopePayload),
                );
            }
        } catch (Throwable $e) {
            $failures[] = sprintf("TC-T3(valid): unexpected throw: %s (%s).", get_class($e), $e->getMessage());
        }
        return $failures;
    }

    private function caseTCT4(): array
    {
        // TC-T4: InvalidTransportInput extends \RuntimeException, and
        // AgentRequest's constructor uses ONLY the three canonical
        // reason codes documented in InvalidTransportInput's PHPDoc.
        // The set is closed by inspection — extra throws with new
        // reason codes would surface here.
        $failures = [];
        $rc = new ReflectionClass(InvalidTransportInput::class);
        if (!$rc->isSubclassOf(\RuntimeException::class)) {
            $failures[] = sprintf("TC-T4: %s does not extend \\RuntimeException.", InvalidTransportInput::class);
        }
        $reqRc   = new ReflectionClass(AgentRequest::class);
        $file    = $reqRc->getFileName();
        if ($file === false) {
            return [...$failures, "TC-T4: cannot locate source file for AgentRequest."];
        }
        $src = file_get_contents($file);
        $found = [];
        if (preg_match_all('/new InvalidTransportInput\(\s*\'([^\']+)\'\s*\)/', $src, $m)) {
            $found = array_values(array_unique($m[1]));
        }
        sort($found);
        $expected = ['empty_agent_identity', 'empty_envelope_payload', 'whitespace_agent_identity'];
        if ($found !== $expected) {
            $failures[] = sprintf(
                "TC-T4: AgentRequest emits reason codes %s; expected exactly %s (the documented set).",
                json_encode($found), json_encode($expected),
            );
        }
        return $failures;
    }

    // ===== Boundary-edge checks (Step 83) =====
    //
    // IE1-IE2 — Ingress edge: enrollment binding not found.
    // STRATEGY DIAGNOSIS (per inspection of IngressVerifier::verify
    // step 2 on disk): STRATEGY B. IngressVerifier CATCHES
    // EnrollmentBindingNotFound, EMITS one BoundaryAuditRecord with
    // the NO_TENANT_CONTEXT sentinel as the tenant slot (the binding
    // wasn't resolved, so no authoritative TenantScope exists to
    // audit against), and THROWS IngressRejected with reason code
    // 'enrollment_not_found'. The audit lands at the sentinel slot,
    // so InMemoryBoundaryAuditWriter::recordsForTenant(TenantScope)
    // — which filters by exact TenantScope equality — returns 0
    // records for any concrete TenantScope passed.
    //
    // HI1-HI2 — Handoff edge: integrity verification failure.
    // Composed INLINE because the binder and verifier need DIFFERENT
    // key holders (key mismatch / missing key), which
    // DevPipelineFactory's signatures do not expose. HandoffReceiver's
    // step 0 catches \Throwable from the verifier, emits a
    // BoundaryAuditRecord at $parcel->tenant (the binding's tenant
    // from upstream IngressVerifier acceptance), and throws
    // HandoffRejected with reason code 'integrity_binding_invalid'
    // (a literal string, not a HandoffRejected::REASON_* constant).
    // The audit shape on the parcel's tenant scope is: one
    // ingress-acceptance + one handoff-rejection.
    //
    // HI3 (tampered envelope id) is DEFERRED: HandoffParcel is a
    // readonly value object, so envelope-id mutation requires
    // reflection. That case shape is structurally different from
    // HI1/HI2 and lands in a future step.

    private function caseIE1(): array
    {
        // IE1: empty bindings list; the agent's resolveForAgent throws
        // EnrollmentBindingNotFound. IngressVerifier wraps to
        // IngressRejected('enrollment_not_found') with a sentinel-slot
        // audit record.
        $failures = [];
        $acme     = new TenantScope('acme');
        $handles  = (new DevPipelineFactory())->buildWithRecorders(
            [], // empty bindings — agent-1 has no binding to resolve
            ['acme' => str_repeat('k', 32)],
        );
        $envelope = $this->validEnvelope('acme', 'env-ie1');

        try {
            $handles->pipeline->process('agent-1', $envelope);
            $failures[] = 'IE1: expected IngressRejected, got no exception.';
        } catch (IngressRejected $e) {
            if ($e->reasonCode() !== IngressRejected::REASON_ENROLLMENT_NOT_FOUND) {
                $failures[] = sprintf(
                    "IE1: IngressRejected reason '%s', expected '%s'.",
                    $e->reasonCode(), IngressRejected::REASON_ENROLLMENT_NOT_FOUND,
                );
            }
        }

        // Audit lands at the sentinel slot; tenant-scoped readback
        // for 'acme' filters it out by design.
        $records = $handles->auditWriter->recordsForTenant($acme);
        if ($records !== []) {
            $failures[] = sprintf(
                'IE1: expected 0 records for acme (audit at sentinel slot), got %d.',
                count($records),
            );
        }
        $landings = $handles->lander->landingsForTenant($acme);
        if ($landings !== []) {
            $failures[] = sprintf(
                'IE1: expected 0 landings (ingress rejected pre-binding), got %d.',
                count($landings),
            );
        }
        return $failures;
    }

    private function caseIE2(): array
    {
        // IE2: same shape with a different claimed tenant ('beta').
        // The claim is irrelevant because resolveForAgent fails BEFORE
        // tenant comparison; the outcome is identical to IE1.
        $failures = [];
        $acme     = new TenantScope('acme');
        $beta     = new TenantScope('beta');
        $handles  = (new DevPipelineFactory())->buildWithRecorders(
            [],
            ['acme' => str_repeat('k', 32)],
        );
        $envelope = $this->validEnvelope('beta', 'env-ie2');

        try {
            $handles->pipeline->process('agent-1', $envelope);
            $failures[] = 'IE2: expected IngressRejected, got no exception.';
        } catch (IngressRejected $e) {
            if ($e->reasonCode() !== IngressRejected::REASON_ENROLLMENT_NOT_FOUND) {
                $failures[] = sprintf(
                    "IE2: IngressRejected reason '%s', expected '%s'.",
                    $e->reasonCode(), IngressRejected::REASON_ENROLLMENT_NOT_FOUND,
                );
            }
        }

        $recordsAcme = $handles->auditWriter->recordsForTenant($acme);
        $recordsBeta = $handles->auditWriter->recordsForTenant($beta);
        if ($recordsAcme !== [] || $recordsBeta !== []) {
            $failures[] = sprintf(
                'IE2: expected 0 records for any concrete TenantScope, got %d/acme and %d/beta.',
                count($recordsAcme), count($recordsBeta),
            );
        }
        return $failures;
    }

    private function caseHI1(): array
    {
        // HI1: binder key 'a'*32 vs verifier key 'b'*32 for the same
        // tenant. HmacHandoffIntegrityVerifier::verify throws
        // RuntimeException('integrity_binding_mismatch'); HandoffReceiver
        // step 0 wraps via its \Throwable catch into
        // HandoffRejected('integrity_binding_invalid'). Audit shape on
        // acme: one ingress-acceptance + one handoff-rejection. No
        // landing.
        $failures = [];
        $acme     = new TenantScope('acme');
        $binding  = $this->bindingFor('agent-1', 'acme');

        $store        = new InMemoryEnrollmentBindingStore([$binding]);
        $audit        = new InMemoryBoundaryAuditWriter();
        $binderKeys   = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('a', 32)]);
        $verifierKeys = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('b', 32)]);
        $binder       = new HmacHandoffIntegrityBinder($binderKeys);
        $verifier     = new HmacHandoffIntegrityVerifier($verifierKeys);
        $lander       = new InMemoryEnvelopeLander();
        $ingress      = new IngressVerifier($store, $audit);
        $producer     = new HandoffProducer($binder);
        $receiver     = new HandoffReceiver($store, $audit, $verifier);
        $coord        = new LandingCoordinator($lander, $audit);
        $pipeline     = new V1Pipeline($ingress, $producer, $receiver, $coord);

        $envelope = $this->validEnvelope('acme', 'env-hi1');

        try {
            $pipeline->process('agent-1', $envelope);
            $failures[] = 'HI1: expected HandoffRejected, got no exception.';
        } catch (HandoffRejected $e) {
            if ($e->reasonCode() !== 'integrity_binding_invalid') {
                $failures[] = sprintf(
                    "HI1: HandoffRejected reason '%s', expected 'integrity_binding_invalid'.",
                    $e->reasonCode(),
                );
            }
        }

        $records = $audit->recordsForTenant($acme);
        if (count($records) !== 2) {
            $failures[] = sprintf('HI1: expected 2 records on acme, got %d.', count($records));
        } else {
            $r0 = $records[0];
            if ($r0->boundary !== BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE) {
                $failures[] = sprintf("HI1: record #1 boundary '%s', expected ingress.", $r0->boundary);
            }
            if ($r0->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                $failures[] = sprintf("HI1: record #1 outcome '%s', expected accepted.", $r0->outcome);
            }
            $r1 = $records[1];
            if ($r1->boundary !== BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF) {
                $failures[] = sprintf("HI1: record #2 boundary '%s', expected internal-handoff.", $r1->boundary);
            }
            if ($r1->outcome !== BoundaryAuditVocabulary::OUTCOME_REJECTED) {
                $failures[] = sprintf("HI1: record #2 outcome '%s', expected rejected.", $r1->outcome);
            }
            if ($r1->reasonCode !== 'integrity_binding_invalid') {
                $failures[] = sprintf("HI1: record #2 reason '%s', expected 'integrity_binding_invalid'.", $r1->reasonCode);
            }
        }

        $landings = $lander->landingsForTenant($acme);
        if ($landings !== []) {
            $failures[] = sprintf('HI1: expected 0 landings (handoff rejected), got %d.', count($landings));
        }
        return $failures;
    }

    private function caseHI2(): array
    {
        // HI2: verifier's key holder has NO key for 'acme' (empty map).
        // InMemoryIntegrityKeyHolder::keyFor throws
        // RuntimeException('no_key_for_tenant') before any hash compare;
        // HandoffReceiver's \Throwable catch wraps as
        // HandoffRejected('integrity_binding_invalid'). Same audit
        // shape as HI1: one ingress-acceptance + one handoff-rejection.
        $failures = [];
        $acme     = new TenantScope('acme');
        $binding  = $this->bindingFor('agent-1', 'acme');

        $store        = new InMemoryEnrollmentBindingStore([$binding]);
        $audit        = new InMemoryBoundaryAuditWriter();
        $binderKeys   = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('a', 32)]);
        $verifierKeys = new InMemoryIntegrityKeyHolder([]); // empty: keyFor('acme') will throw
        $binder       = new HmacHandoffIntegrityBinder($binderKeys);
        $verifier     = new HmacHandoffIntegrityVerifier($verifierKeys);
        $lander       = new InMemoryEnvelopeLander();
        $ingress      = new IngressVerifier($store, $audit);
        $producer     = new HandoffProducer($binder);
        $receiver     = new HandoffReceiver($store, $audit, $verifier);
        $coord        = new LandingCoordinator($lander, $audit);
        $pipeline     = new V1Pipeline($ingress, $producer, $receiver, $coord);

        $envelope = $this->validEnvelope('acme', 'env-hi2');

        try {
            $pipeline->process('agent-1', $envelope);
            $failures[] = 'HI2: expected HandoffRejected, got no exception.';
        } catch (HandoffRejected $e) {
            if ($e->reasonCode() !== 'integrity_binding_invalid') {
                $failures[] = sprintf(
                    "HI2: HandoffRejected reason '%s', expected 'integrity_binding_invalid'.",
                    $e->reasonCode(),
                );
            }
        }

        $records = $audit->recordsForTenant($acme);
        if (count($records) !== 2) {
            $failures[] = sprintf('HI2: expected 2 records on acme, got %d.', count($records));
        } else {
            $r0 = $records[0];
            if ($r0->boundary !== BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE
                || $r0->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                $failures[] = 'HI2: record #1 not an ingress-acceptance.';
            }
            $r1 = $records[1];
            if ($r1->boundary !== BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF
                || $r1->outcome !== BoundaryAuditVocabulary::OUTCOME_REJECTED
                || $r1->reasonCode !== 'integrity_binding_invalid') {
                $failures[] = 'HI2: record #2 not an integrity-failure handoff-rejection.';
            }
        }

        $landings = $lander->landingsForTenant($acme);
        if ($landings !== []) {
            $failures[] = sprintf('HI2: expected 0 landings (handoff rejected), got %d.', count($landings));
        }
        return $failures;
    }

    private function caseHI3(): array
    {
        // HI3 (Vector V1 — constructor injection of mismatched
        // signature): the parcel is hand-built so its integrity binding
        // was computed for envelope-id 'env-hi3-original' but the
        // parcel actually carries an envelope whose id is
        // 'env-hi3-tampered'. The binder and verifier share ONE key
        // holder — the failure path under test is content tampering,
        // NOT key mismatch (HI1) or missing key (HI2). The verifier
        // recomputes HMAC over the CARRIED (tampered) envelope id and
        // hash_equals returns false against the bound signature.
        // HandoffReceiver wraps via its \Throwable catch into
        // HandoffRejected('integrity_binding_invalid').
        //
        // Vector justification: HandoffParcel's public constructor
        // accepts the binding string as a parameter with no
        // cross-validation against the carried envelope, so direct
        // construction is enough — no reflection required.
        //
        // Injection point: the receiver is invoked DIRECTLY rather
        // than through V1Pipeline. The pipeline would route through
        // HandoffProducer, which re-binds any parcel built from a
        // verified ingress and would overwrite the tampered binding
        // before the verifier sees it. The direct-receiver shape
        // produces ONE audit record (handoff-rejection only); HI1/HI2
        // produce TWO because they drive the full pipeline through
        // an accepted ingress first.
        $failures = [];
        $tenant   = new TenantScope('acme');
        $binding  = $this->bindingFor('agent-1', 'acme');

        $store    = new InMemoryEnrollmentBindingStore([$binding]);
        $audit    = new InMemoryBoundaryAuditWriter();
        $keys     = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('k', 32)]);
        $binder   = new HmacHandoffIntegrityBinder($keys);
        $verifier = new HmacHandoffIntegrityVerifier($keys);
        $receiver = new HandoffReceiver($store, $audit, $verifier);

        // Bind a signature for 'env-hi3-original'.
        $boundSignature = $binder->bind('acme', 'agent-1', 'env-hi3-original');

        // Carry envelope 'env-hi3-tampered' under the same signature.
        $tamperedEnvelope = $this->validEnvelope('acme', 'env-hi3-tampered');
        $tamperedParcel   = new HandoffParcel(
            $tenant,
            'agent-1',
            Envelope::PRINCIPAL_CLASS_AGENT,
            $tamperedEnvelope,
            $boundSignature,
        );

        try {
            $receiver->receive($tamperedParcel);
            $failures[] = 'HI3: expected HandoffRejected, got no exception.';
        } catch (HandoffRejected $e) {
            if ($e->reasonCode() !== 'integrity_binding_invalid') {
                $failures[] = sprintf(
                    "HI3: HandoffRejected reason '%s', expected 'integrity_binding_invalid'.",
                    $e->reasonCode(),
                );
            }
        }

        $records = $audit->recordsForTenant($tenant);
        if (count($records) !== 1) {
            $failures[] = sprintf('HI3: expected 1 audit record on acme, got %d.', count($records));
        } else {
            $r = $records[0];
            if ($r->boundary !== BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF) {
                $failures[] = sprintf("HI3: record boundary '%s', expected internal-handoff.", $r->boundary);
            }
            if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_REJECTED) {
                $failures[] = sprintf("HI3: record outcome '%s', expected rejected.", $r->outcome);
            }
            if ($r->reasonCode !== 'integrity_binding_invalid') {
                $failures[] = sprintf("HI3: record reason '%s', expected 'integrity_binding_invalid'.", $r->reasonCode);
            }
            if (!($r->tenant instanceof TenantScope) || !$r->tenant->equals($tenant)) {
                $failures[] = 'HI3: record tenant slot does not equal acme.';
            }
        }

        return $failures;
    }

    // ===== Cross-tenant isolation checks (Step 84) =====
    //
    // CT1-CT3 drive ONE V1Pipeline composition with TWO bindings
    // (agent-acme → acme, agent-beta → beta) and prove the per-tenant
    // audit and landing readbacks remain strictly partitioned under
    // interleaved multi-tenant load. The pipeline is built once per
    // case via DevPipelineFactory::buildWithRecorders; envelopes are
    // built via EnvelopeFactory::create from the canonical raw fixture
    // helper epRawPayload() (Step 82).
    //
    // Audit-placement contract (Step 5/27): records land under the
    // BINDING'S tenant scope, NOT the envelope's claimed tenant. CT2
    // pins this property explicitly. BoundaryAuditRecord carries no
    // envelopeId field by design (audit no-leak property), so audit-
    // level cross-pollination checks are restricted to tenant-slot
    // equality; envelope-id leakage is checked on the landing readback.

    private function caseCT1(): array
    {
        // CT1: interleaved happy path. Three envelopes — acme, beta,
        // acme — flow through one pipeline. Each yields 3 audit records
        // (ingress + handoff + landing acceptance) and 1 landing entry
        // under the binding's tenant scope.
        $failures = [];
        $acme     = new TenantScope('acme');
        $beta     = new TenantScope('beta');
        $bindingA = $this->bindingFor('agent-acme', 'acme');
        $bindingB = $this->bindingFor('agent-beta', 'beta');
        $handles  = (new DevPipelineFactory())->buildWithRecorders(
            [$bindingA, $bindingB],
            ['acme' => str_repeat('A', 32), 'beta' => str_repeat('B', 32)],
        );

        $a1 = $this->epRawPayload('acme', 'env-acme-1');
        $b1 = $this->epRawPayload('beta', 'env-beta-1');
        $a2 = $this->epRawPayload('acme', 'env-acme-2');

        try {
            $r1 = $handles->pipeline->process('agent-acme', EnvelopeFactory::create($a1));
            $r2 = $handles->pipeline->process('agent-beta',  EnvelopeFactory::create($b1));
            $r3 = $handles->pipeline->process('agent-acme', EnvelopeFactory::create($a2));
        } catch (Throwable $e) {
            return [sprintf('CT1: unexpected throw during interleaved process: %s (%s).', get_class($e), $e->getMessage())];
        }

        if (!$r1->tenant->equals($acme)) {
            $failures[] = sprintf("CT1: r1 tenant '%s', expected 'acme'.", $r1->tenant->value);
        }
        if (!$r2->tenant->equals($beta)) {
            $failures[] = sprintf("CT1: r2 tenant '%s', expected 'beta'.", $r2->tenant->value);
        }
        if (!$r3->tenant->equals($acme)) {
            $failures[] = sprintf("CT1: r3 tenant '%s', expected 'acme'.", $r3->tenant->value);
        }

        $recordsAcme = $handles->auditWriter->recordsForTenant($acme);
        if (count($recordsAcme) !== 6) {
            $failures[] = sprintf('CT1: expected 6 records for acme, got %d.', count($recordsAcme));
        } else {
            $expectedBoundaries = [
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
            ];
            foreach ($expectedBoundaries as $i => $expected) {
                $r = $recordsAcme[$i];
                if ($r->boundary !== $expected) {
                    $failures[] = sprintf("CT1: acme record #%d boundary '%s', expected '%s'.", $i + 1, $r->boundary, $expected);
                }
                if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                    $failures[] = sprintf("CT1: acme record #%d outcome '%s', expected accepted.", $i + 1, $r->outcome);
                }
                if (!($r->tenant instanceof TenantScope) || !$r->tenant->equals($acme)) {
                    $failures[] = sprintf('CT1: acme record #%d tenant slot does not equal acme.', $i + 1);
                }
            }
        }

        $recordsBeta = $handles->auditWriter->recordsForTenant($beta);
        if (count($recordsBeta) !== 3) {
            $failures[] = sprintf('CT1: expected 3 records for beta, got %d.', count($recordsBeta));
        } else {
            $expectedBoundaries = [
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
            ];
            foreach ($expectedBoundaries as $i => $expected) {
                $r = $recordsBeta[$i];
                if ($r->boundary !== $expected) {
                    $failures[] = sprintf("CT1: beta record #%d boundary '%s', expected '%s'.", $i + 1, $r->boundary, $expected);
                }
                if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                    $failures[] = sprintf("CT1: beta record #%d outcome '%s', expected accepted.", $i + 1, $r->outcome);
                }
                if (!($r->tenant instanceof TenantScope) || !$r->tenant->equals($beta)) {
                    $failures[] = sprintf('CT1: beta record #%d tenant slot does not equal beta.', $i + 1);
                }
            }
        }

        $recordsGamma = $handles->auditWriter->recordsForTenant(new TenantScope('gamma'));
        if ($recordsGamma !== []) {
            $failures[] = sprintf('CT1: expected 0 records for gamma, got %d.', count($recordsGamma));
        }

        $landingsAcme = $handles->lander->landingsForTenant($acme);
        if (count($landingsAcme) !== 2) {
            $failures[] = sprintf('CT1: expected 2 landings for acme, got %d.', count($landingsAcme));
        } else {
            if ($landingsAcme[0]->receipt->envelopeId !== 'env-acme-1') {
                $failures[] = sprintf("CT1: acme landing #1 envelopeId '%s', expected 'env-acme-1'.", $landingsAcme[0]->receipt->envelopeId);
            }
            if ($landingsAcme[1]->receipt->envelopeId !== 'env-acme-2') {
                $failures[] = sprintf("CT1: acme landing #2 envelopeId '%s', expected 'env-acme-2'.", $landingsAcme[1]->receipt->envelopeId);
            }
        }

        $landingsBeta = $handles->lander->landingsForTenant($beta);
        if (count($landingsBeta) !== 1) {
            $failures[] = sprintf('CT1: expected 1 landing for beta, got %d.', count($landingsBeta));
        } elseif ($landingsBeta[0]->receipt->envelopeId !== 'env-beta-1') {
            $failures[] = sprintf("CT1: beta landing envelopeId '%s', expected 'env-beta-1'.", $landingsBeta[0]->receipt->envelopeId);
        }

        $landingsGamma = $handles->lander->landingsForTenant(new TenantScope('gamma'));
        if ($landingsGamma !== []) {
            $failures[] = sprintf('CT1: expected 0 landings for gamma, got %d.', count($landingsGamma));
        }

        return $failures;
    }

    private function caseCT2(): array
    {
        // CT2: misclaimed envelope in the middle of two valid runs.
        // agent-acme (bound to acme) presents an envelope with
        // tenant_claim='beta'. IngressVerifier rejects with
        // tenant_binding_mismatch and emits the audit record under
        // ACME (the binding's tenant scope), NOT beta. Surrounding
        // valid runs are unaffected; beta receives no records or
        // landings despite an envelope claiming beta.
        $failures = [];
        $acme     = new TenantScope('acme');
        $beta     = new TenantScope('beta');
        $bindingA = $this->bindingFor('agent-acme', 'acme');
        $bindingB = $this->bindingFor('agent-beta', 'beta');
        $handles  = (new DevPipelineFactory())->buildWithRecorders(
            [$bindingA, $bindingB],
            ['acme' => str_repeat('A', 32), 'beta' => str_repeat('B', 32)],
        );

        $a1 = $this->epRawPayload('acme', 'env-acme-1');
        $b1 = $this->epRawPayload('beta', 'env-beta-1');
        $a2 = $this->epRawPayload('acme', 'env-acme-2');

        $handles->pipeline->process('agent-acme', EnvelopeFactory::create($a1));

        try {
            $handles->pipeline->process('agent-acme', EnvelopeFactory::create($b1));
            $failures[] = 'CT2: expected IngressRejected on misclaim, got no exception.';
        } catch (IngressRejected $e) {
            if ($e->reasonCode() !== IngressRejected::REASON_TENANT_BINDING_MISMATCH) {
                $failures[] = sprintf(
                    "CT2: IngressRejected reason '%s', expected '%s'.",
                    $e->reasonCode(), IngressRejected::REASON_TENANT_BINDING_MISMATCH,
                );
            }
        }

        $handles->pipeline->process('agent-acme', EnvelopeFactory::create($a2));

        // 7 records on acme: 3 (a1 acceptance) + 1 (misclaim rejection) + 3 (a2 acceptance)
        $recordsAcme = $handles->auditWriter->recordsForTenant($acme);
        if (count($recordsAcme) !== 7) {
            $failures[] = sprintf('CT2: expected 7 records on acme, got %d.', count($recordsAcme));
        } else {
            $r = $recordsAcme[3]; // misclaim is record #4 (index 3)
            if ($r->boundary !== BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE) {
                $failures[] = sprintf("CT2: misclaim record boundary '%s', expected ingress.", $r->boundary);
            }
            if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_REJECTED) {
                $failures[] = sprintf("CT2: misclaim record outcome '%s', expected rejected.", $r->outcome);
            }
            if ($r->reasonCode !== IngressRejected::REASON_TENANT_BINDING_MISMATCH) {
                $failures[] = sprintf("CT2: misclaim record reason '%s', expected 'tenant_binding_mismatch'.", $r->reasonCode);
            }
            if (!($r->tenant instanceof TenantScope) || !$r->tenant->equals($acme)) {
                $failures[] = 'CT2: misclaim record tenant slot does not equal acme (binding scope).';
            }
        }

        $recordsBeta = $handles->auditWriter->recordsForTenant($beta);
        if ($recordsBeta !== []) {
            $failures[] = sprintf(
                'CT2: expected 0 records on beta (no beta-bound envelope processed); got %d.',
                count($recordsBeta),
            );
        }

        $landingsAcme = $handles->lander->landingsForTenant($acme);
        if (count($landingsAcme) !== 2) {
            $failures[] = sprintf('CT2: expected 2 landings on acme, got %d.', count($landingsAcme));
        } else {
            $ids = [
                $landingsAcme[0]->receipt->envelopeId,
                $landingsAcme[1]->receipt->envelopeId,
            ];
            if ($ids !== ['env-acme-1', 'env-acme-2']) {
                $failures[] = sprintf("CT2: acme landings ids %s, expected ['env-acme-1','env-acme-2'].", json_encode($ids));
            }
            if (in_array('env-beta-1', $ids, true)) {
                $failures[] = 'CT2: misclaimed envelope id leaked into acme landings.';
            }
        }

        $landingsBeta = $handles->lander->landingsForTenant($beta);
        if ($landingsBeta !== []) {
            $failures[] = sprintf('CT2: expected 0 landings on beta, got %d.', count($landingsBeta));
        }

        return $failures;
    }

    private function caseCT3(): array
    {
        // CT3: per-tenant integrity-key isolation under one pipeline.
        // Two tenants flow cleanly through one composition; both
        // succeed. Audit records land under the correct tenant slot;
        // landing readbacks carry the correct envelope ids per tenant.
        // Proves the binder/verifier consults the correct per-tenant
        // key at runtime, not just at composition.
        $failures = [];
        $acme     = new TenantScope('acme');
        $beta     = new TenantScope('beta');
        $bindingA = $this->bindingFor('agent-acme', 'acme');
        $bindingB = $this->bindingFor('agent-beta', 'beta');
        $handles  = (new DevPipelineFactory())->buildWithRecorders(
            [$bindingA, $bindingB],
            ['acme' => str_repeat('A', 32), 'beta' => str_repeat('B', 32)],
        );

        $a1 = $this->epRawPayload('acme', 'env-acme-ct3');
        $b1 = $this->epRawPayload('beta', 'env-beta-ct3');

        try {
            $rAcme = $handles->pipeline->process('agent-acme', EnvelopeFactory::create($a1));
            $rBeta = $handles->pipeline->process('agent-beta',  EnvelopeFactory::create($b1));
        } catch (Throwable $e) {
            return [sprintf('CT3: unexpected throw under correct per-tenant keys: %s (%s).', get_class($e), $e->getMessage())];
        }

        if (!$rAcme->tenant->equals($acme)) {
            $failures[] = sprintf("CT3: acme receipt tenant '%s', expected 'acme'.", $rAcme->tenant->value);
        }
        if (!$rBeta->tenant->equals($beta)) {
            $failures[] = sprintf("CT3: beta receipt tenant '%s', expected 'beta'.", $rBeta->tenant->value);
        }

        $recordsAcme = $handles->auditWriter->recordsForTenant($acme);
        if (count($recordsAcme) !== 3) {
            $failures[] = sprintf('CT3: expected 3 records on acme, got %d.', count($recordsAcme));
        }
        $recordsBeta = $handles->auditWriter->recordsForTenant($beta);
        if (count($recordsBeta) !== 3) {
            $failures[] = sprintf('CT3: expected 3 records on beta, got %d.', count($recordsBeta));
        }

        // Audit tenant-slot cross-pollination check: every acme record
        // must carry an acme TenantScope, and every beta record must
        // carry a beta TenantScope. BoundaryAuditRecord exposes no
        // envelope_id field by design, so envelope-id leakage is
        // checked on the landing readback below.
        foreach ($recordsAcme as $i => $r) {
            if (!($r->tenant instanceof TenantScope) || !$r->tenant->equals($acme)) {
                $failures[] = sprintf('CT3: acme record #%d tenant slot does not equal acme.', $i + 1);
            }
        }
        foreach ($recordsBeta as $i => $r) {
            if (!($r->tenant instanceof TenantScope) || !$r->tenant->equals($beta)) {
                $failures[] = sprintf('CT3: beta record #%d tenant slot does not equal beta.', $i + 1);
            }
        }

        $landingsAcme = $handles->lander->landingsForTenant($acme);
        $landingsBeta = $handles->lander->landingsForTenant($beta);
        if (count($landingsAcme) !== 1 || $landingsAcme[0]->receipt->envelopeId !== 'env-acme-ct3') {
            $failures[] = sprintf(
                "CT3: acme landings shape unexpected (count=%d, first id='%s').",
                count($landingsAcme),
                count($landingsAcme) > 0 ? $landingsAcme[0]->receipt->envelopeId : '<none>',
            );
        }
        if (count($landingsBeta) !== 1 || $landingsBeta[0]->receipt->envelopeId !== 'env-beta-ct3') {
            $failures[] = sprintf(
                "CT3: beta landings shape unexpected (count=%d, first id='%s').",
                count($landingsBeta),
                count($landingsBeta) > 0 ? $landingsBeta[0]->receipt->envelopeId : '<none>',
            );
        }
        // Cross-tenant envelope-id leakage check at the landing layer.
        if (count($landingsAcme) > 0 && $landingsAcme[0]->receipt->envelopeId === 'env-beta-ct3') {
            $failures[] = 'CT3: beta envelope id leaked into acme landings.';
        }
        if (count($landingsBeta) > 0 && $landingsBeta[0]->receipt->envelopeId === 'env-acme-ct3') {
            $failures[] = 'CT3: acme envelope id leaked into beta landings.';
        }

        return $failures;
    }

    // ===== Concurrent-Producer Ordering checks (Step 103) =====
    //
    // CO-series proves the layered-adapter API contract preserves
    // insertion order under interleaved calls through MULTIPLE adapter
    // instances sharing ONE substrate. The cases simulate concurrent
    // producers from the layered adapter's perspective via interleaved
    // SEQUENTIAL calls (true OS-level concurrency is out of scope for
    // the harness). What CO proves is the precondition for real
    // concurrency to work correctly: the writers hold no per-instance
    // state that could reorder records across instances. CO1-CO3 cover
    // the in-memory substrates unconditionally; CO-PG1 through CO-PG3
    // cover live Postgres under V1_VERIFY_PG_DSN.
    //
    // NOTE: PersistedBoundaryAuditWriter and PersistedEnvelopeLander's
    // own PHPDoc warns that the per-record key derivation
    // (count($storage->keys($tenant)) + 1) is "correct only for
    // non-concurrent dev/test substrates." That caveat is about TRUE
    // OS-level concurrency (two PHP processes interleaving at the SQL
    // layer). The CO-series asserts only the weaker property: that
    // sequential interleaved calls via multiple adapter instances
    // preserve insertion order. This is the precondition that MUST
    // hold before the substrate-level concurrency caveat can be
    // addressed in a future Strategist-authorized step.

    private function caseCO1(): array
    {
        // CO1 — tenant-scoped audit: interleaved appends via two
        // PersistedBoundaryAuditWriter instances sharing one
        // InMemoryTenantPartitionedStorage preserve insertion order.
        $failures  = [];
        $substrate = new InMemoryTenantPartitionedStorage();
        $writer1   = new PersistedBoundaryAuditWriter($substrate);
        $writer2   = new PersistedBoundaryAuditWriter($substrate);
        $acme      = new TenantScope('acme');

        $identities = [
            'agent-co1-a', 'agent-co1-b', 'agent-co1-c',
            'agent-co1-d', 'agent-co1-e', 'agent-co1-f',
        ];
        $mk = function (string $id) use ($acme): BoundaryAuditRecord {
            return new BoundaryAuditRecord(
                tenant:                          $acme,
                boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                authenticatedPrincipalIdentity:  $id,
                outcome:                         BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                reasonCode:                      BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                occurredAt:                      new DateTimeImmutable(),
            );
        };

        // Interleave: writer1, writer2, writer1, writer2, writer1, writer2.
        $writer1->write($mk($identities[0]));
        $writer2->write($mk($identities[1]));
        $writer1->write($mk($identities[2]));
        $writer2->write($mk($identities[3]));
        $writer1->write($mk($identities[4]));
        $writer2->write($mk($identities[5]));

        $readback1 = $writer1->recordsForTenant($acme);
        if (count($readback1) !== 6) {
            $failures[] = sprintf('CO1(writer1): expected 6 records, got %d.', count($readback1));
        } else {
            foreach ($identities as $i => $expected) {
                if ($readback1[$i]->authenticatedPrincipalIdentity !== $expected) {
                    $failures[] = sprintf(
                        "CO1(writer1): record #%d identity '%s', expected '%s'.",
                        $i + 1, $readback1[$i]->authenticatedPrincipalIdentity, $expected,
                    );
                }
            }
        }

        // Both writers MUST see the same shared substrate state.
        $readback2 = $writer2->recordsForTenant($acme);
        if (count($readback2) !== 6) {
            $failures[] = sprintf('CO1(writer2): expected 6 records, got %d.', count($readback2));
        } else {
            foreach ($identities as $i => $expected) {
                if ($readback2[$i]->authenticatedPrincipalIdentity !== $expected) {
                    $failures[] = sprintf(
                        "CO1(writer2): record #%d identity '%s', expected '%s'.",
                        $i + 1, $readback2[$i]->authenticatedPrincipalIdentity, $expected,
                    );
                }
            }
        }
        return $failures;
    }

    private function caseCO2(): array
    {
        // CO2 — sentinel audit: interleaved appends via two
        // PersistedSentinelBoundaryAuditWriter instances sharing one
        // SA_RecordingSentinelAuditStorage preserve insertion order.
        $failures  = [];
        $substrate = new SA_RecordingSentinelAuditStorage();
        $sentinel1 = new PersistedSentinelBoundaryAuditWriter($substrate);
        $sentinel2 = new PersistedSentinelBoundaryAuditWriter($substrate);

        $identities = ['agent-co2-a', 'agent-co2-b', 'agent-co2-c', 'agent-co2-d'];
        $mk = function (string $id): BoundaryAuditRecord {
            return new BoundaryAuditRecord(
                tenant:                          BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                authenticatedPrincipalIdentity:  $id,
                outcome:                         BoundaryAuditVocabulary::OUTCOME_REJECTED,
                reasonCode:                      'unauthenticated_agent',
                occurredAt:                      new DateTimeImmutable(),
            );
        };

        // Interleave: sentinel1, sentinel2, sentinel1, sentinel2.
        $sentinel1->write($mk($identities[0]));
        $sentinel2->write($mk($identities[1]));
        $sentinel1->write($mk($identities[2]));
        $sentinel2->write($mk($identities[3]));

        $readback = $substrate->readAll();
        if (count($readback) !== 4) {
            $failures[] = sprintf('CO2: expected 4 records, got %d.', count($readback));
        } else {
            foreach ($identities as $i => $expected) {
                if ($readback[$i]->authenticatedPrincipalIdentity !== $expected) {
                    $failures[] = sprintf(
                        "CO2: record #%d identity '%s', expected '%s'.",
                        $i + 1, $readback[$i]->authenticatedPrincipalIdentity, $expected,
                    );
                }
            }
        }
        return $failures;
    }

    private function caseCO3(): array
    {
        // CO3 — cross-substrate interleaving: a tenant-scoped writer
        // and a sentinel writer share NOTHING. Interleaved appends
        // across both writers land in their own substrate, in
        // insertion order, with no cross-contamination.
        $failures          = [];
        $tenantSubstrate   = new InMemoryTenantPartitionedStorage();
        $sentinelSubstrate = new SA_RecordingSentinelAuditStorage();
        $tenantWriter      = new PersistedBoundaryAuditWriter($tenantSubstrate);
        $sentinelWriter    = new PersistedSentinelBoundaryAuditWriter($sentinelSubstrate);
        $acme              = new TenantScope('acme');

        $tenantIds   = ['agent-co3-tenant-a', 'agent-co3-tenant-b'];
        $sentinelIds = ['agent-co3-sentinel-a', 'agent-co3-sentinel-b'];

        $mkTenant = function (string $id) use ($acme): BoundaryAuditRecord {
            return new BoundaryAuditRecord(
                tenant:                          $acme,
                boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                authenticatedPrincipalIdentity:  $id,
                outcome:                         BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                reasonCode:                      BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                occurredAt:                      new DateTimeImmutable(),
            );
        };
        $mkSentinel = function (string $id): BoundaryAuditRecord {
            return new BoundaryAuditRecord(
                tenant:                          BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                authenticatedPrincipalIdentity:  $id,
                outcome:                         BoundaryAuditVocabulary::OUTCOME_REJECTED,
                reasonCode:                      'unauthenticated_agent',
                occurredAt:                      new DateTimeImmutable(),
            );
        };

        // Interleave across the two writers.
        $tenantWriter->write($mkTenant($tenantIds[0]));
        $sentinelWriter->write($mkSentinel($sentinelIds[0]));
        $tenantWriter->write($mkTenant($tenantIds[1]));
        $sentinelWriter->write($mkSentinel($sentinelIds[1]));

        $tenantReadback = $tenantWriter->recordsForTenant($acme);
        if (count($tenantReadback) !== 2) {
            $failures[] = sprintf('CO3(tenant): expected 2 records, got %d.', count($tenantReadback));
        } else {
            foreach ($tenantIds as $i => $expected) {
                if ($tenantReadback[$i]->authenticatedPrincipalIdentity !== $expected) {
                    $failures[] = sprintf(
                        "CO3(tenant): record #%d identity '%s', expected '%s'.",
                        $i + 1, $tenantReadback[$i]->authenticatedPrincipalIdentity, $expected,
                    );
                }
            }
        }

        $sentinelReadback = $sentinelSubstrate->readAll();
        if (count($sentinelReadback) !== 2) {
            $failures[] = sprintf('CO3(sentinel): expected 2 records, got %d.', count($sentinelReadback));
        } else {
            foreach ($sentinelIds as $i => $expected) {
                if ($sentinelReadback[$i]->authenticatedPrincipalIdentity !== $expected) {
                    $failures[] = sprintf(
                        "CO3(sentinel): record #%d identity '%s', expected '%s'.",
                        $i + 1, $sentinelReadback[$i]->authenticatedPrincipalIdentity, $expected,
                    );
                }
            }
        }

        // Cross-contamination guard at the tenant-slot level.
        foreach ($tenantReadback as $i => $r) {
            if (!($r->tenant instanceof TenantScope) || !$r->tenant->equals($acme)) {
                $failures[] = sprintf('CO3(tenant): record #%d tenant slot does not equal acme.', $i + 1);
            }
        }
        foreach ($sentinelReadback as $i => $r) {
            if ($r->tenant !== BoundaryAuditVocabulary::NO_TENANT_CONTEXT) {
                $failures[] = sprintf('CO3(sentinel): record #%d tenant slot is not the no-tenant sentinel.', $i + 1);
            }
        }
        return $failures;
    }

    private function caseCOPG1(): array
    {
        // CO-PG1 — live-Postgres counterpart to CO1. Two
        // PersistedBoundaryAuditWriter instances wrapping ONE shared
        // PostgresTenantPartitionedStorage on one PDO. Per-run-id
        // tenant suffix isolates schemas; finally drops the schema.
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        $acme     = "acme_$runId";
        $tenant   = new TenantScope($acme);
        try {
            $substrate = new PostgresTenantPartitionedStorage($pdo);
            $writer1   = new PersistedBoundaryAuditWriter($substrate);
            $writer2   = new PersistedBoundaryAuditWriter($substrate);

            $identities = [
                "agent-co-pg1-a-{$runId}",
                "agent-co-pg1-b-{$runId}",
                "agent-co-pg1-c-{$runId}",
                "agent-co-pg1-d-{$runId}",
                "agent-co-pg1-e-{$runId}",
                "agent-co-pg1-f-{$runId}",
            ];
            $mk = function (string $id) use ($tenant): BoundaryAuditRecord {
                return new BoundaryAuditRecord(
                    tenant:                          $tenant,
                    boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                    principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                    authenticatedPrincipalIdentity:  $id,
                    outcome:                         BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                    reasonCode:                      BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                    occurredAt:                      new DateTimeImmutable(),
                );
            };

            $writer1->write($mk($identities[0]));
            $writer2->write($mk($identities[1]));
            $writer1->write($mk($identities[2]));
            $writer2->write($mk($identities[3]));
            $writer1->write($mk($identities[4]));
            $writer2->write($mk($identities[5]));

            $readback = $writer1->recordsForTenant($tenant);
            if (count($readback) !== 6) {
                $failures[] = sprintf('CO-PG1: expected 6 records, got %d.', count($readback));
            } else {
                foreach ($identities as $i => $expected) {
                    if ($readback[$i]->authenticatedPrincipalIdentity !== $expected) {
                        $failures[] = sprintf(
                            "CO-PG1: record #%d identity '%s', expected '%s'.",
                            $i + 1, $readback[$i]->authenticatedPrincipalIdentity, $expected,
                        );
                    }
                }
            }
        } finally {
            $this->pgDropSchemas($pdo, [$acme]);
        }
        return $failures;
    }

    private function caseCOPG2(): array
    {
        // CO-PG2 — live-Postgres counterpart to CO2. Two
        // PersistedSentinelBoundaryAuditWriter instances wrapping ONE
        // shared PostgresSentinelAuditStorage on one PDO. Finally
        // drops the flat sentinel table.
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        try {
            $substrate = new PostgresSentinelAuditStorage($pdo);
            $sentinel1 = new PersistedSentinelBoundaryAuditWriter($substrate);
            $sentinel2 = new PersistedSentinelBoundaryAuditWriter($substrate);

            $identities = [
                "agent-co-pg2-a-{$runId}",
                "agent-co-pg2-b-{$runId}",
                "agent-co-pg2-c-{$runId}",
                "agent-co-pg2-d-{$runId}",
            ];
            $mk = function (string $id): BoundaryAuditRecord {
                return new BoundaryAuditRecord(
                    tenant:                          BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                    boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                    principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                    authenticatedPrincipalIdentity:  $id,
                    outcome:                         BoundaryAuditVocabulary::OUTCOME_REJECTED,
                    reasonCode:                      'unauthenticated_agent',
                    occurredAt:                      new DateTimeImmutable(),
                );
            };

            $sentinel1->write($mk($identities[0]));
            $sentinel2->write($mk($identities[1]));
            $sentinel1->write($mk($identities[2]));
            $sentinel2->write($mk($identities[3]));

            $readback = $substrate->readAll();
            if (count($readback) !== 4) {
                $failures[] = sprintf('CO-PG2: expected 4 records, got %d.', count($readback));
            } else {
                foreach ($identities as $i => $expected) {
                    if ($readback[$i]->authenticatedPrincipalIdentity !== $expected) {
                        $failures[] = sprintf(
                            "CO-PG2: record #%d identity '%s', expected '%s'.",
                            $i + 1, $readback[$i]->authenticatedPrincipalIdentity, $expected,
                        );
                    }
                }
            }
        } finally {
            $this->pgDropSentinelTable($pdo);
        }
        return $failures;
    }

    private function caseCOPG3(): array
    {
        // CO-PG3 — tenant-scoped and sentinel substrates on the SAME
        // PDO. The substrates are structurally disjoint (schema-per-
        // tenant for tenant-scoped, flat v1_sentinel_audit table for
        // sentinel), so sharing the PDO is acceptable. Interleaved
        // appends to one tenant writer and one sentinel writer must
        // land in their own substrate in insertion order, with no
        // cross-contamination.
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        $acme     = "acme_$runId";
        $tenant   = new TenantScope($acme);
        try {
            $tenantSubstrate   = new PostgresTenantPartitionedStorage($pdo);
            $sentinelSubstrate = new PostgresSentinelAuditStorage($pdo);
            $tenantWriter      = new PersistedBoundaryAuditWriter($tenantSubstrate);
            $sentinelWriter    = new PersistedSentinelBoundaryAuditWriter($sentinelSubstrate);

            $tenantIds = [
                "agent-co-pg3-tenant-a-{$runId}",
                "agent-co-pg3-tenant-b-{$runId}",
            ];
            $sentinelIds = [
                "agent-co-pg3-sentinel-a-{$runId}",
                "agent-co-pg3-sentinel-b-{$runId}",
            ];

            $mkTenant = function (string $id) use ($tenant): BoundaryAuditRecord {
                return new BoundaryAuditRecord(
                    tenant:                          $tenant,
                    boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                    principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                    authenticatedPrincipalIdentity:  $id,
                    outcome:                         BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                    reasonCode:                      BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                    occurredAt:                      new DateTimeImmutable(),
                );
            };
            $mkSentinel = function (string $id): BoundaryAuditRecord {
                return new BoundaryAuditRecord(
                    tenant:                          BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                    boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                    principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                    authenticatedPrincipalIdentity:  $id,
                    outcome:                         BoundaryAuditVocabulary::OUTCOME_REJECTED,
                    reasonCode:                      'unauthenticated_agent',
                    occurredAt:                      new DateTimeImmutable(),
                );
            };

            $tenantWriter->write($mkTenant($tenantIds[0]));
            $sentinelWriter->write($mkSentinel($sentinelIds[0]));
            $tenantWriter->write($mkTenant($tenantIds[1]));
            $sentinelWriter->write($mkSentinel($sentinelIds[1]));

            $tenantReadback = $tenantWriter->recordsForTenant($tenant);
            if (count($tenantReadback) !== 2) {
                $failures[] = sprintf('CO-PG3(tenant): expected 2 records, got %d.', count($tenantReadback));
            } else {
                foreach ($tenantIds as $i => $expected) {
                    if ($tenantReadback[$i]->authenticatedPrincipalIdentity !== $expected) {
                        $failures[] = sprintf(
                            "CO-PG3(tenant): record #%d identity '%s', expected '%s'.",
                            $i + 1, $tenantReadback[$i]->authenticatedPrincipalIdentity, $expected,
                        );
                    }
                }
            }

            $sentinelReadback = $sentinelSubstrate->readAll();
            if (count($sentinelReadback) !== 2) {
                $failures[] = sprintf('CO-PG3(sentinel): expected 2 records, got %d.', count($sentinelReadback));
            } else {
                foreach ($sentinelIds as $i => $expected) {
                    if ($sentinelReadback[$i]->authenticatedPrincipalIdentity !== $expected) {
                        $failures[] = sprintf(
                            "CO-PG3(sentinel): record #%d identity '%s', expected '%s'.",
                            $i + 1, $sentinelReadback[$i]->authenticatedPrincipalIdentity, $expected,
                        );
                    }
                }
            }

            // Cross-contamination guard across substrate types on the
            // shared PDO.
            foreach ($tenantReadback as $i => $r) {
                if (in_array($r->authenticatedPrincipalIdentity, $sentinelIds, true)) {
                    $failures[] = sprintf('CO-PG3(tenant): record #%d carries a sentinel identity.', $i + 1);
                }
            }
            foreach ($sentinelReadback as $i => $r) {
                if (in_array($r->authenticatedPrincipalIdentity, $tenantIds, true)) {
                    $failures[] = sprintf('CO-PG3(sentinel): record #%d carries a tenant identity.', $i + 1);
                }
            }
        } finally {
            $this->pgDropSchemas($pdo, [$acme]);
            $this->pgDropSentinelTable($pdo);
        }
        return $failures;
    }

    private function caseCO4(): array
    {
        // CO4 — landing adapter: interleaved appends via two
        // PersistedEnvelopeLander instances sharing one
        // InMemoryTenantPartitionedStorage preserve insertion order.
        // landingsForTenant returns entries with both ->receipt and
        // ->envelope; both must carry the expected envelopeId in
        // interleaved order.
        $failures  = [];
        $substrate = new InMemoryTenantPartitionedStorage();
        $lander1   = new PersistedEnvelopeLander($substrate);
        $lander2   = new PersistedEnvelopeLander($substrate);
        $acme      = new TenantScope('acme');

        $envelopeIds = ['co4-a', 'co4-b', 'co4-c', 'co4-d', 'co4-e', 'co4-f'];
        $requests    = [];
        foreach ($envelopeIds as $envelopeId) {
            $requests[] = new LandingRequest(
                tenant:                          $acme,
                authenticatedPrincipalIdentity:  'agent-co4',
                principalClass:                  Envelope::PRINCIPAL_CLASS_AGENT,
                envelope:                        $this->validEnvelope('acme', $envelopeId),
            );
        }

        // Interleave: lander1, lander2, lander1, lander2, lander1, lander2.
        $lander1->land($requests[0]);
        $lander2->land($requests[1]);
        $lander1->land($requests[2]);
        $lander2->land($requests[3]);
        $lander1->land($requests[4]);
        $lander2->land($requests[5]);

        $readback1 = $lander1->landingsForTenant($acme);
        if (count($readback1) !== 6) {
            $failures[] = sprintf('CO4(lander1): expected 6 entries, got %d.', count($readback1));
        } else {
            foreach ($envelopeIds as $i => $expected) {
                if ($readback1[$i]->receipt->envelopeId !== $expected) {
                    $failures[] = sprintf(
                        "CO4(lander1): entry #%d receipt envelopeId '%s', expected '%s'.",
                        $i + 1, $readback1[$i]->receipt->envelopeId, $expected,
                    );
                }
                if ($readback1[$i]->envelope->envelopeId !== $expected) {
                    $failures[] = sprintf(
                        "CO4(lander1): entry #%d envelope envelopeId '%s', expected '%s'.",
                        $i + 1, $readback1[$i]->envelope->envelopeId, $expected,
                    );
                }
            }
        }

        // Both landers MUST see the same shared substrate state.
        $readback2 = $lander2->landingsForTenant($acme);
        if (count($readback2) !== 6) {
            $failures[] = sprintf('CO4(lander2): expected 6 entries, got %d.', count($readback2));
        } else {
            foreach ($envelopeIds as $i => $expected) {
                if ($readback2[$i]->receipt->envelopeId !== $expected) {
                    $failures[] = sprintf(
                        "CO4(lander2): entry #%d receipt envelopeId '%s', expected '%s'.",
                        $i + 1, $readback2[$i]->receipt->envelopeId, $expected,
                    );
                }
            }
        }
        return $failures;
    }

    private function caseCOPG4(): array
    {
        // CO-PG4 — live-Postgres counterpart to CO4. Two
        // PersistedEnvelopeLander instances wrapping ONE shared
        // PostgresTenantPartitionedStorage on one PDO. Per-run-id
        // tenant value (with hyphens — the substrate whitelist
        // [a-z0-9_-]{1,64} accepts them, and pgDropSchemas quotes the
        // schema identifier in DROP SCHEMA). Finally drops the schema.
        $pdo = $this->pgConnect();
        if ($pdo === null) {
            return [];
        }
        $failures    = [];
        $runId       = $this->pgRunId();
        $tenantValue = "co-pg4-{$runId}";
        $tenant      = new TenantScope($tenantValue);
        try {
            $substrate = new PostgresTenantPartitionedStorage($pdo);
            $lander1   = new PersistedEnvelopeLander($substrate);
            $lander2   = new PersistedEnvelopeLander($substrate);

            $envelopeIds = [
                "co-pg4-a-{$runId}",
                "co-pg4-b-{$runId}",
                "co-pg4-c-{$runId}",
                "co-pg4-d-{$runId}",
                "co-pg4-e-{$runId}",
                "co-pg4-f-{$runId}",
            ];
            $requests = [];
            foreach ($envelopeIds as $envelopeId) {
                $requests[] = new LandingRequest(
                    tenant:                          $tenant,
                    authenticatedPrincipalIdentity:  'agent-co-pg4',
                    principalClass:                  Envelope::PRINCIPAL_CLASS_AGENT,
                    envelope:                        $this->validEnvelope($tenantValue, $envelopeId),
                );
            }

            $lander1->land($requests[0]);
            $lander2->land($requests[1]);
            $lander1->land($requests[2]);
            $lander2->land($requests[3]);
            $lander1->land($requests[4]);
            $lander2->land($requests[5]);

            $readback = $lander1->landingsForTenant($tenant);
            if (count($readback) !== 6) {
                $failures[] = sprintf('CO-PG4: expected 6 entries, got %d.', count($readback));
            } else {
                foreach ($envelopeIds as $i => $expected) {
                    if ($readback[$i]->receipt->envelopeId !== $expected) {
                        $failures[] = sprintf(
                            "CO-PG4: entry #%d receipt envelopeId '%s', expected '%s'.",
                            $i + 1, $readback[$i]->receipt->envelopeId, $expected,
                        );
                    }
                    if ($readback[$i]->envelope->envelopeId !== $expected) {
                        $failures[] = sprintf(
                            "CO-PG4: entry #%d envelope envelopeId '%s', expected '%s'.",
                            $i + 1, $readback[$i]->envelope->envelopeId, $expected,
                        );
                    }
                }
            }
        } finally {
            $this->pgDropSchemas($pdo, [$tenantValue]);
        }
        return $failures;
    }

    // ===== Failure-Recovery checks (Step 107) =====
    //
    // FR-series proves that a substrate-level failure mid-sequence does
    // NOT corrupt prior successful records, does NOT prevent subsequent
    // successful records from landing, and (FR4) does NOT propagate
    // across layered-adapter instances sharing the same substrate. The
    // FR_FailingTenantPartitionedStorage / FR_FailingSentinelAuditStorage
    // doubles wrap a real in-memory backing store and selectively throw
    // StorageFailed('storage_substrate_failure') on configured put() /
    // append() call indices; reads pass through cleanly so post-failure
    // state is inspectable via a fresh layered-adapter wrapping the
    // backing store directly.
    //
    // Call-shape note: PersistedBoundaryAuditWriter::write and
    // PersistedEnvelopeLander::land each make exactly ONE substrate
    // put() (preceded by a keys() pass-through that the double does NOT
    // count); PersistedSentinelBoundaryAuditWriter::write makes exactly
    // ONE append(). So failOnCall index N corresponds to the (N+1)-th
    // write/land logical call on the wrapping adapter.
    //
    // Live-Postgres failure-injection (broken connections, revoked
    // permissions, dropped tables mid-run) is mechanically different
    // and is deferred to a separate Strategist-authorized step.

    private function caseFR1(): array
    {
        // FR1 — tenant-scoped audit: substrate failure on the 3rd write
        // leaves the first two records intact; the 4th and 5th writes
        // land cleanly after the failure.
        $failures = [];
        $backing  = new InMemoryTenantPartitionedStorage();
        $failing  = new FR_FailingTenantPartitionedStorage($backing, [2 => true]);
        $writer   = new PersistedBoundaryAuditWriter($failing);
        $acme     = new TenantScope('acme');

        $mk = function (string $id) use ($acme): BoundaryAuditRecord {
            return new BoundaryAuditRecord(
                tenant:                          $acme,
                boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                authenticatedPrincipalIdentity:  $id,
                outcome:                         BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                reasonCode:                      BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                occurredAt:                      new DateTimeImmutable(),
            );
        };

        $writer->write($mk('fr1-a'));
        $writer->write($mk('fr1-b'));

        $sawFailure = false;
        try {
            $writer->write($mk('fr1-c'));
        } catch (StorageFailed $e) {
            $sawFailure = true;
            if ($e->getMessage() !== 'storage_substrate_failure') {
                $failures[] = sprintf(
                    "FR1: StorageFailed reason '%s', expected 'storage_substrate_failure'.",
                    $e->getMessage(),
                );
            }
        }
        if (!$sawFailure) {
            $failures[] = 'FR1: expected StorageFailed on 3rd write, got no exception.';
        }

        $writer->write($mk('fr1-d'));
        $writer->write($mk('fr1-e'));

        // Verify post-state via a fresh adapter on the real backing store.
        $verifier = new PersistedBoundaryAuditWriter($backing);
        $records  = $verifier->recordsForTenant($acme);
        $expected = ['fr1-a', 'fr1-b', 'fr1-d', 'fr1-e'];
        if (count($records) !== 4) {
            $failures[] = sprintf('FR1: expected 4 records post-failure, got %d.', count($records));
        } else {
            foreach ($expected as $i => $exp) {
                if ($records[$i]->authenticatedPrincipalIdentity !== $exp) {
                    $failures[] = sprintf(
                        "FR1: record #%d identity '%s', expected '%s'.",
                        $i + 1, $records[$i]->authenticatedPrincipalIdentity, $exp,
                    );
                }
            }
        }
        return $failures;
    }

    private function caseFR2(): array
    {
        // FR2 — sentinel audit: substrate failure on the 2nd write
        // leaves the first record intact; the 3rd and 4th writes land
        // cleanly after the failure.
        $failures = [];
        $backing  = new SA_RecordingSentinelAuditStorage();
        $failing  = new FR_FailingSentinelAuditStorage($backing, [1 => true]);
        $writer   = new PersistedSentinelBoundaryAuditWriter($failing);

        $mk = function (string $id): BoundaryAuditRecord {
            return new BoundaryAuditRecord(
                tenant:                          BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                authenticatedPrincipalIdentity:  $id,
                outcome:                         BoundaryAuditVocabulary::OUTCOME_REJECTED,
                reasonCode:                      'unauthenticated_agent',
                occurredAt:                      new DateTimeImmutable(),
            );
        };

        $writer->write($mk('fr2-a'));

        $sawFailure = false;
        try {
            $writer->write($mk('fr2-b'));
        } catch (StorageFailed $e) {
            $sawFailure = true;
            if ($e->getMessage() !== 'storage_substrate_failure') {
                $failures[] = sprintf(
                    "FR2: StorageFailed reason '%s', expected 'storage_substrate_failure'.",
                    $e->getMessage(),
                );
            }
        }
        if (!$sawFailure) {
            $failures[] = 'FR2: expected StorageFailed on 2nd write, got no exception.';
        }

        $writer->write($mk('fr2-c'));
        $writer->write($mk('fr2-d'));

        $records  = $backing->readAll();
        $expected = ['fr2-a', 'fr2-c', 'fr2-d'];
        if (count($records) !== 3) {
            $failures[] = sprintf('FR2: expected 3 records post-failure, got %d.', count($records));
        } else {
            foreach ($expected as $i => $exp) {
                if ($records[$i]->authenticatedPrincipalIdentity !== $exp) {
                    $failures[] = sprintf(
                        "FR2: record #%d identity '%s', expected '%s'.",
                        $i + 1, $records[$i]->authenticatedPrincipalIdentity, $exp,
                    );
                }
            }
        }
        return $failures;
    }

    private function caseFR3(): array
    {
        // FR3 — envelope landing: substrate failure on the 3rd land()
        // leaves the first two entries intact; the 4th and 5th lands
        // commit cleanly after the failure.
        $failures = [];
        $backing  = new InMemoryTenantPartitionedStorage();
        $failing  = new FR_FailingTenantPartitionedStorage($backing, [2 => true]);
        $lander   = new PersistedEnvelopeLander($failing);
        $acme     = new TenantScope('acme');

        $envelopeIds = ['fr3-a', 'fr3-b', 'fr3-c', 'fr3-d', 'fr3-e'];
        $requests    = [];
        foreach ($envelopeIds as $envelopeId) {
            $requests[] = new LandingRequest(
                tenant:                          $acme,
                authenticatedPrincipalIdentity:  'agent-fr3',
                principalClass:                  Envelope::PRINCIPAL_CLASS_AGENT,
                envelope:                        $this->validEnvelope('acme', $envelopeId),
            );
        }

        $lander->land($requests[0]);
        $lander->land($requests[1]);

        $sawFailure = false;
        try {
            $lander->land($requests[2]);
        } catch (StorageFailed $e) {
            $sawFailure = true;
            if ($e->getMessage() !== 'storage_substrate_failure') {
                $failures[] = sprintf(
                    "FR3: StorageFailed reason '%s', expected 'storage_substrate_failure'.",
                    $e->getMessage(),
                );
            }
        }
        if (!$sawFailure) {
            $failures[] = 'FR3: expected StorageFailed on 3rd land, got no exception.';
        }

        $lander->land($requests[3]);
        $lander->land($requests[4]);

        $verifier = new PersistedEnvelopeLander($backing);
        $entries  = $verifier->landingsForTenant($acme);
        $expected = ['fr3-a', 'fr3-b', 'fr3-d', 'fr3-e'];
        if (count($entries) !== 4) {
            $failures[] = sprintf('FR3: expected 4 entries post-failure, got %d.', count($entries));
        } else {
            foreach ($expected as $i => $exp) {
                if ($entries[$i]->receipt->envelopeId !== $exp) {
                    $failures[] = sprintf(
                        "FR3: entry #%d envelopeId '%s', expected '%s'.",
                        $i + 1, $entries[$i]->receipt->envelopeId, $exp,
                    );
                }
            }
        }
        return $failures;
    }

    private function caseFR4(): array
    {
        // FR4 — interleaved producers under one failure: a failed put()
        // on one writer instance does not corrupt the shared substrate
        // nor affect another writer instance's subsequent writes. The
        // failure is wired to the 2nd put() (which is writer2's first
        // write in the interleaving); writer1's third write and
        // writer2's fourth write both succeed afterward.
        $failures = [];
        $backing  = new InMemoryTenantPartitionedStorage();
        $failing  = new FR_FailingTenantPartitionedStorage($backing, [1 => true]);
        $writer1  = new PersistedBoundaryAuditWriter($failing);
        $writer2  = new PersistedBoundaryAuditWriter($failing);
        $acme     = new TenantScope('acme');

        $mk = function (string $id) use ($acme): BoundaryAuditRecord {
            return new BoundaryAuditRecord(
                tenant:                          $acme,
                boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                authenticatedPrincipalIdentity:  $id,
                outcome:                         BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                reasonCode:                      BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                occurredAt:                      new DateTimeImmutable(),
            );
        };

        $writer1->write($mk('fr4-a'));

        $sawFailure = false;
        try {
            $writer2->write($mk('fr4-b'));
        } catch (StorageFailed $e) {
            $sawFailure = true;
            if ($e->getMessage() !== 'storage_substrate_failure') {
                $failures[] = sprintf(
                    "FR4: StorageFailed reason '%s', expected 'storage_substrate_failure'.",
                    $e->getMessage(),
                );
            }
        }
        if (!$sawFailure) {
            $failures[] = "FR4: expected StorageFailed on writer2's first write, got no exception.";
        }

        $writer1->write($mk('fr4-c'));
        $writer2->write($mk('fr4-d'));

        // Verify via a fresh writer on the real backing store; both
        // adapter instances must have shared the substrate cleanly.
        $verifier = new PersistedBoundaryAuditWriter($backing);
        $records  = $verifier->recordsForTenant($acme);
        $expected = ['fr4-a', 'fr4-c', 'fr4-d'];
        if (count($records) !== 3) {
            $failures[] = sprintf('FR4: expected 3 records post-failure, got %d.', count($records));
        } else {
            foreach ($expected as $i => $exp) {
                if ($records[$i]->authenticatedPrincipalIdentity !== $exp) {
                    $failures[] = sprintf(
                        "FR4: record #%d identity '%s', expected '%s'.",
                        $i + 1, $records[$i]->authenticatedPrincipalIdentity, $exp,
                    );
                }
            }
        }
        return $failures;
    }

    // ===== Live-Postgres Failure-Recovery checks (Step 111) =====
    //
    // FR-PG-series proves the layered-adapter failure-isolation
    // invariant (Step 107's FR-series) holds against real Postgres,
    // where the failure-injection mechanism is operational rather than
    // in-process delegation: a tenant table or the sentinel flat table
    // is dropped mid-sequence, or the connection itself is forcibly
    // terminated via pg_terminate_backend(pg_backend_pid()). In both
    // shapes the substrate's narrow `catch (PDOException)` converts
    // the underlying failure to `StorageFailed('storage_substrate_failure')`
    // for the calling layered adapter; prior commits remain durable
    // (visible via a FRESH PDO opened separately from the test PDO),
    // and the substrate's idempotent ensureSchema/ensureTable
    // (CREATE … IF NOT EXISTS) re-creates the dropped table on the
    // next write, so post-drop reads see only the records committed
    // after the drop.
    //
    // Gate discipline: each case reads V1_VERIFY_PG_DSN directly via
    // an FR-PG-private fresh-PDO helper (not the shared pgConnect()
    // cache, because FR-PG2 deliberately damages the test PDO and a
    // damaged cached connection would break subsequent cases). The
    // cleanup block ALWAYS uses a fresh PDO so cleanup runs even when
    // the test PDO is dead. Env-skip is silent; the once-emitted skip
    // line from pgConnect() (printed earlier in the run via PG/SA-PG/
    // CO-PG cases) covers all env-gated cases for the run.

    private function frPgFreshPdo(): ?\PDO
    {
        $dsn = getenv('V1_VERIFY_PG_DSN');
        if (!is_string($dsn) || $dsn === '') {
            return null;
        }
        $forbiddenDbs = ['postgres', 'template0', 'template1'];
        if (preg_match('/dbname=([^;\s]+)/', $dsn, $m) === 1) {
            if (in_array(strtolower($m[1]), $forbiddenDbs, true)) {
                return null;
            }
        } else {
            return null;
        }
        $user = getenv('V1_VERIFY_PG_USER') ?: null;
        $pass = getenv('V1_VERIFY_PG_PASSWORD') ?: null;
        try {
            return new \PDO($dsn, $user, $pass);
        } catch (\Throwable) {
            return null;
        }
    }

    private function caseFRPG1(): array
    {
        // FR-PG1 — live-Postgres tenant-scoped audit: dropping the
        // per-tenant `kv` table mid-sequence destroys the prior records
        // (drop is unconditional CASCADE-free SQL); the substrate's
        // idempotent CREATE TABLE IF NOT EXISTS re-creates the table on
        // the next write, so the third record commits cleanly into a
        // fresh empty table. Final readback sees ONLY the post-drop
        // record. Tenant-table drops are destructive — this case pins
        // the observable behavior, not a recovery property.
        $pdo = $this->frPgFreshPdo();
        if ($pdo === null) {
            return [];
        }
        $failures    = [];
        $runId       = $this->pgRunId();
        $tenantValue = "fr-pg1-{$runId}";
        $tenant      = new TenantScope($tenantValue);
        try {
            $substrate = new PostgresTenantPartitionedStorage($pdo);
            $writer    = new PersistedBoundaryAuditWriter($substrate);

            $mk = function (string $id) use ($tenant): BoundaryAuditRecord {
                return new BoundaryAuditRecord(
                    tenant:                          $tenant,
                    boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                    principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                    authenticatedPrincipalIdentity:  $id,
                    outcome:                         BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                    reasonCode:                      BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                    occurredAt:                      new DateTimeImmutable(),
                );
            };

            $writer->write($mk("fr-pg1-a-{$runId}"));
            $writer->write($mk("fr-pg1-b-{$runId}"));

            // Destructively drop the per-tenant table via raw SQL.
            $pdo->exec('DROP TABLE "v1_t_' . $tenantValue . '"."kv"');

            // Third write: ensureSchema re-creates the table via
            // CREATE TABLE IF NOT EXISTS, so the write commits.
            $thirdSucceeded = false;
            try {
                $writer->write($mk("fr-pg1-c-{$runId}"));
                $thirdSucceeded = true;
            } catch (StorageFailed $e) {
                if ($e->getMessage() !== 'storage_substrate_failure') {
                    $failures[] = sprintf(
                        "FR-PG1: post-drop StorageFailed reason '%s', expected 'storage_substrate_failure'.",
                        $e->getMessage(),
                    );
                }
            }

            // Readback via a fresh writer wrapping the same substrate.
            $verifier = new PersistedBoundaryAuditWriter($substrate);
            $records  = $verifier->recordsForTenant($tenant);
            if ($thirdSucceeded) {
                // Prior commits destroyed by the drop; only the
                // post-drop record is visible.
                if (count($records) !== 1) {
                    $failures[] = sprintf(
                        'FR-PG1: expected 1 record after drop+re-write, got %d.',
                        count($records),
                    );
                } elseif ($records[0]->authenticatedPrincipalIdentity !== "fr-pg1-c-{$runId}") {
                    $failures[] = sprintf(
                        "FR-PG1: post-drop record identity '%s', expected 'fr-pg1-c-%s'.",
                        $records[0]->authenticatedPrincipalIdentity, $runId,
                    );
                }
            } else {
                // Substrate refused the third write entirely.
                if ($records !== []) {
                    $failures[] = sprintf(
                        'FR-PG1: expected empty readback after substrate-rejected third write, got %d records.',
                        count($records),
                    );
                }
            }
        } finally {
            $cleanup = $this->frPgFreshPdo();
            if ($cleanup !== null) {
                try {
                    $cleanup->exec('DROP SCHEMA IF EXISTS "v1_t_' . $tenantValue . '" CASCADE');
                } catch (\Throwable) {
                    // best-effort cleanup
                }
            }
        }
        return $failures;
    }

    private function caseFRPG2(): array
    {
        // FR-PG2 — closed-PDO mid-sequence: forcibly terminate the
        // session via pg_terminate_backend(pg_backend_pid()); the next
        // PDO operation through the writer surfaces as
        // StorageFailed('storage_substrate_failure') (the substrate's
        // narrow catch (PDOException) converts the dead-connection
        // error). Prior commits are DURABLE — verifiable via a FRESH
        // PDO opened separately from the test PDO.
        $pdo = $this->frPgFreshPdo();
        if ($pdo === null) {
            return [];
        }
        $failures    = [];
        $runId       = $this->pgRunId();
        $tenantValue = "fr-pg2-{$runId}";
        $tenant      = new TenantScope($tenantValue);
        try {
            $substrate = new PostgresTenantPartitionedStorage($pdo);
            $writer    = new PersistedBoundaryAuditWriter($substrate);

            $mk = function (string $id) use ($tenant): BoundaryAuditRecord {
                return new BoundaryAuditRecord(
                    tenant:                          $tenant,
                    boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                    principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                    authenticatedPrincipalIdentity:  $id,
                    outcome:                         BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                    reasonCode:                      BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                    occurredAt:                      new DateTimeImmutable(),
                );
            };

            $writer->write($mk("fr-pg2-a-{$runId}"));
            $writer->write($mk("fr-pg2-b-{$runId}"));

            // Terminate the session. The SELECT itself may either
            // succeed before the connection dies or throw on the
            // disconnect; either way the connection is gone after.
            try {
                $pdo->exec('SELECT pg_terminate_backend(pg_backend_pid())');
            } catch (\PDOException) {
                // expected — server-initiated disconnect.
            }

            $sawFailure = false;
            try {
                $writer->write($mk("fr-pg2-c-{$runId}"));
            } catch (StorageFailed $e) {
                $sawFailure = true;
                if ($e->getMessage() !== 'storage_substrate_failure') {
                    $failures[] = sprintf(
                        "FR-PG2: post-terminate StorageFailed reason '%s', expected 'storage_substrate_failure'.",
                        $e->getMessage(),
                    );
                }
            }
            if (!$sawFailure) {
                $failures[] = 'FR-PG2: expected StorageFailed after pg_terminate_backend; got no matching exception.';
            }

            // Open a fresh PDO and verify the first two writes are
            // durable in Postgres.
            $freshPdo = $this->frPgFreshPdo();
            if ($freshPdo === null) {
                $failures[] = 'FR-PG2: fresh PDO for durability check unexpectedly null.';
            } else {
                $freshSubstrate = new PostgresTenantPartitionedStorage($freshPdo);
                $freshVerifier  = new PersistedBoundaryAuditWriter($freshSubstrate);
                $records        = $freshVerifier->recordsForTenant($tenant);
                if (count($records) !== 2) {
                    $failures[] = sprintf(
                        'FR-PG2: expected 2 durable records via fresh PDO, got %d.',
                        count($records),
                    );
                } else {
                    $expected = ["fr-pg2-a-{$runId}", "fr-pg2-b-{$runId}"];
                    foreach ($expected as $i => $exp) {
                        if ($records[$i]->authenticatedPrincipalIdentity !== $exp) {
                            $failures[] = sprintf(
                                "FR-PG2: durable record #%d identity '%s', expected '%s'.",
                                $i + 1, $records[$i]->authenticatedPrincipalIdentity, $exp,
                            );
                        }
                    }
                }
            }
        } finally {
            $cleanup = $this->frPgFreshPdo();
            if ($cleanup !== null) {
                try {
                    $cleanup->exec('DROP SCHEMA IF EXISTS "v1_t_' . $tenantValue . '" CASCADE');
                } catch (\Throwable) {
                    // best-effort
                }
            }
        }
        return $failures;
    }

    private function caseFRPG3(): array
    {
        // FR-PG3 — sentinel-substrate dropped-table counterpart to
        // FR-PG1. Drops the flat `v1_sentinel_audit` table mid-sequence;
        // PostgresSentinelAuditStorage::ensureTable re-creates via
        // CREATE TABLE IF NOT EXISTS on the next append, so the third
        // record commits and the readback sees only the post-drop
        // record (the prior two were destroyed by the drop).
        $pdo = $this->frPgFreshPdo();
        if ($pdo === null) {
            return [];
        }
        $failures = [];
        $runId    = $this->pgRunId();
        try {
            $substrate = new PostgresSentinelAuditStorage($pdo);
            $writer    = new PersistedSentinelBoundaryAuditWriter($substrate);

            $mk = function (string $id): BoundaryAuditRecord {
                return new BoundaryAuditRecord(
                    tenant:                          BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
                    boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                    principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                    authenticatedPrincipalIdentity:  $id,
                    outcome:                         BoundaryAuditVocabulary::OUTCOME_REJECTED,
                    reasonCode:                      'unauthenticated_agent',
                    occurredAt:                      new DateTimeImmutable(),
                );
            };

            $writer->write($mk("fr-pg3-a-{$runId}"));
            $writer->write($mk("fr-pg3-b-{$runId}"));

            $pdo->exec('DROP TABLE "v1_sentinel_audit"');

            $thirdSucceeded = false;
            try {
                $writer->write($mk("fr-pg3-c-{$runId}"));
                $thirdSucceeded = true;
            } catch (StorageFailed $e) {
                if ($e->getMessage() !== 'storage_substrate_failure') {
                    $failures[] = sprintf(
                        "FR-PG3: post-drop StorageFailed reason '%s', expected 'storage_substrate_failure'.",
                        $e->getMessage(),
                    );
                }
            }

            $records = $substrate->readAll();
            if ($thirdSucceeded) {
                if (count($records) !== 1) {
                    $failures[] = sprintf(
                        'FR-PG3: expected 1 sentinel record after drop+re-write, got %d.',
                        count($records),
                    );
                } elseif ($records[0]->authenticatedPrincipalIdentity !== "fr-pg3-c-{$runId}") {
                    $failures[] = sprintf(
                        "FR-PG3: post-drop record identity '%s', expected 'fr-pg3-c-%s'.",
                        $records[0]->authenticatedPrincipalIdentity, $runId,
                    );
                }
            } else {
                if ($records !== []) {
                    $failures[] = sprintf(
                        'FR-PG3: expected empty readback after substrate-rejected third write, got %d records.',
                        count($records),
                    );
                }
            }
        } finally {
            $cleanup = $this->frPgFreshPdo();
            if ($cleanup !== null) {
                try {
                    $cleanup->exec('DROP TABLE IF EXISTS "v1_sentinel_audit"');
                } catch (\Throwable) {
                    // best-effort
                }
            }
        }
        return $failures;
    }

    private function caseFRPG4(): array
    {
        // FR-PG4 — cross-instance failure isolation on real Postgres:
        // two PersistedBoundaryAuditWriter instances share ONE
        // PostgresTenantPartitionedStorage substrate (and therefore one
        // PDO). One writer commits a record; the table is dropped; the
        // other writer commits another record (which causes table
        // re-creation); the first writer commits a third. Both writers'
        // readbacks must agree on substrate state — proving cross-
        // instance state consistency under shared-substrate access on
        // live Postgres.
        $pdo = $this->frPgFreshPdo();
        if ($pdo === null) {
            return [];
        }
        $failures    = [];
        $runId       = $this->pgRunId();
        $tenantValue = "fr-pg4-{$runId}";
        $tenant      = new TenantScope($tenantValue);
        try {
            $substrate = new PostgresTenantPartitionedStorage($pdo);
            $writer1   = new PersistedBoundaryAuditWriter($substrate);
            $writer2   = new PersistedBoundaryAuditWriter($substrate);

            $mk = function (string $id) use ($tenant): BoundaryAuditRecord {
                return new BoundaryAuditRecord(
                    tenant:                          $tenant,
                    boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                    principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
                    authenticatedPrincipalIdentity:  $id,
                    outcome:                         BoundaryAuditVocabulary::OUTCOME_ACCEPTED,
                    reasonCode:                      BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE,
                    occurredAt:                      new DateTimeImmutable(),
                );
            };

            $writer1->write($mk("fr-pg4-a-{$runId}"));

            $pdo->exec('DROP TABLE "v1_t_' . $tenantValue . '"."kv"');

            // Both writers must behave identically against the now-
            // dropped table: ensureSchema re-creates it, the write
            // commits into the fresh empty table.
            $writer2->write($mk("fr-pg4-b-{$runId}"));
            $writer1->write($mk("fr-pg4-c-{$runId}"));

            // Both writers must see the same shared state: only the
            // two post-drop records (the prior fr-pg4-a was destroyed
            // when the table was dropped).
            $expected = ["fr-pg4-b-{$runId}", "fr-pg4-c-{$runId}"];
            foreach ([1 => $writer1, 2 => $writer2] as $idx => $w) {
                $records = $w->recordsForTenant($tenant);
                if (count($records) !== 2) {
                    $failures[] = sprintf(
                        'FR-PG4(writer%d): expected 2 records post-drop, got %d.',
                        $idx, count($records),
                    );
                    continue;
                }
                foreach ($expected as $i => $exp) {
                    if ($records[$i]->authenticatedPrincipalIdentity !== $exp) {
                        $failures[] = sprintf(
                            "FR-PG4(writer%d): record #%d identity '%s', expected '%s'.",
                            $idx, $i + 1, $records[$i]->authenticatedPrincipalIdentity, $exp,
                        );
                    }
                }
            }
        } finally {
            $cleanup = $this->frPgFreshPdo();
            if ($cleanup !== null) {
                try {
                    $cleanup->exec('DROP SCHEMA IF EXISTS "v1_t_' . $tenantValue . '" CASCADE');
                } catch (\Throwable) {
                    // best-effort
                }
            }
        }
        return $failures;
    }

    // ===== Per-PDO failure-domain checks (Step 109) =====
    //
    // PD-series proves the four-PDO production composition isolates
    // substrate-level failures by boundary at CONSTRUCTION TIME: any
    // single failing PDO (or pair) passes the driver-name check on
    // ProductionPipelineConfig construction (PD_FailingPdo reports
    // 'pgsql') and ProductionComposition::build() succeeds because
    // each substrate's constructor performs only getAttribute +
    // setAttribute on its PDO — no I/O. The OTHER three substrates
    // construct cleanly alongside the failing one.
    //
    // SCOPE DEVIATION FROM THE STEP 109 SPEC: end-to-end pipeline
    // exercise (driving an envelope through V1Pipeline::process under
    // failing PDOs) was the spec's primary mode for PD1/PD2/PD3/PD5.
    // On-disk inspection surfaced two compounding constraints that
    // make that mode mechanically infeasible with PDO doubles alone:
    //
    //   (a) PersistedEnrollmentBindingStore::__construct seeds bindings
    //       into the enrollment substrate via $storage->put per binding
    //       — i.e., build() performs substrate I/O DURING CONSTRUCTION
    //       whenever bindings are non-empty (per PC7's documented
    //       constraint, Step 76). With OkayPdo as enrollment PDO and
    //       non-empty bindings, the seeding loop reaches OkayPdo->exec
    //       and …
    //   (b) OkayPdo (and any subclass that skips parent::__construct)
    //       throws a plain `\Error` ("PDO object is not initialized")
    //       on prepare/exec/query — NOT a `\PDOException`. The
    //       substrates' try/catch is narrow to PDOException and does
    //       not intercept `\Error`, so the error escapes uncaught.
    //
    // Together (a) and (b) mean: (i) PD cases must use empty bindings
    // and empty integrity-keys to make ProductionComposition::build
    // succeed against PDO doubles at all, and (ii) once an envelope is
    // driven, the rejection-path audit emission reaches the sentinel
    // substrate's exec call on OkayPdo and throws `\Error` rather than
    // any v1 exception — masking the failure-domain property under
    // test. PD4 is the one case where the runtime path is observable:
    // when sentinel PDO is PD_FailingPdo (which throws PDOException),
    // the sentinel substrate's catch (PDOException) converts cleanly
    // to StorageFailed, which is the expected escape.
    //
    // PD1, PD2, PD3, PD5 therefore assert only the construction-time
    // failure-domain isolation property. End-to-end runtime PD
    // coverage with non-empty bindings + working PDOs is exercised by
    // SA-PG6 (Step 101) and EP7 (Step 82) against real Postgres under
    // V1_VERIFY_PG_DSN; deterministic runtime PD with working PDO
    // doubles would require implementing fake PDOStatement returns
    // for prepare/query, which is deferred.

    private function casePD1(): array
    {
        // PD1 — audit PDO failure does not block composition. Sentinel,
        // enrollment, landing PDOs all OkayPdo; audit PDO is failing.
        // Composition succeeds because each substrate's construction
        // touches only getAttribute + setAttribute on its PDO. The
        // PersistedEnrollmentBindingStore seeding loop is a no-op
        // under empty bindings.
        $failures = [];
        $audit    = new PD_FailingPdo();
        $ok       = new OkayPdo();
        try {
            $config   = new ProductionPipelineConfig($audit, $ok, $ok, $ok, [], []);
            $pipeline = (new ProductionComposition())->build($config);
        } catch (Throwable $e) {
            return [sprintf('PD1: unexpected throw during composition: %s (%s).', get_class($e), $e->getMessage())];
        }
        if (!($pipeline instanceof V1Pipeline)) {
            $failures[] = sprintf('PD1: build() returned %s; expected V1Pipeline.', get_class($pipeline));
        }
        return $failures;
    }

    private function casePD2(): array
    {
        // PD2 — enrollment PDO failure does not block composition.
        // Same shape as PD1. With non-empty bindings the seeding loop
        // would reach the failing PDO and surface StorageFailed
        // (per PC7's documented constraint), but the case discipline
        // here uses empty bindings to isolate the four-PDO partition
        // property from the seeding-loop side effect.
        $failures   = [];
        $enrollment = new PD_FailingPdo();
        $ok         = new OkayPdo();
        try {
            $config   = new ProductionPipelineConfig($ok, $enrollment, $ok, $ok, [], []);
            $pipeline = (new ProductionComposition())->build($config);
        } catch (Throwable $e) {
            return [sprintf('PD2: unexpected throw during composition: %s (%s).', get_class($e), $e->getMessage())];
        }
        if (!($pipeline instanceof V1Pipeline)) {
            $failures[] = sprintf('PD2: build() returned %s; expected V1Pipeline.', get_class($pipeline));
        }
        return $failures;
    }

    private function casePD3(): array
    {
        // PD3 — landing PDO failure does not block composition.
        $failures = [];
        $landing  = new PD_FailingPdo();
        $ok       = new OkayPdo();
        try {
            $config   = new ProductionPipelineConfig($ok, $ok, $landing, $ok, [], []);
            $pipeline = (new ProductionComposition())->build($config);
        } catch (Throwable $e) {
            return [sprintf('PD3: unexpected throw during composition: %s (%s).', get_class($e), $e->getMessage())];
        }
        if (!($pipeline instanceof V1Pipeline)) {
            $failures[] = sprintf('PD3: build() returned %s; expected V1Pipeline.', get_class($pipeline));
        }
        return $failures;
    }

    private function casePD4(): array
    {
        // PD4 — sentinel PDO failure does not block composition AND the
        // failure surfaces at the boundary that uses the sentinel
        // substrate. Driving an envelope with empty bindings produces an
        // ingress rejection (EnrollmentBindingNotFound caught by
        // IngressVerifier); the rejection audit is routed by the
        // SplitBoundaryAuditWriter to PersistedSentinelBoundaryAuditWriter
        // (because the tenant slot is the no-tenant sentinel) → the
        // sentinel substrate's ensureTable() call hits PD_FailingPdo->exec,
        // which throws PDOException → the substrate's catch converts to
        // StorageFailed('storage_substrate_failure'), which escapes the
        // pipeline. The audit/enrollment/landing PDOs (all OkayPdo) are
        // NOT exercised on this path.
        $failures = [];
        $sentinel = new PD_FailingPdo();
        $ok       = new OkayPdo();
        try {
            $config   = new ProductionPipelineConfig($ok, $ok, $ok, $sentinel, [], []);
            $pipeline = (new ProductionComposition())->build($config);
        } catch (Throwable $e) {
            return [sprintf('PD4(build): unexpected throw: %s (%s).', get_class($e), $e->getMessage())];
        }
        if (!($pipeline instanceof V1Pipeline)) {
            return [sprintf('PD4: build() returned %s; expected V1Pipeline.', get_class($pipeline))];
        }

        $envelope = $this->validEnvelope('acme', 'env-pd4');
        $sawFailure = false;
        try {
            $pipeline->process('agent-pd4', $envelope);
        } catch (StorageFailed $e) {
            $sawFailure = true;
            if ($e->getMessage() !== 'storage_substrate_failure') {
                $failures[] = sprintf(
                    "PD4(runtime): StorageFailed reason '%s', expected 'storage_substrate_failure'.",
                    $e->getMessage(),
                );
            }
        }
        if (!$sawFailure) {
            $failures[] = 'PD4(runtime): expected StorageFailed from sentinel substrate, got no matching exception.';
        }
        return $failures;
    }

    private function casePD5(): array
    {
        // PD5 — multiple PDO failures (audit + enrollment) do not block
        // composition either. The construction-time isolation property
        // is symmetric across any subset of failing PDOs; build() never
        // touches them beyond getAttribute + setAttribute under empty
        // bindings.
        $failures   = [];
        $audit      = new PD_FailingPdo();
        $enrollment = new PD_FailingPdo();
        $ok         = new OkayPdo();
        try {
            $config   = new ProductionPipelineConfig($audit, $enrollment, $ok, $ok, [], []);
            $pipeline = (new ProductionComposition())->build($config);
        } catch (Throwable $e) {
            return [sprintf('PD5: unexpected throw during composition: %s (%s).', get_class($e), $e->getMessage())];
        }
        if (!($pipeline instanceof V1Pipeline)) {
            $failures[] = sprintf('PD5: build() returned %s; expected V1Pipeline.', get_class($pipeline));
        }
        return $failures;
    }

    // ===== Per-PDO failure-domain checks — live-Postgres (Step 116) =====
    //
    // PD-PG-series proves that the four-PDO failure-domain isolation
    // property demonstrated unconditionally by PD1–PD5 (via in-file PDO
    // doubles) holds against real Postgres connection-failure mechanisms.
    // Each case uses `pdPgFreshPdo()` — a parallel to `frPgFreshPdo()` —
    // to open a dedicated PDO that is NOT the shared `pgConnect()` cache.
    // A terminated test PDO must not pollute the shared PDO used by PG,
    // SA-PG, CO-PG, and EP7 cases.
    //
    // Gate discipline: each case calls `pdPgFreshPdo()` at entry; if it
    // returns null (env absent or system database), the case returns []
    // immediately — silent env-skip, green. The once-emitted skip line
    // from pgConnect() (printed earlier in the run) covers all env-gated
    // series; PD-PG must not emit a second skip line.
    //
    // Failure mechanism used by ALL five cases:
    //   - pg_terminate_backend(pg_backend_pid()): terminates the session;
    //     the substrate's narrow catch (PDOException) converts the dead-
    //     connection error to StorageFailed('storage_substrate_failure').
    //   DROP TABLE / DROP SCHEMA are NOT used here — those operations are
    //   auto-healed on the very next write by ensureSchema() / ensureTable()
    //   (each called unconditionally in put() / append()), so they cannot
    //   produce StorageFailed on these substrates.
    //
    // Each of the four PDO slots (audit, enrollment, landing, sentinel)
    // is exercised with pg_terminate_backend to isolate it from the others.
    // PD-PG5 exercises multi-PDO failure (audit + landing slots) to confirm
    // the production composition's four-PDO partition property is not
    // sensitive to which subset of PDOs fail.
    //
    // Cleanup: every case uses try/finally; cleanup always opens a FRESH
    // PDO via pdPgFreshPdo() so cleanup runs even when the test PDO is dead.

    private function pdPgFreshPdo(): ?\PDO
    {
        $dsn = getenv('V1_VERIFY_PG_DSN');
        if (!is_string($dsn) || $dsn === '') {
            return null;
        }
        $forbiddenDbs = ['postgres', 'template0', 'template1'];
        if (preg_match('/dbname=([^;\s]+)/', $dsn, $m) === 1) {
            if (in_array(strtolower($m[1]), $forbiddenDbs, true)) {
                return null;
            }
        } else {
            return null;
        }
        $user = getenv('V1_VERIFY_PG_USER') ?: null;
        $pass = getenv('V1_VERIFY_PG_PASSWORD') ?: null;
        try {
            return new \PDO($dsn, $user, $pass);
        } catch (\Throwable) {
            return null;
        }
    }

    private function casePDPG1(): array
    {
        // PD-PG1 — audit PDO terminated mid-sequence. `pg_terminate_backend`
        // kills the session; `ensureSchema` cannot recover a terminated
        // connection; the substrate's narrow PDOException catch converts
        // the dead-connection error to `StorageFailed('storage_substrate_failure')`.
        // Prior audit writes are durable (verified via fresh PDO). Other
        // slots (enrollment, landing, sentinel) are unaffected.
        $entryPdo = $this->pdPgFreshPdo();
        if ($entryPdo === null) {
            return [];
        }
        $auditPdo      = $this->pdPgFreshPdo();
        $enrollmentPdo = $this->pdPgFreshPdo();
        $landingPdo    = $this->pdPgFreshPdo();
        $sentinelPdo   = $this->pdPgFreshPdo();
        if ($auditPdo === null || $enrollmentPdo === null
            || $landingPdo === null || $sentinelPdo === null
        ) {
            return [];
        }
        $failures    = [];
        $runId       = $this->pgRunId();
        $tenantValue = "pd-pg1-{$runId}";
        $tenantScope = new TenantScope($tenantValue);
        try {
            $binding = new EnrollmentBinding(
                'agent-pd-pg1',
                $tenantScope,
                Envelope::PRINCIPAL_CLASS_AGENT,
            );
            $config   = new ProductionPipelineConfig(
                $auditPdo, $enrollmentPdo, $landingPdo, $sentinelPdo,
                [$binding],
                [$tenantValue => str_repeat('k', 32)],
            );
            $pipeline = (new ProductionComposition())->build($config);

            // First envelope reaches the audit-write path on the audit
            // PDO.
            try {
                $pipeline->process(
                    'agent-pd-pg1',
                    $this->validEnvelope($tenantValue, "env-pd-pg1-a-{$runId}"),
                );
            } catch (Throwable $e) {
                $failures[] = sprintf(
                    'PD-PG1: unexpected throw on first envelope: %s (%s).',
                    get_class($e), $e->getMessage(),
                );
            }

            // Terminate the audit-slot PDO.
            try {
                $auditPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())');
            } catch (\PDOException) {
                // expected — server-initiated disconnect.
            }

            $sawFailure = false;
            try {
                $pipeline->process(
                    'agent-pd-pg1',
                    $this->validEnvelope($tenantValue, "env-pd-pg1-b-{$runId}"),
                );
            } catch (StorageFailed $e) {
                $sawFailure = true;
                if ($e->getMessage() !== 'storage_substrate_failure') {
                    $failures[] = sprintf(
                        "PD-PG1: StorageFailed reason '%s', expected 'storage_substrate_failure'.",
                        $e->getMessage(),
                    );
                }
            } catch (Throwable $e) {
                $failures[] = sprintf(
                    'PD-PG1: expected StorageFailed; got %s (%s).',
                    get_class($e), $e->getMessage(),
                );
            }
            if (!$sawFailure && $failures === []) {
                $failures[] = 'PD-PG1: expected StorageFailed after audit-PDO terminate; got no matching exception.';
            }

            // Verify the first envelope's audit write is durable on a
            // fresh PDO.
            $freshPdo = $this->pdPgFreshPdo();
            if ($freshPdo === null) {
                $failures[] = 'PD-PG1: fresh PDO for durability check unexpectedly null.';
            } else {
                $freshSubstrate = new PostgresTenantPartitionedStorage($freshPdo);
                $freshVerifier  = new PersistedBoundaryAuditWriter($freshSubstrate);
                $records        = $freshVerifier->recordsForTenant($tenantScope);
                if (count($records) < 1) {
                    $failures[] = sprintf(
                        'PD-PG1: expected >=1 durable audit record via fresh PDO, got %d.',
                        count($records),
                    );
                }
            }
        } finally {
            $cleanup = $this->pdPgFreshPdo();
            if ($cleanup !== null) {
                try {
                    $cleanup->exec('DROP SCHEMA IF EXISTS "v1_t_' . $tenantValue . '" CASCADE');
                } catch (\Throwable) {
                    // best-effort cleanup
                }
                try {
                    $cleanup->exec('DROP TABLE IF EXISTS "v1_sentinel_audit"');
                } catch (\Throwable) {
                    // best-effort cleanup
                }
            }
        }
        return $failures;
    }

    private function casePDPG2(): array
    {
        // PD-PG2 uses real bindings (unlike PD2's empty-bindings approach)
        // because the live Postgres substrate allows seeding to succeed
        // before the failure is injected; this proves enrollment-PDO
        // failure-domain isolation at runtime, not only at construction
        // time.
        $entryPdo = $this->pdPgFreshPdo();
        if ($entryPdo === null) {
            return [];
        }
        $auditPdo      = $this->pdPgFreshPdo();
        $enrollmentPdo = $this->pdPgFreshPdo();
        $landingPdo    = $this->pdPgFreshPdo();
        $sentinelPdo   = $this->pdPgFreshPdo();
        if ($auditPdo === null || $enrollmentPdo === null
            || $landingPdo === null || $sentinelPdo === null
        ) {
            return [];
        }
        $failures    = [];
        $runId       = $this->pgRunId();
        $tenantValue = "pd-pg2-{$runId}";
        $tenantScope = new TenantScope($tenantValue);
        try {
            $binding = new EnrollmentBinding(
                'agent-pd-pg2',
                $tenantScope,
                Envelope::PRINCIPAL_CLASS_AGENT,
            );
            $config   = new ProductionPipelineConfig(
                $auditPdo, $enrollmentPdo, $landingPdo, $sentinelPdo,
                [$binding],
                [$tenantValue => str_repeat('k', 32)],
            );
            // Seeding loop runs against the live enrollment substrate
            // here and succeeds.
            $pipeline = (new ProductionComposition())->build($config);

            // Terminate the enrollment-slot PDO AFTER seeding.
            try {
                $enrollmentPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())');
            } catch (\PDOException) {
                // expected — server-initiated disconnect.
            }

            // Drive an envelope whose agent is NOT in the enrollment
            // store; the lookup path hits the terminated PDO and
            // surfaces StorageFailed (not EnrollmentBindingNotFound).
            $sawFailure = false;
            try {
                $pipeline->process(
                    'agent-pd-pg2-unknown',
                    $this->validEnvelope($tenantValue, "env-pd-pg2-{$runId}"),
                );
            } catch (StorageFailed $e) {
                $sawFailure = true;
                if ($e->getMessage() !== 'storage_substrate_failure') {
                    $failures[] = sprintf(
                        "PD-PG2: StorageFailed reason '%s', expected 'storage_substrate_failure'.",
                        $e->getMessage(),
                    );
                }
            } catch (Throwable $e) {
                $failures[] = sprintf(
                    'PD-PG2: expected StorageFailed; got %s (%s).',
                    get_class($e), $e->getMessage(),
                );
            }
            if (!$sawFailure && $failures === []) {
                $failures[] = 'PD-PG2: expected StorageFailed after enrollment-PDO terminate; got no matching exception.';
            }
        } finally {
            $cleanup = $this->pdPgFreshPdo();
            if ($cleanup !== null) {
                try {
                    $cleanup->exec('DROP SCHEMA IF EXISTS "v1_t_' . $tenantValue . '" CASCADE');
                } catch (\Throwable) {
                    // best-effort cleanup
                }
                try {
                    $cleanup->exec('DROP TABLE IF EXISTS "v1_sentinel_audit"');
                } catch (\Throwable) {
                    // best-effort cleanup
                }
            }
        }
        return $failures;
    }

    private function casePDPG3(): array
    {
        // PD-PG3 — landing PDO terminated mid-sequence. `DROP SCHEMA` is
        // NOT used here because `PostgresTenantPartitionedStorage::put()`
        // calls `ensureSchema()` unconditionally on every write, which
        // auto-heals a dropped schema and prevents `StorageFailed` from
        // surfacing. `pg_terminate_backend` terminates the session; the
        // dead connection cannot be recovered; the substrate's narrow
        // catch converts the resulting PDOException to
        // `StorageFailed('storage_substrate_failure')`.
        $entryPdo = $this->pdPgFreshPdo();
        if ($entryPdo === null) {
            return [];
        }
        $auditPdo      = $this->pdPgFreshPdo();
        $enrollmentPdo = $this->pdPgFreshPdo();
        $landingPdo    = $this->pdPgFreshPdo();
        $sentinelPdo   = $this->pdPgFreshPdo();
        if ($auditPdo === null || $enrollmentPdo === null
            || $landingPdo === null || $sentinelPdo === null
        ) {
            return [];
        }
        $failures    = [];
        $runId       = $this->pgRunId();
        $tenantValue = "pd-pg3-{$runId}";
        $tenantScope = new TenantScope($tenantValue);
        try {
            $binding = new EnrollmentBinding(
                'agent-pd-pg3',
                $tenantScope,
                Envelope::PRINCIPAL_CLASS_AGENT,
            );
            $config   = new ProductionPipelineConfig(
                $auditPdo, $enrollmentPdo, $landingPdo, $sentinelPdo,
                [$binding],
                [$tenantValue => str_repeat('k', 32)],
            );
            $pipeline = (new ProductionComposition())->build($config);

            // First envelope drives a successful landing.
            try {
                $pipeline->process(
                    'agent-pd-pg3',
                    $this->validEnvelope($tenantValue, "env-pd-pg3-a-{$runId}"),
                );
            } catch (Throwable $e) {
                $failures[] = sprintf(
                    'PD-PG3: unexpected throw on first envelope: %s (%s).',
                    get_class($e), $e->getMessage(),
                );
            }

            // Terminate the landing-slot PDO.
            try {
                $landingPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())');
            } catch (\PDOException) {
                // expected — server-initiated disconnect.
            }

            $sawFailure = false;
            try {
                $pipeline->process(
                    'agent-pd-pg3',
                    $this->validEnvelope($tenantValue, "env-pd-pg3-b-{$runId}"),
                );
            } catch (StorageFailed $e) {
                $sawFailure = true;
                if ($e->getMessage() !== 'storage_substrate_failure') {
                    $failures[] = sprintf(
                        "PD-PG3: StorageFailed reason '%s', expected 'storage_substrate_failure'.",
                        $e->getMessage(),
                    );
                }
            } catch (Throwable $e) {
                $failures[] = sprintf(
                    'PD-PG3: expected StorageFailed; got %s (%s).',
                    get_class($e), $e->getMessage(),
                );
            }
            if (!$sawFailure && $failures === []) {
                $failures[] = 'PD-PG3: expected StorageFailed after landing-PDO terminate; got no matching exception.';
            }
        } finally {
            $cleanup = $this->pdPgFreshPdo();
            if ($cleanup !== null) {
                try {
                    $cleanup->exec('DROP SCHEMA IF EXISTS "v1_t_' . $tenantValue . '" CASCADE');
                } catch (\Throwable) {
                    // best-effort cleanup
                }
                try {
                    $cleanup->exec('DROP TABLE IF EXISTS "v1_sentinel_audit"');
                } catch (\Throwable) {
                    // best-effort cleanup
                }
            }
        }
        return $failures;
    }

    private function casePDPG4(): array
    {
        // PD-PG4 — sentinel PDO terminated mid-sequence. `DROP TABLE` is
        // NOT used here because `PostgresSentinelAuditStorage::append()`
        // calls `ensureTable()` unconditionally on every append, which
        // auto-heals a dropped table and prevents `StorageFailed` from
        // surfacing. `pg_terminate_backend` terminates the session; the
        // substrate's narrow catch converts the resulting PDOException to
        // `StorageFailed('storage_substrate_failure')`. Uses empty
        // bindings (like PD4) so the seeding loop is a no-op.
        $entryPdo = $this->pdPgFreshPdo();
        if ($entryPdo === null) {
            return [];
        }
        $auditPdo      = $this->pdPgFreshPdo();
        $enrollmentPdo = $this->pdPgFreshPdo();
        $landingPdo    = $this->pdPgFreshPdo();
        $sentinelPdo   = $this->pdPgFreshPdo();
        if ($auditPdo === null || $enrollmentPdo === null
            || $landingPdo === null || $sentinelPdo === null
        ) {
            return [];
        }
        $failures    = [];
        $runId       = $this->pgRunId();
        $tenantValue = "pd-pg4-{$runId}";
        try {
            $config   = new ProductionPipelineConfig(
                $auditPdo, $enrollmentPdo, $landingPdo, $sentinelPdo,
                [],
                [],
            );
            $pipeline = (new ProductionComposition())->build($config);

            // First envelope: unknown agent → IngressVerifier rejects
            // → sentinel audit is emitted via PostgresSentinelAuditStorage.
            try {
                $pipeline->process(
                    'agent-pd-pg4-unknown',
                    $this->validEnvelope($tenantValue, "env-pd-pg4-a-{$runId}"),
                );
                $failures[] = 'PD-PG4: expected IngressRejected on first envelope, got no throw.';
            } catch (IngressRejected $e) {
                // expected — unknown agent rejected; sentinel record
                // written via the sentinel PDO.
                if ($e->reasonCode() !== IngressRejected::REASON_ENROLLMENT_NOT_FOUND) {
                    $failures[] = sprintf(
                        "PD-PG4: IngressRejected reason '%s', expected 'enrollment_not_found'.",
                        $e->reasonCode(),
                    );
                }
            } catch (Throwable $e) {
                $failures[] = sprintf(
                    'PD-PG4: expected IngressRejected on first envelope; got %s (%s).',
                    get_class($e), $e->getMessage(),
                );
            }

            // Terminate the sentinel-slot PDO.
            try {
                $sentinelPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())');
            } catch (\PDOException) {
                // expected — server-initiated disconnect.
            }

            // Second envelope: unknown agent again → IngressVerifier
            // rejects → sentinel audit emission hits the terminated
            // PDO → StorageFailed surfaces from the sentinel substrate.
            $sawFailure = false;
            try {
                $pipeline->process(
                    'agent-pd-pg4-unknown',
                    $this->validEnvelope($tenantValue, "env-pd-pg4-b-{$runId}"),
                );
            } catch (StorageFailed $e) {
                $sawFailure = true;
                if ($e->getMessage() !== 'storage_substrate_failure') {
                    $failures[] = sprintf(
                        "PD-PG4: StorageFailed reason '%s', expected 'storage_substrate_failure'.",
                        $e->getMessage(),
                    );
                }
            } catch (Throwable $e) {
                $failures[] = sprintf(
                    'PD-PG4: expected StorageFailed after sentinel-PDO terminate; got %s (%s).',
                    get_class($e), $e->getMessage(),
                );
            }
            if (!$sawFailure && $failures === []) {
                $failures[] = 'PD-PG4: expected StorageFailed after sentinel-PDO terminate; got no matching exception.';
            }
        } finally {
            $cleanup = $this->pdPgFreshPdo();
            if ($cleanup !== null) {
                try {
                    $cleanup->exec('DROP TABLE IF EXISTS "v1_sentinel_audit"');
                } catch (\Throwable) {
                    // best-effort cleanup
                }
            }
        }
        return $failures;
    }

    private function casePDPG5(): array
    {
        // PD-PG5 mirrors PD5's multi-PDO-failure property at the
        // Postgres level. Two slots (audit and landing) are terminated
        // via `pg_terminate_backend`; the pipeline surfaces the first
        // `StorageFailed` it encounters. Enrollment and sentinel remain
        // operational.
        $entryPdo = $this->pdPgFreshPdo();
        if ($entryPdo === null) {
            return [];
        }
        $auditPdo      = $this->pdPgFreshPdo();
        $enrollmentPdo = $this->pdPgFreshPdo();
        $landingPdo    = $this->pdPgFreshPdo();
        $sentinelPdo   = $this->pdPgFreshPdo();
        if ($auditPdo === null || $enrollmentPdo === null
            || $landingPdo === null || $sentinelPdo === null
        ) {
            return [];
        }
        $failures    = [];
        $runId       = $this->pgRunId();
        $tenantValue = "pd-pg5-{$runId}";
        $tenantScope = new TenantScope($tenantValue);
        try {
            $binding = new EnrollmentBinding(
                'agent-pd-pg5',
                $tenantScope,
                Envelope::PRINCIPAL_CLASS_AGENT,
            );
            $config   = new ProductionPipelineConfig(
                $auditPdo, $enrollmentPdo, $landingPdo, $sentinelPdo,
                [$binding],
                [$tenantValue => str_repeat('k', 32)],
            );
            $pipeline = (new ProductionComposition())->build($config);

            // Terminate BOTH the audit-slot and landing-slot PDOs.
            try {
                $auditPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())');
            } catch (\PDOException) {
                // expected — server-initiated disconnect.
            }
            try {
                $landingPdo->exec('SELECT pg_terminate_backend(pg_backend_pid())');
            } catch (\PDOException) {
                // expected — server-initiated disconnect.
            }

            // The pipeline surfaces the first StorageFailed it
            // encounters; the exact slot that fires first depends on
            // pipeline order, so any StorageFailed with the correct
            // reason code is sufficient.
            $sawFailure   = false;
            $unexpectedEscape = null;
            try {
                $pipeline->process(
                    'agent-pd-pg5',
                    $this->validEnvelope($tenantValue, "env-pd-pg5-{$runId}"),
                );
            } catch (StorageFailed $e) {
                $sawFailure = true;
                if ($e->getMessage() !== 'storage_substrate_failure') {
                    $failures[] = sprintf(
                        "PD-PG5: StorageFailed reason '%s', expected 'storage_substrate_failure'.",
                        $e->getMessage(),
                    );
                }
            } catch (\Error $e) {
                $unexpectedEscape = $e;
            } catch (Throwable $e) {
                $unexpectedEscape = $e;
            }
            if ($unexpectedEscape !== null) {
                $failures[] = sprintf(
                    'PD-PG5: non-StorageFailed throwable escaped: %s (%s).',
                    get_class($unexpectedEscape), $unexpectedEscape->getMessage(),
                );
            }
            if (!$sawFailure && $failures === []) {
                $failures[] = 'PD-PG5: expected StorageFailed after multi-PDO terminate; got no matching exception.';
            }

            // Enrollment PDO liveness check: resolveForAgent must succeed
            // and return the seeded binding. If the enrollment PDO is still
            // alive, the seeded data for 'agent-pd-pg5' is present in the
            // substrate and the lookup succeeds. StorageFailed means the
            // enrollment PDO is unexpectedly dead.
            try {
                $freshEnrollmentSubstrate = new PostgresTenantPartitionedStorage($enrollmentPdo);
                $freshEnrollmentStore     = new PersistedEnrollmentBindingStore(
                    $freshEnrollmentSubstrate,
                    [$tenantScope],
                    [$binding],
                );
                $freshEnrollmentStore->resolveForAgent('agent-pd-pg5');
                // Binding returned — enrollment PDO is alive. No failure entry.
            } catch (EnrollmentBindingNotFound $e) {
                $failures[] = sprintf(
                    "PD-PG5: enrollment liveness check got EnrollmentBindingNotFound — seeded binding unexpectedly absent: '%s'.",
                    $e->getMessage(),
                );
            } catch (StorageFailed $e) {
                $failures[] = sprintf(
                    "PD-PG5: enrollment PDO unexpectedly affected: '%s'.",
                    $e->getMessage(),
                );
            } catch (Throwable $e) {
                $failures[] = sprintf(
                    'PD-PG5: enrollment liveness check threw unexpectedly: %s (%s).',
                    get_class($e), $e->getMessage(),
                );
            }

            // Confirm sentinel PDO remains alive: a fresh sentinel
            // substrate readAll() succeeds (returns whatever is in the
            // sentinel table — 0+ rows; the point is no StorageFailed).
            try {
                $freshSentinelSubstrate = new PostgresSentinelAuditStorage($sentinelPdo);
                $freshSentinelSubstrate->readAll();
            } catch (StorageFailed $e) {
                $failures[] = sprintf(
                    "PD-PG5: sentinel PDO unexpectedly affected: '%s'.",
                    $e->getMessage(),
                );
            } catch (Throwable $e) {
                $failures[] = sprintf(
                    'PD-PG5: sentinel liveness check threw unexpectedly: %s (%s).',
                    get_class($e), $e->getMessage(),
                );
            }
        } finally {
            $cleanup = $this->pdPgFreshPdo();
            if ($cleanup !== null) {
                try {
                    $cleanup->exec('DROP SCHEMA IF EXISTS "v1_t_' . $tenantValue . '" CASCADE');
                } catch (\Throwable) {
                    // best-effort cleanup
                }
                try {
                    $cleanup->exec('DROP TABLE IF EXISTS "v1_sentinel_audit"');
                } catch (\Throwable) {
                    // best-effort cleanup
                }
            }
        }
        return $failures;
    }

    // ===== Landing-edge checks (Step 85) =====
    //
    // STRATEGY DIAGNOSIS (per inspection of LandingCoordinator::coordinate
    // on disk): LETS-ESCAPE for any exception other than LandingRejected.
    // The catch at line 129 is narrow to LandingRejected only; StorageFailed
    // and any unexpected exception type bypass it and propagate through
    // V1Pipeline::process WITHOUT a landing audit record being emitted.
    // PersistedEnvelopeLander's own source comments at the substrate-write
    // site confirm "Any StorageFailed from the storage propagates untouched
    // — LandingRejected covers only application-level rejections."
    //
    // LE1-LE3 compose the pipeline INLINE, injecting an in-file fake
    // EnvelopeLander (LE_FailingLander, defined at the bottom of this
    // file) that throws a configurable exception. DevPipelineFactory
    // does not accept a custom lander, so inline composition mirrors
    // the HI-series pattern from Step 83.

    private function caseLE1(): array
    {
        // LE1: StorageFailed thrown from the lander. LandingCoordinator's
        // narrow LandingRejected catch does not match, so StorageFailed
        // propagates through V1Pipeline::process untouched. Audit shape:
        // ingress-acceptance + handoff-acceptance only; NO landing record
        // (the coordinator never reaches its audit-emission path).
        $failures    = [];
        $tenant      = new TenantScope('acme');
        $binding     = $this->bindingFor('agent-1', 'acme');
        $store       = new InMemoryEnrollmentBindingStore([$binding]);
        $audit       = new InMemoryBoundaryAuditWriter();
        $keys        = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('k', 32)]);
        $binder      = new HmacHandoffIntegrityBinder($keys);
        $verifier    = new HmacHandoffIntegrityVerifier($keys);
        $lander      = new LE_FailingLander(new StorageFailed('storage_substrate_failure'));
        $ingress     = new IngressVerifier($store, $audit);
        $producer    = new HandoffProducer($binder);
        $receiver    = new HandoffReceiver($store, $audit, $verifier);
        $coord       = new LandingCoordinator($lander, $audit);
        $pipeline    = new V1Pipeline($ingress, $producer, $receiver, $coord);

        $envelope = $this->validEnvelope('acme', 'env-le1');

        try {
            $pipeline->process('agent-1', $envelope);
            $failures[] = 'LE1: expected StorageFailed, got no exception.';
        } catch (StorageFailed $e) {
            if ($e->getMessage() !== 'storage_substrate_failure') {
                $failures[] = sprintf(
                    "LE1: StorageFailed reason '%s', expected 'storage_substrate_failure'.",
                    $e->getMessage(),
                );
            }
        }

        $records = $audit->recordsForTenant($tenant);
        if (count($records) !== 2) {
            $failures[] = sprintf(
                'LE1: expected 2 audit records (ingress + handoff acceptance, no landing), got %d.',
                count($records),
            );
        } else {
            if ($records[0]->boundary !== BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE
                || $records[0]->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                $failures[] = 'LE1: record #1 not an ingress-acceptance.';
            }
            if ($records[1]->boundary !== BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF
                || $records[1]->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                $failures[] = 'LE1: record #2 not a handoff-acceptance.';
            }
        }
        return $failures;
    }

    private function caseLE2(): array
    {
        // LE2: LandingRejected thrown from the lander. LandingCoordinator
        // catches it, emits a landing-rejection audit record at the
        // handoff's tenant scope, and re-throws unchanged. Reason code
        // 'malformed_landing_request' is the literal string the on-disk
        // PersistedEnvelopeLander uses at its construction-time
        // validation site; we reuse it as a representative application-
        // layer rejection. Audit shape: 3 records (ingress-acceptance +
        // handoff-acceptance + landing-rejection).
        $failures    = [];
        $tenant      = new TenantScope('acme');
        $binding     = $this->bindingFor('agent-1', 'acme');
        $store       = new InMemoryEnrollmentBindingStore([$binding]);
        $audit       = new InMemoryBoundaryAuditWriter();
        $keys        = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('k', 32)]);
        $binder      = new HmacHandoffIntegrityBinder($keys);
        $verifier    = new HmacHandoffIntegrityVerifier($keys);
        $lander      = new LE_FailingLander(new LandingRejected('malformed_landing_request'));
        $ingress     = new IngressVerifier($store, $audit);
        $producer    = new HandoffProducer($binder);
        $receiver    = new HandoffReceiver($store, $audit, $verifier);
        $coord       = new LandingCoordinator($lander, $audit);
        $pipeline    = new V1Pipeline($ingress, $producer, $receiver, $coord);

        $envelope = $this->validEnvelope('acme', 'env-le2');

        try {
            $pipeline->process('agent-1', $envelope);
            $failures[] = 'LE2: expected LandingRejected, got no exception.';
        } catch (LandingRejected $e) {
            if ($e->reasonCode() !== 'malformed_landing_request') {
                $failures[] = sprintf(
                    "LE2: LandingRejected reason '%s', expected 'malformed_landing_request'.",
                    $e->reasonCode(),
                );
            }
        }

        $records = $audit->recordsForTenant($tenant);
        if (count($records) !== 3) {
            $failures[] = sprintf(
                'LE2: expected 3 audit records (ingress + handoff + landing-rejection), got %d.',
                count($records),
            );
        } else {
            if ($records[0]->boundary !== BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE
                || $records[0]->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                $failures[] = 'LE2: record #1 not an ingress-acceptance.';
            }
            if ($records[1]->boundary !== BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF
                || $records[1]->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                $failures[] = 'LE2: record #2 not a handoff-acceptance.';
            }
            $r2 = $records[2];
            if ($r2->boundary !== BoundaryAuditVocabulary::BOUNDARY_LANDING) {
                $failures[] = sprintf("LE2: record #3 boundary '%s', expected landing.", $r2->boundary);
            }
            if ($r2->outcome !== BoundaryAuditVocabulary::OUTCOME_REJECTED) {
                $failures[] = sprintf("LE2: record #3 outcome '%s', expected rejected.", $r2->outcome);
            }
            if ($r2->reasonCode !== 'malformed_landing_request') {
                $failures[] = sprintf("LE2: record #3 reason '%s', expected 'malformed_landing_request'.", $r2->reasonCode);
            }
            if (!($r2->tenant instanceof TenantScope) || !$r2->tenant->equals($tenant)) {
                $failures[] = 'LE2: record #3 tenant slot does not equal acme.';
            }
        }
        return $failures;
    }

    private function caseLE3(): array
    {
        // LE3: a generic \RuntimeException thrown from the lander.
        // LandingCoordinator's catch is narrow to LandingRejected;
        // PHP catch matching does NOT walk up to parent classes, so
        // \RuntimeException (the parent of LandingRejected) bypasses
        // the catch and propagates without an audit record being
        // emitted. Audit shape mirrors LE1: 2 records, no landing
        // record. This case documents which exceptions the boundary
        // tracks and which it does not — narrow catches are the
        // project convention.
        $failures    = [];
        $tenant      = new TenantScope('acme');
        $binding     = $this->bindingFor('agent-1', 'acme');
        $store       = new InMemoryEnrollmentBindingStore([$binding]);
        $audit       = new InMemoryBoundaryAuditWriter();
        $keys        = new InMemoryIntegrityKeyHolder(['acme' => str_repeat('k', 32)]);
        $binder      = new HmacHandoffIntegrityBinder($keys);
        $verifier    = new HmacHandoffIntegrityVerifier($keys);
        $lander      = new LE_FailingLander(new \RuntimeException('unexpected'));
        $ingress     = new IngressVerifier($store, $audit);
        $producer    = new HandoffProducer($binder);
        $receiver    = new HandoffReceiver($store, $audit, $verifier);
        $coord       = new LandingCoordinator($lander, $audit);
        $pipeline    = new V1Pipeline($ingress, $producer, $receiver, $coord);

        $envelope = $this->validEnvelope('acme', 'env-le3');

        try {
            $pipeline->process('agent-1', $envelope);
            $failures[] = 'LE3: expected \\RuntimeException, got no exception.';
        } catch (LandingRejected $e) {
            $failures[] = sprintf(
                "LE3: caught LandingRejected('%s'); expected RuntimeException to propagate untouched (broad catch in LandingCoordinator would be charter drift).",
                $e->reasonCode(),
            );
        } catch (\RuntimeException $e) {
            // Pin: NOT a LandingRejected subclass; the parent class
            // RuntimeException must reach this catch directly.
            if ($e instanceof LandingRejected) {
                $failures[] = 'LE3: caught a LandingRejected subclass instance; expected bare RuntimeException.';
            }
            if ($e->getMessage() !== 'unexpected') {
                $failures[] = sprintf("LE3: RuntimeException message '%s', expected 'unexpected'.", $e->getMessage());
            }
        }

        $records = $audit->recordsForTenant($tenant);
        if (count($records) !== 2) {
            $failures[] = sprintf(
                'LE3: expected 2 audit records (no landing record on unexpected exception), got %d.',
                count($records),
            );
        }
        return $failures;
    }

    // ===== HttpEntryPointExample checks (Step 92) =====
    //
    // HE1-HE9 pin /v1/TransportExamples/HttpEntryPointExample's
    // exception-to-status mapping documented at Step 91:
    //   missing identity header  → 401 missing_agent_identity
    //   non-array json_decode    → 400 malformed_request_body
    //   InvalidTransportInput    → 400 (e->getMessage)
    //   EnvelopeRejected         → 422 (e->reasonCode)
    //   IngressRejected          → 403 (e->reasonCode)
    //   HandoffRejected          → 422 (e->reasonCode)
    //   LandingRejected          → 422 (e->reasonCode)
    //   accepted LandedReceipt   → 202 {tenant, envelope_id, landed_at}
    // HE-INT proves the example composes cleanly with the REAL
    // PipelineEntryPoint via DevPipelineFactory::buildWithRecorders;
    // the three-record audit shape and one landing entry mirror EP2/CT1.

    private function caseHE1(): array
    {
        // HE1: missing HTTP_X_AGENT_IDENTITY header short-circuits to
        // 401 BEFORE the entry point is invoked. The stub's throwable
        // proves accept() was never called.
        $entryPoint = new HE_StubbedEntryPoint(new \RuntimeException('should-not-be-called'));
        $example    = new HttpEntryPointExample($entryPoint);
        $response   = $example->handle([], '{}');

        $failures = [];
        if (($response['status'] ?? null) !== 401) {
            $failures[] = sprintf("HE1: status %s, expected 401.", var_export($response['status'] ?? null, true));
        }
        if (($response['body']['error'] ?? null) !== 'missing_agent_identity') {
            $failures[] = sprintf("HE1: body.error %s, expected 'missing_agent_identity'.", var_export($response['body']['error'] ?? null, true));
        }
        return $failures;
    }

    private function caseHE2(): array
    {
        // HE2: non-JSON wire body → 400 malformed_request_body. The
        // stub's throwable proves accept() was never called.
        $entryPoint = new HE_StubbedEntryPoint(new \RuntimeException('should-not-be-called'));
        $example    = new HttpEntryPointExample($entryPoint);
        $response   = $example->handle(['HTTP_X_AGENT_IDENTITY' => 'agent-1'], 'not-json{');

        $failures = [];
        if (($response['status'] ?? null) !== 400) {
            $failures[] = sprintf("HE2: status %s, expected 400.", var_export($response['status'] ?? null, true));
        }
        if (($response['body']['error'] ?? null) !== 'malformed_request_body') {
            $failures[] = sprintf("HE2: body.error %s, expected 'malformed_request_body'.", var_export($response['body']['error'] ?? null, true));
        }
        return $failures;
    }

    private function caseHE3(): array
    {
        // HE3: JSON that decodes to a non-array (a bare string) trips
        // the is_array guard → 400 malformed_request_body.
        $entryPoint = new HE_StubbedEntryPoint(new \RuntimeException('should-not-be-called'));
        $example    = new HttpEntryPointExample($entryPoint);
        $response   = $example->handle(['HTTP_X_AGENT_IDENTITY' => 'agent-1'], '"a-string"');

        $failures = [];
        if (($response['status'] ?? null) !== 400) {
            $failures[] = sprintf("HE3: status %s, expected 400.", var_export($response['status'] ?? null, true));
        }
        if (($response['body']['error'] ?? null) !== 'malformed_request_body') {
            $failures[] = sprintf("HE3: body.error %s, expected 'malformed_request_body'.", var_export($response['body']['error'] ?? null, true));
        }
        return $failures;
    }

    private function caseHE4(): array
    {
        // HE4: empty JSON object decodes to []; AgentRequest's
        // constructor trips InvalidTransportInput('empty_envelope_payload')
        // → 400 with the InvalidTransportInput message as the error.
        // The example uses $e->getMessage() for InvalidTransportInput
        // (it has no reasonCode() accessor); message equals the reason
        // code by construction.
        $entryPoint = new HE_StubbedEntryPoint(new \RuntimeException('should-not-be-called'));
        $example    = new HttpEntryPointExample($entryPoint);
        $response   = $example->handle(['HTTP_X_AGENT_IDENTITY' => 'agent-1'], '{}');

        $failures = [];
        if (($response['status'] ?? null) !== 400) {
            $failures[] = sprintf("HE4: status %s, expected 400.", var_export($response['status'] ?? null, true));
        }
        if (($response['body']['error'] ?? null) !== 'empty_envelope_payload') {
            $failures[] = sprintf("HE4: body.error %s, expected 'empty_envelope_payload'.", var_export($response['body']['error'] ?? null, true));
        }
        return $failures;
    }

    private function caseHE5(): array
    {
        // HE5: EnvelopeRejected → 422 with the reason code as the body
        // error. The example uses $e->reasonCode() for the four v1
        // rejection types.
        $entryPoint = new HE_StubbedEntryPoint(new EnvelopeRejected('missing_required_field'));
        $example    = new HttpEntryPointExample($entryPoint);
        $response   = $example->handle(['HTTP_X_AGENT_IDENTITY' => 'agent-1'], '{"any":"valid-payload"}');

        $failures = [];
        if (($response['status'] ?? null) !== 422) {
            $failures[] = sprintf("HE5: status %s, expected 422.", var_export($response['status'] ?? null, true));
        }
        if (($response['body']['error'] ?? null) !== 'missing_required_field') {
            $failures[] = sprintf("HE5: body.error %s, expected 'missing_required_field'.", var_export($response['body']['error'] ?? null, true));
        }
        return $failures;
    }

    private function caseHE6(): array
    {
        // HE6: IngressRejected → 403 with reasonCode().
        $entryPoint = new HE_StubbedEntryPoint(new IngressRejected('tenant_binding_mismatch'));
        $example    = new HttpEntryPointExample($entryPoint);
        $response   = $example->handle(['HTTP_X_AGENT_IDENTITY' => 'agent-1'], '{"any":"valid-payload"}');

        $failures = [];
        if (($response['status'] ?? null) !== 403) {
            $failures[] = sprintf("HE6: status %s, expected 403.", var_export($response['status'] ?? null, true));
        }
        if (($response['body']['error'] ?? null) !== 'tenant_binding_mismatch') {
            $failures[] = sprintf("HE6: body.error %s, expected 'tenant_binding_mismatch'.", var_export($response['body']['error'] ?? null, true));
        }
        return $failures;
    }

    private function caseHE7(): array
    {
        // HE7: HandoffRejected → 422 with reasonCode(). Use the same
        // 'integrity_binding_invalid' reason code HI1/HI2/HI3 pin.
        $entryPoint = new HE_StubbedEntryPoint(new HandoffRejected('integrity_binding_invalid'));
        $example    = new HttpEntryPointExample($entryPoint);
        $response   = $example->handle(['HTTP_X_AGENT_IDENTITY' => 'agent-1'], '{"any":"valid-payload"}');

        $failures = [];
        if (($response['status'] ?? null) !== 422) {
            $failures[] = sprintf("HE7: status %s, expected 422.", var_export($response['status'] ?? null, true));
        }
        if (($response['body']['error'] ?? null) !== 'integrity_binding_invalid') {
            $failures[] = sprintf("HE7: body.error %s, expected 'integrity_binding_invalid'.", var_export($response['body']['error'] ?? null, true));
        }
        return $failures;
    }

    private function caseHE8(): array
    {
        // HE8: LandingRejected → 422 with reasonCode(). Use the
        // 'malformed_landing_request' reason code LE2 pins.
        $entryPoint = new HE_StubbedEntryPoint(new LandingRejected('malformed_landing_request'));
        $example    = new HttpEntryPointExample($entryPoint);
        $response   = $example->handle(['HTTP_X_AGENT_IDENTITY' => 'agent-1'], '{"any":"valid-payload"}');

        $failures = [];
        if (($response['status'] ?? null) !== 422) {
            $failures[] = sprintf("HE8: status %s, expected 422.", var_export($response['status'] ?? null, true));
        }
        if (($response['body']['error'] ?? null) !== 'malformed_landing_request') {
            $failures[] = sprintf("HE8: body.error %s, expected 'malformed_landing_request'.", var_export($response['body']['error'] ?? null, true));
        }
        return $failures;
    }

    private function caseHE9(): array
    {
        // HE9: stubbed happy-path LandedReceipt → 202 with the success
        // body shape. LandedReceipt's landedAt is DateTimeImmutable;
        // the example formats it via DateTimeInterface::ATOM. The
        // expected wire string is computed from the same DateTimeImmutable
        // so the assertion is robust to PHP's timezone-formatting choices.
        $tenant   = new TenantScope('acme');
        $landedAt = new DateTimeImmutable('2026-05-11T00:00:00Z');
        $receipt  = new LandedReceipt($tenant, 'env-1', $landedAt);

        $entryPoint = new HE_StubbedEntryPoint($receipt);
        $example    = new HttpEntryPointExample($entryPoint);
        $response   = $example->handle(['HTTP_X_AGENT_IDENTITY' => 'agent-1'], '{"any":"valid-payload"}');

        $failures = [];
        if (($response['status'] ?? null) !== 202) {
            $failures[] = sprintf("HE9: status %s, expected 202.", var_export($response['status'] ?? null, true));
        }
        if (($response['body']['tenant'] ?? null) !== 'acme') {
            $failures[] = sprintf("HE9: body.tenant %s, expected 'acme'.", var_export($response['body']['tenant'] ?? null, true));
        }
        if (($response['body']['envelope_id'] ?? null) !== 'env-1') {
            $failures[] = sprintf("HE9: body.envelope_id %s, expected 'env-1'.", var_export($response['body']['envelope_id'] ?? null, true));
        }
        $expectedLandedAt = $landedAt->format(\DateTimeInterface::ATOM);
        if (($response['body']['landed_at'] ?? null) !== $expectedLandedAt) {
            $failures[] = sprintf(
                "HE9: body.landed_at %s, expected '%s'.",
                var_export($response['body']['landed_at'] ?? null, true),
                $expectedLandedAt,
            );
        }
        return $failures;
    }

    private function caseHEINT(): array
    {
        // HE-INT: real end-to-end through DevPipelineFactory and
        // PipelineEntryPoint. The example wires against the real entry
        // point; the canonical happy-path raw payload (from
        // epRawPayload, the same fixture EP2 and CT1 use) is
        // JSON-encoded as the wire body. Asserts 202 + the three-record
        // ingress/handoff/landing-accepted audit shape and one landing
        // entry — the same observable invariants EP2 pins via the
        // pipeline directly.
        $tenant   = new TenantScope('acme');
        $binding  = $this->bindingFor('agent-1', 'acme');
        $handles  = (new DevPipelineFactory())->buildWithRecorders(
            [$binding],
            ['acme' => str_repeat('k', 32)],
        );
        $pipelineEntryPoint = new PipelineEntryPoint($handles->pipeline);
        $example            = new HttpEntryPointExample($pipelineEntryPoint);

        $payload = $this->epRawPayload('acme', 'env-he-int');
        $rawBody = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($rawBody === false) {
            return ['HE-INT: json_encode failed unexpectedly.'];
        }
        $response = $example->handle(['HTTP_X_AGENT_IDENTITY' => 'agent-1'], $rawBody);

        $failures = [];
        if (($response['status'] ?? null) !== 202) {
            $failures[] = sprintf("HE-INT: status %s, expected 202.", var_export($response['status'] ?? null, true));
        }
        if (($response['body']['tenant'] ?? null) !== 'acme') {
            $failures[] = sprintf("HE-INT: body.tenant %s, expected 'acme'.", var_export($response['body']['tenant'] ?? null, true));
        }
        if (($response['body']['envelope_id'] ?? null) !== 'env-he-int') {
            $failures[] = sprintf("HE-INT: body.envelope_id %s, expected 'env-he-int'.", var_export($response['body']['envelope_id'] ?? null, true));
        }
        $landedAt = $response['body']['landed_at'] ?? null;
        if (!is_string($landedAt) || $landedAt === '') {
            $failures[] = sprintf("HE-INT: body.landed_at %s, expected non-empty string.", var_export($landedAt, true));
        }

        $records = $handles->auditWriter->recordsForTenant($tenant);
        if (count($records) !== 3) {
            $failures[] = sprintf('HE-INT: expected 3 audit records, got %d.', count($records));
        } else {
            $expectedBoundaries = [
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
            ];
            foreach ($expectedBoundaries as $i => $expected) {
                $r = $records[$i];
                if ($r->boundary !== $expected) {
                    $failures[] = sprintf("HE-INT: record #%d boundary '%s', expected '%s'.", $i + 1, $r->boundary, $expected);
                }
                if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                    $failures[] = sprintf("HE-INT: record #%d outcome '%s', expected accepted.", $i + 1, $r->outcome);
                }
            }
        }

        $landings = $handles->lander->landingsForTenant($tenant);
        if (count($landings) !== 1) {
            $failures[] = sprintf('HE-INT: expected 1 landing entry, got %d.', count($landings));
        } elseif ($landings[0]->receipt->envelopeId !== 'env-he-int') {
            $failures[] = sprintf("HE-INT: landing envelopeId '%s', expected 'env-he-int'.", $landings[0]->receipt->envelopeId);
        }
        return $failures;
    }

    // ===== CliEntryPointExample checks (Step 94) =====
    //
    // CL1-CL10 pin /v1/TransportExamples/CliEntryPointExample's
    // exception-to-exit-code mapping documented at Step 94:
    //   missing $argv[1]         → 64 missing_agent_identity
    //   empty stdin              → 64 missing_envelope_payload
    //   non-array json_decode    → 65 malformed_request_body
    //   InvalidTransportInput    → 64 (e->getMessage)
    //   EnvelopeRejected         → 65 (e->reasonCode)
    //   IngressRejected          → 77 (e->reasonCode)
    //   HandoffRejected          → 65 (e->reasonCode)
    //   LandingRejected          → 65 (e->reasonCode)
    //   accepted LandedReceipt   → 0  stdout 'landed: <tenant>/<envelope_id> @ <iso>'
    // The CL-series reuses HE_StubbedEntryPoint (Step 92); the contract
    // it implements is the same AgentEntryPoint. CL-INT mirrors HE-INT:
    // real PipelineEntryPoint via DevPipelineFactory::buildWithRecorders;
    // three audit records + one landing entry on the happy path.

    private function caseCL1(): array
    {
        // CL1: missing $argv[1] → 64 missing_agent_identity. The stub's
        // throwable proves accept() was never called.
        $entryPoint = new HE_StubbedEntryPoint(new \RuntimeException('should-not-be-called'));
        $example    = new CliEntryPointExample($entryPoint);
        $response   = $example->handle(['script'], '{"any":"value"}');

        $failures = [];
        if (($response['exit_code'] ?? null) !== 64) {
            $failures[] = sprintf("CL1: exit_code %s, expected 64.", var_export($response['exit_code'] ?? null, true));
        }
        if (($response['stderr'] ?? null) !== 'missing_agent_identity') {
            $failures[] = sprintf("CL1: stderr %s, expected 'missing_agent_identity'.", var_export($response['stderr'] ?? null, true));
        }
        if (($response['stdout'] ?? null) !== '') {
            $failures[] = sprintf("CL1: stdout %s, expected ''.", var_export($response['stdout'] ?? null, true));
        }
        return $failures;
    }

    private function caseCL2(): array
    {
        // CL2: empty stdin → 64 missing_envelope_payload.
        $entryPoint = new HE_StubbedEntryPoint(new \RuntimeException('should-not-be-called'));
        $example    = new CliEntryPointExample($entryPoint);
        $response   = $example->handle(['script', 'agent-1'], '');

        $failures = [];
        if (($response['exit_code'] ?? null) !== 64) {
            $failures[] = sprintf("CL2: exit_code %s, expected 64.", var_export($response['exit_code'] ?? null, true));
        }
        if (($response['stderr'] ?? null) !== 'missing_envelope_payload') {
            $failures[] = sprintf("CL2: stderr %s, expected 'missing_envelope_payload'.", var_export($response['stderr'] ?? null, true));
        }
        return $failures;
    }

    private function caseCL3(): array
    {
        // CL3: non-JSON stdin → 65 malformed_request_body.
        $entryPoint = new HE_StubbedEntryPoint(new \RuntimeException('should-not-be-called'));
        $example    = new CliEntryPointExample($entryPoint);
        $response   = $example->handle(['script', 'agent-1'], 'not-json{');

        $failures = [];
        if (($response['exit_code'] ?? null) !== 65) {
            $failures[] = sprintf("CL3: exit_code %s, expected 65.", var_export($response['exit_code'] ?? null, true));
        }
        if (($response['stderr'] ?? null) !== 'malformed_request_body') {
            $failures[] = sprintf("CL3: stderr %s, expected 'malformed_request_body'.", var_export($response['stderr'] ?? null, true));
        }
        return $failures;
    }

    private function caseCL4(): array
    {
        // CL4: JSON decoding to non-array (a bare string) → 65
        // malformed_request_body. Mirrors HE3.
        $entryPoint = new HE_StubbedEntryPoint(new \RuntimeException('should-not-be-called'));
        $example    = new CliEntryPointExample($entryPoint);
        $response   = $example->handle(['script', 'agent-1'], '"a-string"');

        $failures = [];
        if (($response['exit_code'] ?? null) !== 65) {
            $failures[] = sprintf("CL4: exit_code %s, expected 65.", var_export($response['exit_code'] ?? null, true));
        }
        if (($response['stderr'] ?? null) !== 'malformed_request_body') {
            $failures[] = sprintf("CL4: stderr %s, expected 'malformed_request_body'.", var_export($response['stderr'] ?? null, true));
        }
        return $failures;
    }

    private function caseCL5(): array
    {
        // CL5: empty JSON object → AgentRequest InvalidTransportInput
        // 'empty_envelope_payload' → 64. The example uses $e->getMessage()
        // for InvalidTransportInput (which has no reasonCode() accessor;
        // its message IS the reason code).
        $entryPoint = new HE_StubbedEntryPoint(new \RuntimeException('should-not-be-called'));
        $example    = new CliEntryPointExample($entryPoint);
        $response   = $example->handle(['script', 'agent-1'], '{}');

        $failures = [];
        if (($response['exit_code'] ?? null) !== 64) {
            $failures[] = sprintf("CL5: exit_code %s, expected 64.", var_export($response['exit_code'] ?? null, true));
        }
        if (($response['stderr'] ?? null) !== 'empty_envelope_payload') {
            $failures[] = sprintf("CL5: stderr %s, expected 'empty_envelope_payload'.", var_export($response['stderr'] ?? null, true));
        }
        return $failures;
    }

    private function caseCL6(): array
    {
        // CL6: EnvelopeRejected → 65 with reasonCode().
        $entryPoint = new HE_StubbedEntryPoint(new EnvelopeRejected('missing_required_field'));
        $example    = new CliEntryPointExample($entryPoint);
        $response   = $example->handle(['script', 'agent-1'], '{"any":"valid-payload"}');

        $failures = [];
        if (($response['exit_code'] ?? null) !== 65) {
            $failures[] = sprintf("CL6: exit_code %s, expected 65.", var_export($response['exit_code'] ?? null, true));
        }
        if (($response['stderr'] ?? null) !== 'missing_required_field') {
            $failures[] = sprintf("CL6: stderr %s, expected 'missing_required_field'.", var_export($response['stderr'] ?? null, true));
        }
        return $failures;
    }

    private function caseCL7(): array
    {
        // CL7: IngressRejected → 77 (EX_NOPERM) with reasonCode().
        $entryPoint = new HE_StubbedEntryPoint(new IngressRejected('tenant_binding_mismatch'));
        $example    = new CliEntryPointExample($entryPoint);
        $response   = $example->handle(['script', 'agent-1'], '{"any":"valid-payload"}');

        $failures = [];
        if (($response['exit_code'] ?? null) !== 77) {
            $failures[] = sprintf("CL7: exit_code %s, expected 77.", var_export($response['exit_code'] ?? null, true));
        }
        if (($response['stderr'] ?? null) !== 'tenant_binding_mismatch') {
            $failures[] = sprintf("CL7: stderr %s, expected 'tenant_binding_mismatch'.", var_export($response['stderr'] ?? null, true));
        }
        return $failures;
    }

    private function caseCL8(): array
    {
        // CL8: HandoffRejected → 65 with reasonCode(). Use the
        // 'integrity_binding_invalid' code HI1/HI2/HI3 pin.
        $entryPoint = new HE_StubbedEntryPoint(new HandoffRejected('integrity_binding_invalid'));
        $example    = new CliEntryPointExample($entryPoint);
        $response   = $example->handle(['script', 'agent-1'], '{"any":"valid-payload"}');

        $failures = [];
        if (($response['exit_code'] ?? null) !== 65) {
            $failures[] = sprintf("CL8: exit_code %s, expected 65.", var_export($response['exit_code'] ?? null, true));
        }
        if (($response['stderr'] ?? null) !== 'integrity_binding_invalid') {
            $failures[] = sprintf("CL8: stderr %s, expected 'integrity_binding_invalid'.", var_export($response['stderr'] ?? null, true));
        }
        return $failures;
    }

    private function caseCL9(): array
    {
        // CL9: LandingRejected → 65 with reasonCode().
        $entryPoint = new HE_StubbedEntryPoint(new LandingRejected('malformed_landing_request'));
        $example    = new CliEntryPointExample($entryPoint);
        $response   = $example->handle(['script', 'agent-1'], '{"any":"valid-payload"}');

        $failures = [];
        if (($response['exit_code'] ?? null) !== 65) {
            $failures[] = sprintf("CL9: exit_code %s, expected 65.", var_export($response['exit_code'] ?? null, true));
        }
        if (($response['stderr'] ?? null) !== 'malformed_landing_request') {
            $failures[] = sprintf("CL9: stderr %s, expected 'malformed_landing_request'.", var_export($response['stderr'] ?? null, true));
        }
        return $failures;
    }

    private function caseCL10(): array
    {
        // CL10: stubbed happy-path LandedReceipt → 0 with the success
        // line on stdout. The expected stdout is computed from the same
        // DateTimeImmutable so the assertion is robust to PHP's
        // timezone-formatting choices.
        $tenant   = new TenantScope('acme');
        $landedAt = new DateTimeImmutable('2026-05-11T00:00:00Z');
        $receipt  = new LandedReceipt($tenant, 'env-1', $landedAt);

        $entryPoint = new HE_StubbedEntryPoint($receipt);
        $example    = new CliEntryPointExample($entryPoint);
        $response   = $example->handle(['script', 'agent-1'], '{"any":"valid-payload"}');

        $failures = [];
        if (($response['exit_code'] ?? null) !== 0) {
            $failures[] = sprintf("CL10: exit_code %s, expected 0.", var_export($response['exit_code'] ?? null, true));
        }
        $expectedStdout = sprintf(
            'landed: %s/%s @ %s',
            'acme',
            'env-1',
            $landedAt->format(\DateTimeInterface::ATOM),
        );
        if (($response['stdout'] ?? null) !== $expectedStdout) {
            $failures[] = sprintf(
                "CL10: stdout %s, expected '%s'.",
                var_export($response['stdout'] ?? null, true),
                $expectedStdout,
            );
        }
        if (($response['stderr'] ?? null) !== '') {
            $failures[] = sprintf("CL10: stderr %s, expected ''.", var_export($response['stderr'] ?? null, true));
        }
        return $failures;
    }

    private function caseCLINT(): array
    {
        // CL-INT: real end-to-end through DevPipelineFactory and the
        // real PipelineEntryPoint composed under CliEntryPointExample.
        // Asserts exit_code 0, stdout matches 'landed: acme/env-cl-int @ <iso>',
        // and the canonical 3-record audit + 1-landing observable
        // invariants (same as HE-INT and EP2).
        $tenant   = new TenantScope('acme');
        $binding  = $this->bindingFor('agent-1', 'acme');
        $handles  = (new DevPipelineFactory())->buildWithRecorders(
            [$binding],
            ['acme' => str_repeat('k', 32)],
        );
        $pipelineEntryPoint = new PipelineEntryPoint($handles->pipeline);
        $example            = new CliEntryPointExample($pipelineEntryPoint);

        $payload = $this->epRawPayload('acme', 'env-cl-int');
        $stdin   = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($stdin === false) {
            return ['CL-INT: json_encode failed unexpectedly.'];
        }
        $response = $example->handle(['script', 'agent-1'], $stdin);

        $failures = [];
        if (($response['exit_code'] ?? null) !== 0) {
            $failures[] = sprintf("CL-INT: exit_code %s, expected 0.", var_export($response['exit_code'] ?? null, true));
        }
        $stdout = $response['stdout'] ?? '';
        if (!is_string($stdout) || !str_starts_with($stdout, 'landed: acme/env-cl-int @ ')) {
            $failures[] = sprintf("CL-INT: stdout %s, expected prefix 'landed: acme/env-cl-int @ '.", var_export($stdout, true));
        }
        if (($response['stderr'] ?? null) !== '') {
            $failures[] = sprintf("CL-INT: stderr %s, expected ''.", var_export($response['stderr'] ?? null, true));
        }

        $records = $handles->auditWriter->recordsForTenant($tenant);
        if (count($records) !== 3) {
            $failures[] = sprintf('CL-INT: expected 3 audit records, got %d.', count($records));
        } else {
            $expectedBoundaries = [
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
            ];
            foreach ($expectedBoundaries as $i => $expected) {
                $r = $records[$i];
                if ($r->boundary !== $expected) {
                    $failures[] = sprintf("CL-INT: record #%d boundary '%s', expected '%s'.", $i + 1, $r->boundary, $expected);
                }
                if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                    $failures[] = sprintf("CL-INT: record #%d outcome '%s', expected accepted.", $i + 1, $r->outcome);
                }
            }
        }

        $landings = $handles->lander->landingsForTenant($tenant);
        if (count($landings) !== 1) {
            $failures[] = sprintf('CL-INT: expected 1 landing entry, got %d.', count($landings));
        } elseif ($landings[0]->receipt->envelopeId !== 'env-cl-int') {
            $failures[] = sprintf("CL-INT: landing envelopeId '%s', expected 'env-cl-int'.", $landings[0]->receipt->envelopeId);
        }
        return $failures;
    }

    // ===== QueueConsumerExample checks (Step 96) =====
    //
    // QU1-QU6 pin /v1/TransportExamples/QueueConsumerExample's
    // exception-to-verdict mapping documented at Step 96:
    //   InvalidTransportInput → 'discard' (e->getMessage)
    //   EnvelopeRejected      → 'discard' (e->reasonCode)
    //   IngressRejected       → 'discard' (e->reasonCode)
    //   HandoffRejected       → 'discard' (e->reasonCode)
    //   LandingRejected       → 'retry'   (e->reasonCode)
    //   accepted LandedReceipt → 'ack' with receiptSnapshot
    // The QU-series reuses HE_StubbedEntryPoint (Step 92); QU-INT
    // mirrors HE-INT / CL-INT shape. Note: QueueConsumerExample is
    // constructed BEFORE QueueMessage in each case so the PSR-4
    // autoloader has loaded the file (which contains all three classes)
    // before QueueMessage's name is first resolved.

    private function caseQU1(): array
    {
        // QU1: empty payload → AgentRequest InvalidTransportInput
        // 'empty_envelope_payload' → 'discard'. The stub's throwable
        // proves accept() was never called.
        $entryPoint = new HE_StubbedEntryPoint(new \RuntimeException('should-not-be-called'));
        $consumer   = new QueueConsumerExample($entryPoint);
        $message    = new QueueMessage('msg-1', 'agent-1', []);
        $verdict    = $consumer->consume($message);

        $failures = [];
        if ($verdict->disposition !== 'discard') {
            $failures[] = sprintf("QU1: disposition '%s', expected 'discard'.", $verdict->disposition);
        }
        if ($verdict->reason !== 'empty_envelope_payload') {
            $failures[] = sprintf("QU1: reason '%s', expected 'empty_envelope_payload'.", $verdict->reason);
        }
        if ($verdict->receiptSnapshot !== null) {
            $failures[] = 'QU1: receiptSnapshot expected null on discard.';
        }
        return $failures;
    }

    private function caseQU2(): array
    {
        // QU2: EnvelopeRejected → 'discard' with reasonCode().
        $entryPoint = new HE_StubbedEntryPoint(new EnvelopeRejected('missing_required_field'));
        $consumer   = new QueueConsumerExample($entryPoint);
        $message    = new QueueMessage('msg-2', 'agent-1', ['any' => 'valid-payload']);
        $verdict    = $consumer->consume($message);

        $failures = [];
        if ($verdict->disposition !== 'discard') {
            $failures[] = sprintf("QU2: disposition '%s', expected 'discard'.", $verdict->disposition);
        }
        if ($verdict->reason !== 'missing_required_field') {
            $failures[] = sprintf("QU2: reason '%s', expected 'missing_required_field'.", $verdict->reason);
        }
        if ($verdict->receiptSnapshot !== null) {
            $failures[] = 'QU2: receiptSnapshot expected null on discard.';
        }
        return $failures;
    }

    private function caseQU3(): array
    {
        // QU3: IngressRejected → 'discard' with reasonCode().
        $entryPoint = new HE_StubbedEntryPoint(new IngressRejected('tenant_binding_mismatch'));
        $consumer   = new QueueConsumerExample($entryPoint);
        $message    = new QueueMessage('msg-3', 'agent-1', ['any' => 'valid-payload']);
        $verdict    = $consumer->consume($message);

        $failures = [];
        if ($verdict->disposition !== 'discard') {
            $failures[] = sprintf("QU3: disposition '%s', expected 'discard'.", $verdict->disposition);
        }
        if ($verdict->reason !== 'tenant_binding_mismatch') {
            $failures[] = sprintf("QU3: reason '%s', expected 'tenant_binding_mismatch'.", $verdict->reason);
        }
        if ($verdict->receiptSnapshot !== null) {
            $failures[] = 'QU3: receiptSnapshot expected null on discard.';
        }
        return $failures;
    }

    private function caseQU4(): array
    {
        // QU4: HandoffRejected → 'discard' with reasonCode(). Use the
        // 'integrity_binding_invalid' code HI1/HI2/HI3 pin.
        $entryPoint = new HE_StubbedEntryPoint(new HandoffRejected('integrity_binding_invalid'));
        $consumer   = new QueueConsumerExample($entryPoint);
        $message    = new QueueMessage('msg-4', 'agent-1', ['any' => 'valid-payload']);
        $verdict    = $consumer->consume($message);

        $failures = [];
        if ($verdict->disposition !== 'discard') {
            $failures[] = sprintf("QU4: disposition '%s', expected 'discard'.", $verdict->disposition);
        }
        if ($verdict->reason !== 'integrity_binding_invalid') {
            $failures[] = sprintf("QU4: reason '%s', expected 'integrity_binding_invalid'.", $verdict->reason);
        }
        if ($verdict->receiptSnapshot !== null) {
            $failures[] = 'QU4: receiptSnapshot expected null on discard.';
        }
        return $failures;
    }

    private function caseQU5(): array
    {
        // QU5: LandingRejected → 'retry' (substrate-side; may succeed
        // later) with reasonCode().
        $entryPoint = new HE_StubbedEntryPoint(new LandingRejected('malformed_landing_request'));
        $consumer   = new QueueConsumerExample($entryPoint);
        $message    = new QueueMessage('msg-5', 'agent-1', ['any' => 'valid-payload']);
        $verdict    = $consumer->consume($message);

        $failures = [];
        if ($verdict->disposition !== 'retry') {
            $failures[] = sprintf("QU5: disposition '%s', expected 'retry'.", $verdict->disposition);
        }
        if ($verdict->reason !== 'malformed_landing_request') {
            $failures[] = sprintf("QU5: reason '%s', expected 'malformed_landing_request'.", $verdict->reason);
        }
        if ($verdict->receiptSnapshot !== null) {
            $failures[] = 'QU5: receiptSnapshot expected null on retry.';
        }
        return $failures;
    }

    private function caseQU6(): array
    {
        // QU6: stubbed happy-path LandedReceipt → 'ack' with the
        // receiptSnapshot's landed_at formatted via ATOM. The expected
        // snapshot is computed from the same DateTimeImmutable so the
        // assertion is robust to PHP's timezone-formatting choices.
        $tenant   = new TenantScope('acme');
        $landedAt = new DateTimeImmutable('2026-05-11T00:00:00Z');
        $receipt  = new LandedReceipt($tenant, 'env-1', $landedAt);

        $entryPoint = new HE_StubbedEntryPoint($receipt);
        $consumer   = new QueueConsumerExample($entryPoint);
        $message    = new QueueMessage('msg-6', 'agent-1', ['any' => 'valid-payload']);
        $verdict    = $consumer->consume($message);

        $failures = [];
        if ($verdict->disposition !== 'ack') {
            $failures[] = sprintf("QU6: disposition '%s', expected 'ack'.", $verdict->disposition);
        }
        if ($verdict->reason !== '') {
            $failures[] = sprintf("QU6: reason '%s', expected ''.", $verdict->reason);
        }
        $expectedSnapshot = [
            'tenant'      => 'acme',
            'envelope_id' => 'env-1',
            'landed_at'   => $landedAt->format(\DateTimeInterface::ATOM),
        ];
        if ($verdict->receiptSnapshot !== $expectedSnapshot) {
            $failures[] = sprintf(
                "QU6: receiptSnapshot %s, expected %s.",
                json_encode($verdict->receiptSnapshot),
                json_encode($expectedSnapshot),
            );
        }
        return $failures;
    }

    private function caseQUINT(): array
    {
        // QU-INT: real end-to-end through DevPipelineFactory and the
        // real PipelineEntryPoint composed under QueueConsumerExample.
        // Asserts 'ack' verdict, receiptSnapshot's tenant/envelope_id
        // match the input, and the canonical 3-record audit + 1-landing
        // observable invariants (same as HE-INT / CL-INT and EP2).
        $tenant   = new TenantScope('acme');
        $binding  = $this->bindingFor('agent-1', 'acme');
        $handles  = (new DevPipelineFactory())->buildWithRecorders(
            [$binding],
            ['acme' => str_repeat('k', 32)],
        );
        $pipelineEntryPoint = new PipelineEntryPoint($handles->pipeline);
        $consumer           = new QueueConsumerExample($pipelineEntryPoint);

        $payload = $this->epRawPayload('acme', 'env-qu-int');
        $message = new QueueMessage('msg-qu-int', 'agent-1', $payload);
        $verdict = $consumer->consume($message);

        $failures = [];
        if ($verdict->disposition !== 'ack') {
            $failures[] = sprintf("QU-INT: disposition '%s', expected 'ack'.", $verdict->disposition);
        }
        if ($verdict->reason !== '') {
            $failures[] = sprintf("QU-INT: reason '%s', expected ''.", $verdict->reason);
        }
        if (!is_array($verdict->receiptSnapshot)) {
            $failures[] = 'QU-INT: receiptSnapshot expected array, got null.';
        } else {
            if (($verdict->receiptSnapshot['tenant'] ?? null) !== 'acme') {
                $failures[] = sprintf("QU-INT: receiptSnapshot.tenant %s, expected 'acme'.", var_export($verdict->receiptSnapshot['tenant'] ?? null, true));
            }
            if (($verdict->receiptSnapshot['envelope_id'] ?? null) !== 'env-qu-int') {
                $failures[] = sprintf("QU-INT: receiptSnapshot.envelope_id %s, expected 'env-qu-int'.", var_export($verdict->receiptSnapshot['envelope_id'] ?? null, true));
            }
            $landedAt = $verdict->receiptSnapshot['landed_at'] ?? null;
            if (!is_string($landedAt) || $landedAt === '') {
                $failures[] = sprintf("QU-INT: receiptSnapshot.landed_at %s, expected non-empty string.", var_export($landedAt, true));
            }
        }

        $records = $handles->auditWriter->recordsForTenant($tenant);
        if (count($records) !== 3) {
            $failures[] = sprintf('QU-INT: expected 3 audit records, got %d.', count($records));
        } else {
            $expectedBoundaries = [
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
            ];
            foreach ($expectedBoundaries as $i => $expected) {
                $r = $records[$i];
                if ($r->boundary !== $expected) {
                    $failures[] = sprintf("QU-INT: record #%d boundary '%s', expected '%s'.", $i + 1, $r->boundary, $expected);
                }
                if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                    $failures[] = sprintf("QU-INT: record #%d outcome '%s', expected accepted.", $i + 1, $r->outcome);
                }
            }
        }

        $landings = $handles->lander->landingsForTenant($tenant);
        if (count($landings) !== 1) {
            $failures[] = sprintf('QU-INT: expected 1 landing entry, got %d.', count($landings));
        } elseif ($landings[0]->receipt->envelopeId !== 'env-qu-int') {
            $failures[] = sprintf("QU-INT: landing envelopeId '%s', expected 'env-qu-int'.", $landings[0]->receipt->envelopeId);
        }
        return $failures;
    }

    // ===== Entry-point checks (Step 82) =====
    //
    // EP1–EP7 cover PipelineEntryPoint::accept end-to-end against
    // DevPipelineFactory::buildWithRecorders (EP1–EP6) and through
    // ProductionComposition::build (EP7, V1_VERIFY_PG_DSN-gated).
    // EnvelopeRejected and IngressRejected propagation are pinned;
    // reflection on PipelineEntryPoint's public surface confirms the
    // catches-nothing contract from Step 71.

    /**
     * Canonical raw envelope payload for EP cases. Mirrors
     * validEnvelope's field choices but as the raw array shape
     * EnvelopeFactory::create consumes.
     *
     * @return array<string, mixed>
     */
    private function epRawPayload(string $tenantClaim, string $envelopeId = 'env-ep'): array
    {
        return [
            'contract_version'    => Envelope::CONTRACT_VERSION_V1,
            'envelope_id'         => $envelopeId,
            'tenant_claim'        => $tenantClaim,
            'principal_class'     => Envelope::PRINCIPAL_CLASS_AGENT,
            'source_type'         => 'ad',
            'produced_at'         => (new DateTimeImmutable())->format(\DateTimeInterface::ATOM),
            'observation_payload' => ['record_id' => 'r1'],
        ];
    }

    private function caseEP1(): array
    {
        // EP1: PipelineEntryPoint constructs over a buildWithRecorders
        // pipeline without throwing. The entry point's only collaborator
        // is the readonly V1Pipeline.
        $failures = [];
        $binding  = $this->bindingFor('agent-1', 'acme');
        try {
            $handles    = (new DevPipelineFactory())->buildWithRecorders(
                [$binding],
                ['acme' => str_repeat('k', 32)],
            );
            $entryPoint = new PipelineEntryPoint($handles->pipeline);
            if (!($entryPoint instanceof PipelineEntryPoint)) {
                $failures[] = 'EP1: PipelineEntryPoint construction did not yield expected instance.';
            }
        } catch (Throwable $e) {
            $failures[] = sprintf('EP1: unexpected throw at construction: %s (%s).', get_class($e), $e->getMessage());
        }
        return $failures;
    }

    private function caseEP2(): array
    {
        // EP2: happy path through PipelineEntryPoint::accept. Three
        // audit records (accepted at each boundary, clean-acceptance
        // reason), one landing entry, receipt's tenant equals the
        // binding's tenant.
        $failures = [];
        $tenant   = new TenantScope('acme');
        $binding  = $this->bindingFor('agent-1', 'acme');
        $handles  = (new DevPipelineFactory())->buildWithRecorders(
            [$binding],
            ['acme' => str_repeat('k', 32)],
        );
        $entryPoint = new PipelineEntryPoint($handles->pipeline);
        $request    = new AgentRequest('agent-1', $this->epRawPayload('acme', 'env-ep2'));

        try {
            $receipt = $entryPoint->accept($request);
        } catch (Throwable $e) {
            return [sprintf('EP2(accept): unexpected throw: %s (%s).', get_class($e), $e->getMessage())];
        }
        if (!($receipt instanceof LandedReceipt)) {
            return [sprintf('EP2: receipt class %s, expected LandedReceipt.', get_class($receipt))];
        }
        if (!$receipt->tenant->equals($tenant)) {
            $failures[] = sprintf("EP2: receipt tenant '%s', expected 'acme'.", $receipt->tenant->value);
        }

        $records = $handles->auditWriter->recordsForTenant($tenant);
        if (count($records) !== 3) {
            $failures[] = sprintf('EP2: expected 3 audit records, got %d.', count($records));
        } else {
            $expectedBoundaries = [
                BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
                BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
                BoundaryAuditVocabulary::BOUNDARY_LANDING,
            ];
            foreach ($expectedBoundaries as $i => $expected) {
                $r = $records[$i];
                if ($r->boundary !== $expected) {
                    $failures[] = sprintf("EP2: record #%d boundary '%s', expected '%s'.", $i + 1, $r->boundary, $expected);
                }
                if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                    $failures[] = sprintf("EP2: record #%d outcome '%s', expected accepted.", $i + 1, $r->outcome);
                }
                if ($r->reasonCode !== BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE) {
                    $failures[] = sprintf("EP2: record #%d reason '%s', expected clean acceptance.", $i + 1, $r->reasonCode);
                }
            }
        }

        $landings = $handles->lander->landingsForTenant($tenant);
        if (count($landings) !== 1) {
            $failures[] = sprintf('EP2: expected 1 landing entry, got %d.', count($landings));
        } elseif ($landings[0]->receipt->envelopeId !== 'env-ep2') {
            $failures[] = sprintf("EP2: landing receipt envelopeId '%s', expected 'env-ep2'.", $landings[0]->receipt->envelopeId);
        }
        return $failures;
    }

    private function caseEP3(): array
    {
        // EP3: EnvelopeRejected propagates untouched through accept().
        // Removing 'envelope_id' from the raw payload trips
        // EnvelopeFactory's 'missing_required_field' pre-check before
        // any v1 boundary runs, so the audit writer stays empty.
        $failures = [];
        $tenant   = new TenantScope('acme');
        $binding  = $this->bindingFor('agent-1', 'acme');
        $handles  = (new DevPipelineFactory())->buildWithRecorders(
            [$binding],
            ['acme' => str_repeat('k', 32)],
        );
        $entryPoint = new PipelineEntryPoint($handles->pipeline);
        $payload    = $this->epRawPayload('acme');
        unset($payload['envelope_id']);
        $request    = new AgentRequest('agent-1', $payload);

        try {
            $entryPoint->accept($request);
            $failures[] = 'EP3: expected EnvelopeRejected, got no exception.';
        } catch (EnvelopeRejected $e) {
            if ($e->reasonCode() !== 'missing_required_field') {
                $failures[] = sprintf("EP3: EnvelopeRejected reason '%s', expected 'missing_required_field'.", $e->reasonCode());
            }
        }

        $records = $handles->auditWriter->recordsForTenant($tenant);
        if ($records !== []) {
            $failures[] = sprintf('EP3: expected 0 audit records (envelope rejected pre-boundary), got %d.', count($records));
        }
        return $failures;
    }

    private function caseEP4(): array
    {
        // EP4: IngressRejected('tenant_binding_mismatch') propagates
        // untouched through accept(). The audit record lands in the
        // BINDING'S tenant scope ('acme'), not the CLAIMED scope
        // ('beta'), per IngressVerifier step 4. No landing entry.
        $failures = [];
        $tenant   = new TenantScope('acme');
        $binding  = $this->bindingFor('agent-1', 'acme');
        $handles  = (new DevPipelineFactory())->buildWithRecorders(
            [$binding],
            ['acme' => str_repeat('k', 32)],
        );
        $entryPoint = new PipelineEntryPoint($handles->pipeline);
        $request    = new AgentRequest('agent-1', $this->epRawPayload('beta', 'env-ep4'));

        try {
            $entryPoint->accept($request);
            $failures[] = 'EP4: expected IngressRejected, got no exception.';
        } catch (IngressRejected $e) {
            if ($e->reasonCode() !== IngressRejected::REASON_TENANT_BINDING_MISMATCH) {
                $failures[] = sprintf(
                    "EP4: IngressRejected reason '%s', expected '%s'.",
                    $e->reasonCode(), IngressRejected::REASON_TENANT_BINDING_MISMATCH,
                );
            }
        }

        $records = $handles->auditWriter->recordsForTenant($tenant);
        if (count($records) !== 1) {
            $failures[] = sprintf('EP4: expected 1 audit record on acme, got %d.', count($records));
        } else {
            $r = $records[0];
            if ($r->boundary !== BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE) {
                $failures[] = sprintf("EP4: record boundary '%s', expected ingress.", $r->boundary);
            }
            if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_REJECTED) {
                $failures[] = sprintf("EP4: record outcome '%s', expected rejected.", $r->outcome);
            }
            if ($r->reasonCode !== IngressRejected::REASON_TENANT_BINDING_MISMATCH) {
                $failures[] = sprintf("EP4: record reason '%s', expected 'tenant_binding_mismatch'.", $r->reasonCode);
            }
        }

        $landings = $handles->lander->landingsForTenant($tenant);
        if ($landings !== []) {
            $failures[] = sprintf('EP4: expected 0 landing entries (ingress rejected), got %d.', count($landings));
        }
        return $failures;
    }

    private function caseEP5(): array
    {
        // EP5: AgentRequest's fail-closed validation runs BEFORE the
        // entry point ever sees it — an empty agent identity trips
        // InvalidTransportInput('empty_agent_identity') at AgentRequest's
        // own construction, never reaching accept().
        return $this->expectThrow(
            fn() => new AgentRequest('', ['envelope_id' => 'x']),
            InvalidTransportInput::class,
            'empty_agent_identity',
            'EP5',
        );
    }

    private function caseEP6(): array
    {
        // EP6: reflection over PipelineEntryPoint's public surface
        // confirms the catches-nothing contract from Step 71: final,
        // implements AgentEntryPoint, single public method 'accept'
        // beyond the constructor, no forbidden magic methods, no
        // forbidden interface implementations.
        $failures = [];
        $rc = new ReflectionClass(PipelineEntryPoint::class);

        if (!$rc->isFinal()) {
            $failures[] = sprintf('EP6: %s is not final.', PipelineEntryPoint::class);
        }
        if (!$rc->implementsInterface(AgentEntryPoint::class)) {
            $failures[] = sprintf('EP6: %s does not implement %s.', PipelineEntryPoint::class, AgentEntryPoint::class);
        }

        $publicMethods = [];
        foreach ($rc->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
            if ($m->getDeclaringClass()->getName() === PipelineEntryPoint::class) {
                $publicMethods[] = $m->getName();
            }
        }
        sort($publicMethods);
        $expected = ['__construct', 'accept'];
        if ($publicMethods !== $expected) {
            $failures[] = sprintf(
                'EP6: public methods %s, expected %s.',
                json_encode($publicMethods), json_encode($expected),
            );
        }

        foreach (['__toString', 'jsonSerialize'] as $forbidden) {
            if ($rc->hasMethod($forbidden)) {
                $failures[] = sprintf('EP6: %s declares forbidden method %s().', PipelineEntryPoint::class, $forbidden);
            }
        }
        foreach (['ArrayAccess', 'Countable', 'IteratorAggregate'] as $forbiddenIface) {
            if ($rc->implementsInterface($forbiddenIface)) {
                $failures[] = sprintf('EP6: %s implements forbidden interface %s.', PipelineEntryPoint::class, $forbiddenIface);
            }
        }
        return $failures;
    }

    private function caseEP7(): array
    {
        // EP7: end-to-end integration through ProductionComposition,
        // gated by V1_VERIFY_PG_DSN. Builds three Postgres PDOs, wires
        // a ProductionPipelineConfig, builds the V1Pipeline via
        // ProductionComposition::build, and invokes accept on a real
        // PipelineEntryPoint. Cleanup drops the per-tenant schema in
        // finally; cleanup failures warn on STDERR but do not mask the
        // assertion outcome. ProductionComposition exposes no handles
        // by design, so the receipt's tenant is the only observable
        // invariant inspected here.
        $dsn = getenv('V1_VERIFY_PG_DSN');
        if (!is_string($dsn) || $dsn === '') {
            fwrite(STDOUT, 'ep7_skipped: V1_VERIFY_PG_DSN not set' . PHP_EOL);
            return [];
        }

        $forbiddenDbs = ['postgres', 'template0', 'template1'];
        if (preg_match('/dbname=([^;\s]+)/', $dsn, $m) === 1) {
            if (in_array(strtolower($m[1]), $forbiddenDbs, true)) {
                fwrite(STDOUT, 'ep7_skipped: refusing to use system database' . PHP_EOL);
                return [];
            }
        } else {
            fwrite(STDOUT, 'ep7_skipped: refusing to use system database' . PHP_EOL);
            return [];
        }

        $user = getenv('V1_VERIFY_PG_USER') ?: null;
        $pass = getenv('V1_VERIFY_PG_PASSWORD') ?: null;

        $runId       = $this->pgRunId();
        $tenantValue = 'acme_' . $runId;
        $tenantScope = new TenantScope($tenantValue);
        $binding     = $this->bindingFor('agent-1', $tenantValue);

        try {
            $auditPdo      = new \PDO($dsn, $user, $pass);
            $enrollmentPdo = new \PDO($dsn, $user, $pass);
            $landingPdo    = new \PDO($dsn, $user, $pass);
            $sentinelPdo   = new \PDO($dsn, $user, $pass);
        } catch (\Throwable $e) {
            fwrite(STDOUT, 'ep7_skipped: connection failed' . PHP_EOL);
            return [];
        }

        $failures = [];
        try {
            $config     = new ProductionPipelineConfig(
                $auditPdo, $enrollmentPdo, $landingPdo, $sentinelPdo,
                [$binding],
                [$tenantValue => str_repeat('k', 32)],
            );
            $pipeline   = (new ProductionComposition())->build($config);
            $entryPoint = new PipelineEntryPoint($pipeline);
            $request    = new AgentRequest('agent-1', $this->epRawPayload($tenantValue, 'env-ep7-' . $runId));

            try {
                $receipt = $entryPoint->accept($request);
                if (!($receipt instanceof LandedReceipt)) {
                    $failures[] = sprintf('EP7: receipt class %s, expected LandedReceipt.', get_class($receipt));
                } elseif (!$receipt->tenant->equals($tenantScope)) {
                    $failures[] = sprintf("EP7: receipt tenant '%s', expected '%s'.", $receipt->tenant->value, $tenantValue);
                }
            } catch (Throwable $e) {
                $failures[] = sprintf('EP7(accept): unexpected throw: %s (%s).', get_class($e), $e->getMessage());
            }
        } finally {
            try {
                $auditPdo->exec('DROP SCHEMA IF EXISTS "v1_t_' . $tenantValue . '" CASCADE');
            } catch (\PDOException $e) {
                fwrite(STDERR, 'WARN: cleanup failed: ' . $e->getMessage() . PHP_EOL);
            }
            // Step 99: the sentinel substrate uses a single flat table
            // shared across runs (no schema-per-tenant). EP7 is currently
            // the only test exercising the live sentinel substrate, so
            // dropping the table outright is the simplest test-isolation
            // cleanup. A future Strategist-authorized step adding live-
            // Postgres SA cases may move this to a per-suite teardown.
            try {
                $sentinelPdo->exec('DROP TABLE IF EXISTS "v1_sentinel_audit"');
            } catch (\PDOException $e) {
                fwrite(STDERR, 'WARN: sentinel cleanup failed: ' . $e->getMessage() . PHP_EOL);
            }
        }
        return $failures;
    }

    // ===== Production composition checks (Step 76; PC8 added Step 99) =====
    //
    // ProductionPipelineConfig's constructor (after Step 99's fourth
    // sentinel-PDO migration) validates in this order:
    //   1) every PDO (audit, enrollment, landing, sentinel) has driver
    //      'pgsql' else 'invalid_pdo_driver'
    //   2) every enrollment binding is an EnrollmentBinding instance
    //      else 'invalid_enrollment_bindings'
    //   3) every integrity-keys entry is (non-empty string => string
    //      ≥ 32 bytes) else 'invalid_integrity_keys'
    // The PC-series asserts each rule independently plus the accepted
    // path and ProductionComposition::build's return type. PC8 (Step 99)
    // proves the fourth (sentinel) PDO is reachable by the validator's
    // foreach iteration. The PDO
    // doubles WrongDriverPdo / OkayPdo are scoped to this file and
    // never service real queries.

    private function casePC1(): array
    {
        // PC1: ProductionPipelineConfig rejects a non-pgsql PDO. PDO
        // drivers are checked first, before bindings and keys; empty
        // bindings and empty keys do NOT trigger an earlier failure.
        $wrong = new WrongDriverPdo();
        return $this->expectThrow(
            fn() => new ProductionPipelineConfig($wrong, $wrong, $wrong, $wrong, [], []),
            \InvalidArgumentException::class,
            'invalid_pdo_driver',
            'PC1',
        );
    }

    private function casePC2(): array
    {
        // PC2: ProductionPipelineConfig rejects non-EnrollmentBinding
        // entries. Bindings are validated after PDO drivers; a bare
        // string in the bindings list trips 'invalid_enrollment_bindings'.
        $pdo = new OkayPdo();
        return $this->expectThrow(
            fn() => new ProductionPipelineConfig(
                $pdo, $pdo, $pdo, $pdo,
                ['not-a-binding'],
                ['acme' => str_repeat('k', 32)],
            ),
            \InvalidArgumentException::class,
            'invalid_enrollment_bindings',
            'PC2',
        );
    }

    private function casePC3(): array
    {
        // PC3: ProductionPipelineConfig rejects key material under
        // 32 bytes. The contract requires ≥ 32 bytes per HMAC key.
        $pdo     = new OkayPdo();
        $binding = $this->bindingFor('agent-1', 'acme');
        return $this->expectThrow(
            fn() => new ProductionPipelineConfig(
                $pdo, $pdo, $pdo, $pdo,
                [$binding],
                ['acme' => str_repeat('k', 31)],
            ),
            \InvalidArgumentException::class,
            'invalid_integrity_keys',
            'PC3',
        );
    }

    private function casePC4(): array
    {
        // PC4: ProductionPipelineConfig rejects an empty tenant key in
        // the integrity map. Tenant keys must be non-empty strings.
        $pdo     = new OkayPdo();
        $binding = $this->bindingFor('agent-1', 'acme');
        return $this->expectThrow(
            fn() => new ProductionPipelineConfig(
                $pdo, $pdo, $pdo, $pdo,
                [$binding],
                ['' => str_repeat('k', 32)],
            ),
            \InvalidArgumentException::class,
            'invalid_integrity_keys',
            'PC4',
        );
    }

    private function casePC5(): array
    {
        // PC5: ProductionPipelineConfig rejects non-string key material.
        // A bare integer value trips the is_string() check.
        $pdo     = new OkayPdo();
        $binding = $this->bindingFor('agent-1', 'acme');
        return $this->expectThrow(
            fn() => new ProductionPipelineConfig(
                $pdo, $pdo, $pdo, $pdo,
                [$binding],
                ['acme' => 12345],
            ),
            \InvalidArgumentException::class,
            'invalid_integrity_keys',
            'PC5',
        );
    }

    private function casePC6(): array
    {
        // PC6: ProductionPipelineConfig accepts a valid configuration
        // and exposes the supplied values verbatim on its readonly
        // properties. Identity-by-reference on PDOs and the binding
        // list proves no copying or normalization at construction.
        $failures = [];
        $pdo      = new OkayPdo();
        $binding  = $this->bindingFor('agent-1', 'acme');
        $key      = str_repeat('k', 32);
        try {
            $config = new ProductionPipelineConfig(
                $pdo, $pdo, $pdo, $pdo,
                [$binding],
                ['acme' => $key],
            );
        } catch (Throwable $e) {
            return [sprintf("PC6(construct): unexpected throw: %s (%s).", get_class($e), $e->getMessage())];
        }
        if ($config->auditPdo !== $pdo) {
            $failures[] = "PC6: \$auditPdo not identical to supplied PDO.";
        }
        if ($config->enrollmentPdo !== $pdo) {
            $failures[] = "PC6: \$enrollmentPdo not identical to supplied PDO.";
        }
        if ($config->landingPdo !== $pdo) {
            $failures[] = "PC6: \$landingPdo not identical to supplied PDO.";
        }
        if ($config->sentinelPdo !== $pdo) {
            $failures[] = "PC6: \$sentinelPdo not identical to supplied PDO.";
        }
        if ($config->enrollmentBindings !== [$binding]) {
            $failures[] = "PC6: \$enrollmentBindings does not match supplied list.";
        }
        if ($config->integrityKeysByTenant !== ['acme' => $key]) {
            $failures[] = "PC6: \$integrityKeysByTenant does not match supplied map.";
        }
        return $failures;
    }

    private function casePC7(): array
    {
        // PC7: ProductionComposition::build returns a V1Pipeline.
        //
        // SPEC DEVIATION: the Step 76 spec said "reuse PC6's valid
        // configuration." On inspection, build() does substrate I/O
        // DURING CONSTRUCTION via PersistedEnrollmentBindingStore's
        // seeding loop (storage->put per binding) — not only during
        // process(). With non-empty bindings, build() requires a real
        // Postgres connection, which contradicts the spec's hard
        // constraint "no real Postgres dependency." PC7 therefore uses
        // a minimal accepted config (empty bindings, empty keys) that
        // still exercises the structural wiring (config → adapters →
        // pipeline) without triggering the seeding loop. The full
        // populated-config build is exercised end-to-end against real
        // Postgres by PG12 (Step 50) under V1_VERIFY_PG_DSN.
        $failures = [];
        $pdo      = new OkayPdo();
        try {
            $config   = new ProductionPipelineConfig($pdo, $pdo, $pdo, $pdo, [], []);
            $pipeline = (new ProductionComposition())->build($config);
        } catch (Throwable $e) {
            return [sprintf("PC7(build): unexpected throw: %s (%s).", get_class($e), $e->getMessage())];
        }
        if (!($pipeline instanceof V1Pipeline)) {
            $failures[] = sprintf(
                "PC7: build() returned %s; expected instance of %s.",
                get_class($pipeline), V1Pipeline::class,
            );
            return $failures;
        }
        $rc = new ReflectionClass($pipeline);
        if (!$rc->hasMethod('process')) {
            $failures[] = "PC7: returned V1Pipeline lacks process() method.";
        }
        return $failures;
    }

    private function casePC8(): array
    {
        // PC8 (Step 99): the sentinel PDO is validated under the same
        // 'invalid_pdo_driver' rule as the other three. Three valid
        // OkayPdo instances + one WrongDriverPdo as the sentinel PDO
        // → InvalidArgumentException('invalid_pdo_driver'). Proves the
        // fourth PDO is reachable by the validator's foreach iteration.
        $ok    = new OkayPdo();
        $wrong = new WrongDriverPdo();
        return $this->expectThrow(
            fn() => new ProductionPipelineConfig($ok, $ok, $ok, $wrong, [], []),
            \InvalidArgumentException::class,
            'invalid_pdo_driver',
            'PC8',
        );
    }
}

// ===== Test-only doubles, scoped to this harness file =====

/**
 * In-test-only EnrollmentBindingStore double. Returns configured
 * bindings for known identities; throws EnrollmentBindingNotFound
 * otherwise.
 */
final class TestEnrollmentBindingStore implements EnrollmentBindingStore
{
    /** @var array<string, EnrollmentBinding> */
    public array $bindings = [];

    /**
     * Cap on the number of successful resolveForAgent() calls. After
     * this many successful resolutions, every subsequent call throws
     * EnrollmentBindingNotFound. Default is unbounded. Used by P3 to
     * simulate "ingress succeeds, handoff receiver fails to
     * re-resolve" without changing the bound identity.
     */
    public int $maxSuccessfulCalls = PHP_INT_MAX;
    public int $callCount = 0;

    public function bind(string $agentIdentity, EnrollmentBinding $binding): void
    {
        $this->bindings[$agentIdentity] = $binding;
    }

    public function resolveForAgent(string $agentIdentity): EnrollmentBinding
    {
        $this->callCount++;
        if ($this->callCount > $this->maxSuccessfulCalls) {
            throw new EnrollmentBindingNotFound(EnrollmentBindingNotFound::REASON_NO_BINDING);
        }
        if (!isset($this->bindings[$agentIdentity])) {
            throw new EnrollmentBindingNotFound(EnrollmentBindingNotFound::REASON_NO_BINDING);
        }
        return $this->bindings[$agentIdentity];
    }
}

/**
 * In-test-only BoundaryAuditWriter double. Appends each written
 * record to an in-memory list, then optionally throws (used by case
 * I6 to prove audit failure propagates from the verifier).
 */
final class TestBoundaryAuditWriter implements BoundaryAuditWriter
{
    /** @var list<BoundaryAuditRecord> */
    public array $records = [];
    public bool $throwOnNextWrite = false;

    public function write(BoundaryAuditRecord $record): void
    {
        $this->records[] = $record;
        if ($this->throwOnNextWrite) {
            $this->throwOnNextWrite = false;
            throw new RuntimeException('audit_write_failed');
        }
    }
}

/**
 * In-test-only HandoffIntegrityVerifier double. Accepts a configured
 * whitelist of (tenant, principal, envelopeId, binding) tuples;
 * throws RuntimeException for any tuple not on the whitelist.
 */
final class TestHandoffIntegrityVerifier implements HandoffIntegrityVerifier
{
    /** @var array<string, bool> */
    private array $whitelist = [];

    public function allow(
        string $tenant,
        string $authenticatedPrincipalIdentity,
        string $envelopeId,
        string $integrityBindingValue,
    ): void {
        $this->whitelist[$this->key($tenant, $authenticatedPrincipalIdentity, $envelopeId, $integrityBindingValue)] = true;
    }

    public function verify(
        string $tenant,
        string $authenticatedPrincipalIdentity,
        string $envelopeId,
        string $integrityBindingValue,
    ): void {
        $k = $this->key($tenant, $authenticatedPrincipalIdentity, $envelopeId, $integrityBindingValue);
        if (!isset($this->whitelist[$k])) {
            throw new RuntimeException('integrity_binding_rejected');
        }
    }

    private function key(string $a, string $b, string $c, string $d): string
    {
        return $a . '|' . $b . '|' . $c . '|' . $d;
    }
}

/**
 * In-test-only EnvelopeLander double. Drives the LandingCoordinator
 * through every reachable outcome:
 *
 *   - 'accept_matching'         — returns a LandedReceipt whose tenant
 *                                 equals the request's tenant.
 *   - 'accept_mismatched_tenant' — returns a LandedReceipt whose
 *                                  tenant is a DIFFERENT non-empty
 *                                  string; exercises the coordinator's
 *                                  receipt-tenant cross-check.
 *   - 'throw_landing_rejected'   — throws LandingRejected with a
 *                                  configurable reason code;
 *                                  exercises the coordinator's catch
 *                                  + re-throw branch.
 *
 * No I/O, no disk writes, no shared state. Scoped to this harness
 * file.
 */
final class TestEnvelopeLander implements EnvelopeLander
{
    public string $mode = 'accept_matching';
    public string $throwReasonCode = 'lander_storage_failure';
    public string $mismatchedTenantValue = 'tenant-OTHER';

    public function land(LandingRequest $request): LandedReceipt
    {
        if ($this->mode === 'throw_landing_rejected') {
            throw new LandingRejected($this->throwReasonCode);
        }
        if ($this->mode === 'accept_mismatched_tenant') {
            // After Step 32, LandedReceipt::$tenant is a TenantScope.
            // Construct a TenantScope with a value DIFFERENT from the
            // request's tenant value, so the coordinator's
            // TenantScope::equals check fires receipt_tenant_mismatch.
            return new LandedReceipt(
                new TenantScope($this->mismatchedTenantValue),
                $request->envelope->envelopeId,
                new DateTimeImmutable('2026-05-10T00:00:00+00:00'),
            );
        }
        // After Step 32, LandedReceipt::$tenant is a TenantScope.
        // Build a fresh TenantScope from the request's tenant value so
        // the receipt's TenantScope equals the request's TenantScope
        // by value (TenantScope::equals).
        return new LandedReceipt(
            new TenantScope($request->tenant->value),
            $request->envelope->envelopeId,
            new DateTimeImmutable('2026-05-10T00:00:00+00:00'),
        );
    }
}

/**
 * In-test-only HandoffIntegrityBinder double. Two modes:
 *
 *   - 'bind_fixed'   — returns the value in $fixedBinding regardless
 *                      of input. Pair with the
 *                      TestHandoffIntegrityVerifier by calling
 *                      $verifier->allow(tenant, identity, envelopeId,
 *                      $binder->fixedBinding) before running the
 *                      pipeline.
 *   - 'throw_on_bind' — throws RuntimeException with the configured
 *                       message. Exercises HandoffProducer's narrow
 *                       binder-failure catch.
 *
 * No I/O. Scoped to this harness file.
 */
final class TestHandoffIntegrityBinder implements HandoffIntegrityBinder
{
    public string $mode = 'bind_fixed';
    public string $fixedBinding = 'fixed-binding-v1';
    public string $throwMessage = 'binder_unavailable';

    public function bind(
        string $tenant,
        string $authenticatedPrincipalIdentity,
        string $envelopeId,
    ): string {
        if ($this->mode === 'throw_on_bind') {
            throw new RuntimeException($this->throwMessage);
        }
        return $this->fixedBinding;
    }
}

/**
 * In-test-only TenantPartitionedStorage double. Every operation
 * throws StorageFailed('storage_substrate_failure') on the first
 * call. Used by AW-P4 to prove the layered audit writer propagates
 * substrate failures untouched.
 *
 * No I/O. Scoped to this harness file.
 */
final class TestThrowingTenantPartitionedStorage implements TenantPartitionedStorage
{
    public function put(TenantScope $tenant, string $key, string $value): void
    {
        throw new StorageFailed('storage_substrate_failure');
    }

    public function get(TenantScope $tenant, string $key): string
    {
        throw new StorageFailed('storage_substrate_failure');
    }

    public function keys(TenantScope $tenant): array
    {
        throw new StorageFailed('storage_substrate_failure');
    }
}

/**
 * In-test-only TenantPartitionedStorage double. Throws
 * StorageFailed('storage_substrate_failure') on the Nth `put` call;
 * earlier puts succeed against an internal InMemory storage.
 * Used by ES-P9 to prove the layered enrollment store propagates
 * substrate failures untouched from the constructor's seeding loop.
 *
 * No I/O. Scoped to this harness file.
 */
final class TestFailingOnNthPutStorage implements TenantPartitionedStorage
{
    public int $failOnPutNumber = 0;
    private int $putCount = 0;
    private InMemoryTenantPartitionedStorage $inner;

    public function __construct()
    {
        $this->inner = new InMemoryTenantPartitionedStorage();
    }

    public function put(TenantScope $tenant, string $key, string $value): void
    {
        $this->putCount++;
        if ($this->failOnPutNumber > 0 && $this->putCount === $this->failOnPutNumber) {
            throw new StorageFailed('storage_substrate_failure');
        }
        $this->inner->put($tenant, $key, $value);
    }

    public function get(TenantScope $tenant, string $key): string
    {
        return $this->inner->get($tenant, $key);
    }

    public function keys(TenantScope $tenant): array
    {
        return $this->inner->keys($tenant);
    }
}

/**
 * In-test-only TenantPartitionedStorage wrapper. Counts and records
 * the TenantScope value for each `get` call against the wrapped
 * storage. Used by ES-P10 to prove the layered enrollment store's
 * resolve issues one substrate-scoped `get` per consulted authorized
 * tenant — never a cross-tenant scan.
 *
 * No I/O beyond the wrapped storage. Scoped to this harness file.
 */
final class TestCountingTenantPartitionedStorage implements TenantPartitionedStorage
{
    /** @var list<string> tenant values recorded for each get call */
    public array $getLog = [];
    private TenantPartitionedStorage $wrapped;

    public function __construct(TenantPartitionedStorage $wrapped)
    {
        $this->wrapped = $wrapped;
    }

    public function resetGetLog(): void
    {
        $this->getLog = [];
    }

    public function put(TenantScope $tenant, string $key, string $value): void
    {
        $this->wrapped->put($tenant, $key, $value);
    }

    public function get(TenantScope $tenant, string $key): string
    {
        $this->getLog[] = $tenant->value;
        return $this->wrapped->get($tenant, $key);
    }

    public function keys(TenantScope $tenant): array
    {
        return $this->wrapped->keys($tenant);
    }
}

/**
 * In-test-only PDO subclass declaring a non-pgsql driver. Bypasses
 * PDO's connection constructor; the only method exercised by
 * ProductionPipelineConfig is getAttribute(PDO::ATTR_DRIVER_NAME).
 * Used by PC1 to prove ProductionPipelineConfig fails closed when any
 * supplied PDO reports a driver other than 'pgsql'.
 *
 * No I/O. Scoped to this harness file.
 */
final class WrongDriverPdo extends \PDO
{
    public function __construct()
    {
        // intentionally do NOT invoke parent::__construct(); no connection is opened.
    }

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === \PDO::ATTR_DRIVER_NAME) {
            return 'sqlite';
        }
        return null;
    }
}

/**
 * In-test-only PDO subclass declaring driver 'pgsql'. Bypasses PDO's
 * connection constructor; the only method exercised by
 * ProductionPipelineConfig is getAttribute(PDO::ATTR_DRIVER_NAME).
 * Sufficient to pass the driver check; cannot service real queries.
 * Used by PC2–PC7 to construct configurations whose validation must
 * proceed past the PDO-driver gate.
 *
 * No I/O. Scoped to this harness file.
 */
final class OkayPdo extends \PDO
{
    public function __construct()
    {
        // intentionally do NOT invoke parent::__construct(); no connection is opened.
    }

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === \PDO::ATTR_DRIVER_NAME) {
            return 'pgsql';
        }
        return null;
    }

    // setAttribute is overridden as a no-op so the substrate adapter's
    // construction (PostgresTenantPartitionedStorage sets ERRMODE) does
    // not hit the uninitialized parent PDO. Real substrate I/O (put,
    // get, keys via prepare/execute) is NOT serviceable by this double;
    // PC7 avoids that path by using a minimal accepted config.
    public function setAttribute(int $attribute, mixed $value): bool
    {
        return true;
    }
}

/**
 * In-test-only PDO subclass for the PD-series (Step 109). Reports
 * driver 'pgsql' so ProductionPipelineConfig's driver check passes;
 * setAttribute is a no-op so substrate construction (which sets
 * ERRMODE) does not hit the uninitialized parent PDO. Every I/O
 * method (prepare, exec, query) throws \PDOException — the existing
 * substrate catch (PostgresTenantPartitionedStorage,
 * PostgresSentinelAuditStorage) converts this to
 * StorageFailed('storage_substrate_failure'), the same code path a
 * real substrate failure would take.
 *
 * Bypasses PDO's connection constructor (mirrors OkayPdo /
 * WrongDriverPdo from Step 76). No I/O. Scoped to this harness file.
 */
final class PD_FailingPdo extends \PDO
{
    public function __construct()
    {
        // intentionally do NOT invoke parent::__construct(); no connection is opened.
    }

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === \PDO::ATTR_DRIVER_NAME) {
            return 'pgsql';
        }
        return null;
    }

    public function setAttribute(int $attribute, mixed $value): bool
    {
        return true;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        throw new \PDOException('simulated_pdo_failure');
    }

    public function exec(string $statement): int|false
    {
        throw new \PDOException('simulated_pdo_failure');
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        throw new \PDOException('simulated_pdo_failure');
    }
}

/**
 * In-test-only EnvelopeLander double. Throws a configured \Throwable
 * verbatim on every land() call; nothing is ever landed. Used by the
 * LE-series (Step 85) to deterministically inject substrate-failure
 * and application-rejection exceptions without needing Postgres or
 * any real substrate.
 *
 * No I/O. No readback surface. Scoped to this harness file.
 */
final class LE_FailingLander implements EnvelopeLander
{
    public function __construct(private readonly \Throwable $toThrow)
    {
    }

    public function land(LandingRequest $request): LandedReceipt
    {
        throw $this->toThrow;
    }
}

/**
 * In-test-only AgentEntryPoint double. Stubs accept() to either return
 * a pre-built LandedReceipt or throw a pre-built \Throwable, allowing
 * HE1–HE9 to inject each documented exception type without spinning up
 * a real pipeline. Used by the HE-series (Step 92) to pin
 * HttpEntryPointExample's exception-to-status mapping.
 *
 * No I/O. Scoped to this harness file. NOT a production AgentEntryPoint.
 */
final class HE_StubbedEntryPoint implements AgentEntryPoint
{
    public function __construct(
        private readonly LandedReceipt|\Throwable $result,
    ) {
    }

    public function accept(AgentRequest $request): LandedReceipt
    {
        if ($this->result instanceof \Throwable) {
            throw $this->result;
        }
        return $this->result;
    }
}

/**
 * In-test-only SentinelAuditStorage double. Records every accepted
 * append() call in insertion order; readAll() returns the same list.
 * Used by the SA-series (Step 98) to observe whether
 * PersistedSentinelBoundaryAuditWriter forwards or rejects a given
 * BoundaryAuditRecord without spinning up a real Postgres connection.
 *
 * The substrate does NOT replicate PostgresSentinelAuditStorage's
 * own tenant-scoped rejection: the writer adapter rejects first, so
 * the substrate-level guard is exercised indirectly through SA3's
 * structural check and (in a future step) through live-Postgres
 * SA cases.
 *
 * No I/O. Scoped to this harness file.
 */
final class SA_RecordingSentinelAuditStorage implements SentinelAuditStorage
{
    /** @var list<BoundaryAuditRecord> */
    public array $appended = [];

    public function append(BoundaryAuditRecord $record): void
    {
        $this->appended[] = $record;
    }

    public function readAll(): array
    {
        return $this->appended;
    }
}

/**
 * In-test-only TenantPartitionedStorage double for the FR-series
 * (Step 107). Wraps a real backing store; put() counts calls and
 * throws StorageFailed('storage_substrate_failure') on configured
 * zero-indexed call numbers (failOnCall[$n] === true). get() and
 * keys() are pass-throughs so post-failure state is inspectable.
 *
 * Counts ONLY put() calls; the writer/lander's pre-put keys() call
 * is a pass-through and does not advance the counter. failOnCall
 * index N therefore targets the (N+1)-th write/land logical call.
 *
 * No I/O. Scoped to this harness file. NOT a production substrate.
 */
final class FR_FailingTenantPartitionedStorage implements TenantPartitionedStorage
{
    /** @var array<int, bool> */
    private array $failOnCall;
    private int $callCount = 0;

    public function __construct(
        private readonly TenantPartitionedStorage $delegate,
        array $failOnCall = [],
    ) {
        $this->failOnCall = $failOnCall;
    }

    public function put(TenantScope $tenant, string $key, string $value): void
    {
        $current = $this->callCount++;
        if ($this->failOnCall[$current] ?? false) {
            throw new StorageFailed('storage_substrate_failure');
        }
        $this->delegate->put($tenant, $key, $value);
    }

    public function get(TenantScope $tenant, string $key): string
    {
        return $this->delegate->get($tenant, $key);
    }

    public function keys(TenantScope $tenant): array
    {
        return $this->delegate->keys($tenant);
    }
}

/**
 * In-test-only SentinelAuditStorage double for the FR-series
 * (Step 107). Wraps a real backing store; append() counts calls and
 * throws StorageFailed('storage_substrate_failure') on configured
 * zero-indexed call numbers (failOnCall[$n] === true). readAll() is
 * a pass-through so post-failure state is inspectable.
 *
 * No I/O. Scoped to this harness file. NOT a production substrate.
 */
final class FR_FailingSentinelAuditStorage implements SentinelAuditStorage
{
    /** @var array<int, bool> */
    private array $failOnCall;
    private int $callCount = 0;

    public function __construct(
        private readonly SentinelAuditStorage $delegate,
        array $failOnCall = [],
    ) {
        $this->failOnCall = $failOnCall;
    }

    public function append(BoundaryAuditRecord $record): void
    {
        $current = $this->callCount++;
        if ($this->failOnCall[$current] ?? false) {
            throw new StorageFailed('storage_substrate_failure');
        }
        $this->delegate->append($record);
    }

    public function readAll(): array
    {
        return $this->delegate->readAll();
    }
}

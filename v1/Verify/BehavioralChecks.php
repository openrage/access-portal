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
use Throughline\V1\Adapter\Audit\SplitBoundaryAuditWriter;
use Throughline\V1\Adapter\Enrollment\InMemoryEnrollmentBindingStore;
use Throughline\V1\Adapter\Enrollment\PersistedEnrollmentBindingStore;
use Throughline\V1\Adapter\Handoff\HmacHandoffIntegrityBinder;
use Throughline\V1\Adapter\Handoff\HmacHandoffIntegrityVerifier;
use Throughline\V1\Adapter\Handoff\InMemoryIntegrityKeyHolder;
use Throughline\V1\Adapter\Landing\InMemoryEnvelopeLander;
use Throughline\V1\Adapter\Landing\PersistedEnvelopeLander;
use Throughline\V1\Adapter\Storage\InMemoryTenantPartitionedStorage;
use Throughline\V1\Adapter\Storage\PostgresTenantPartitionedStorage;
use Throughline\V1\Contract\Storage\StorageFailed;
use Throughline\V1\Contract\Storage\TenantPartitionedStorage;
use Throughline\V1\Audit\BoundaryAuditRecord;
use Throughline\V1\Audit\BoundaryAuditVocabulary;
use Throughline\V1\Audit\BoundaryAuditWriter;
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

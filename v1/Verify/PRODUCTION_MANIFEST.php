<?php

declare(strict_types=1);

namespace Throughline\V1\Verify;

/**
 * Canonical manifest of v1 production files that MUST be present on disk.
 *
 * Consulted by StructuralChecks Check I (checkI_manifestVsDisk).
 * Adding a v1 production file requires adding its path here; removing
 * one requires removing its path. The manifest is the structural truth;
 * if it disagrees with the file tree, Check I surfaces the disagreement
 * immediately.
 *
 * Paths are relative to repository root. Harness files (under the verify
 * directory) are out of scope. Per-directory README.md files are out
 * of scope.
 */
return [
    // SDC contract
    'v1/Contract/Sdc/Envelope.php',
    'v1/Contract/Sdc/EnvelopeFactory.php',
    'v1/Contract/Sdc/EnvelopeRejected.php',

    // Tenant contract
    'v1/Contract/Tenant/InvalidTenantReference.php',
    'v1/Contract/Tenant/TenantClaim.php',
    'v1/Contract/Tenant/TenantScope.php',

    // Enrollment contract
    'v1/Contract/Enrollment/EnrollmentBinding.php',
    'v1/Contract/Enrollment/EnrollmentBindingNotFound.php',
    'v1/Contract/Enrollment/EnrollmentBindingStore.php',

    // Storage contract
    'v1/Contract/Storage/StorageFailed.php',
    'v1/Contract/Storage/TenantPartitionedStorage.php',

    // Transport contract
    'v1/Contract/Transport/AgentEntryPoint.php',
    'v1/Contract/Transport/AgentRequest.php',
    'v1/Contract/Transport/InvalidTransportInput.php',

    // Audit contract
    'v1/Contract/Audit/SentinelAuditStorage.php',

    // Ingress boundary
    'v1/Ingress/IngressRejected.php',
    'v1/Ingress/IngressVerifier.php',
    'v1/Ingress/VerifiedIngress.php',

    // Audit
    'v1/Audit/BoundaryAuditRecord.php',
    'v1/Audit/BoundaryAuditVocabulary.php',
    'v1/Audit/BoundaryAuditWriter.php',

    // Handoff
    'v1/Handoff/AcceptedHandoff.php',
    'v1/Handoff/HandoffIntegrityBinder.php',
    'v1/Handoff/HandoffIntegrityVerifier.php',
    'v1/Handoff/HandoffParcel.php',
    'v1/Handoff/HandoffProducer.php',
    'v1/Handoff/HandoffReceiver.php',
    'v1/Handoff/HandoffRejected.php',

    // Landing
    'v1/Landing/EnvelopeLander.php',
    'v1/Landing/LandedReceipt.php',
    'v1/Landing/LandingCoordinator.php',
    'v1/Landing/LandingRejected.php',
    'v1/Landing/LandingRequest.php',

    // Pipeline
    'v1/Pipeline/V1Pipeline.php',

    // EntryPoint (transport-side bridge into V1Pipeline)
    'v1/EntryPoint/PipelineEntryPoint.php',

    // Transport examples (reviewer-facing reference; NOT production transport)
    'v1/TransportExamples/HttpEntryPointExample.php',
    'v1/TransportExamples/CliEntryPointExample.php',
    'v1/TransportExamples/QueueConsumerExample.php',

    // Adapters: enrollment
    'v1/Adapter/Enrollment/InMemoryEnrollmentBindingStore.php',
    'v1/Adapter/Enrollment/PersistedEnrollmentBindingStore.php',

    // Adapters: audit
    'v1/Adapter/Audit/InMemoryBoundaryAuditWriter.php',
    'v1/Adapter/Audit/PersistedBoundaryAuditWriter.php',
    'v1/Adapter/Audit/PersistedSentinelBoundaryAuditWriter.php',
    'v1/Adapter/Audit/SplitBoundaryAuditWriter.php',

    // Adapters: handoff
    'v1/Adapter/Handoff/HmacHandoffIntegrityBinder.php',
    'v1/Adapter/Handoff/HmacHandoffIntegrityVerifier.php',
    'v1/Adapter/Handoff/InMemoryIntegrityKeyHolder.php',

    // Adapters: landing
    'v1/Adapter/Landing/InMemoryEnvelopeLander.php',
    'v1/Adapter/Landing/PersistedEnvelopeLander.php',

    // Adapters: storage substrates
    'v1/Adapter/Storage/InMemoryTenantPartitionedStorage.php',
    'v1/Adapter/Storage/PostgresSentinelAuditStorage.php',
    'v1/Adapter/Storage/PostgresTenantPartitionedStorage.php',

    // Composition
    'v1/Composition/DevPipelineFactory.php',
    'v1/Composition/DevPipelineHandles.php',
    'v1/Composition/ProductionComposition.php',
    'v1/Composition/ProductionPipelineConfig.php',

    // Composition smokes
    'v1/Composition/smoke.php',
    'v1/Composition/smoke_full.php',
    'v1/Composition/smoke_postgres.php',
    'v1/Composition/smoke_sentinel.php',
    'v1/Composition/smoke_split.php',
];

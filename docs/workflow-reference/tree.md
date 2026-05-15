v1/
├── Adapter
│   ├── Audit
│   │   ├── InMemoryBoundaryAuditWriter.php
│   │   ├── PersistedBoundaryAuditWriter.php
│   │   ├── PersistedSentinelBoundaryAuditWriter.php
│   │   ├── README.md
│   │   └── SplitBoundaryAuditWriter.php
│   ├── Enrollment
│   │   ├── InMemoryEnrollmentBindingStore.php
│   │   ├── PersistedEnrollmentBindingStore.php
│   │   └── README.md
│   ├── Handoff
│   │   ├── HmacHandoffIntegrityBinder.php
│   │   ├── HmacHandoffIntegrityVerifier.php
│   │   ├── InMemoryIntegrityKeyHolder.php
│   │   └── README.md
│   ├── Landing
│   │   ├── InMemoryEnvelopeLander.php
│   │   ├── PersistedEnvelopeLander.php
│   │   └── README.md
│   └── Storage
│       ├── InMemoryTenantPartitionedStorage.php
│       ├── PostgresSentinelAuditStorage.php
│       ├── PostgresTenantPartitionedStorage.php
│       └── README.md
├── Audit
│   ├── BoundaryAuditRecord.php
│   ├── BoundaryAuditVocabulary.php
│   ├── BoundaryAuditWriter.php
│   └── README.md
├── Composition
│   ├── DevPipelineFactory.php
│   ├── DevPipelineHandles.php
│   ├── ProductionComposition.php
│   ├── ProductionPipelineConfig.php
│   ├── README.md
│   ├── smoke_full.php
│   ├── smoke.php
│   ├── smoke_postgres.php
│   ├── smoke_sentinel.php
│   └── smoke_split.php
├── Contract
│   ├── Audit
│   │   └── SentinelAuditStorage.php
│   ├── Enrollment
│   │   ├── EnrollmentBindingNotFound.php
│   │   ├── EnrollmentBinding.php
│   │   └── EnrollmentBindingStore.php
│   ├── Sdc
│   │   ├── EnvelopeFactory.php
│   │   ├── Envelope.php
│   │   ├── EnvelopeRejected.php
│   │   └── README.md
│   ├── Storage
│   │   ├── README.md
│   │   ├── StorageFailed.php
│   │   └── TenantPartitionedStorage.php
│   ├── Tenant
│   │   ├── InvalidTenantReference.php
│   │   ├── README.md
│   │   ├── TenantClaim.php
│   │   └── TenantScope.php
│   └── Transport
│       ├── AgentEntryPoint.php
│       ├── AgentRequest.php
│       ├── InvalidTransportInput.php
│       └── README.md
├── EntryPoint
│   ├── PipelineEntryPoint.php
│   └── README.md
├── Handoff
│   ├── AcceptedHandoff.php
│   ├── HandoffIntegrityBinder.php
│   ├── HandoffIntegrityVerifier.php
│   ├── HandoffParcel.php
│   ├── HandoffProducer.php
│   ├── HandoffReceiver.php
│   ├── HandoffRejected.php
│   └── README.md
├── Ingress
│   ├── IngressRejected.php
│   ├── IngressVerifier.php
│   ├── README.md
│   └── VerifiedIngress.php
├── INVARIANTS.md
├── Landing
│   ├── EnvelopeLander.php
│   ├── LandedReceipt.php
│   ├── LandingCoordinator.php
│   ├── LandingRejected.php
│   ├── LandingRequest.php
│   └── README.md
├── Pipeline
│   ├── README.md
│   └── V1Pipeline.php
├── README.md
├── TransportExamples
│   ├── CliEntryPointExample.php
│   ├── HttpEntryPointExample.php
│   ├── QueueConsumerExample.php
│   └── README.md
└── Verify
    ├── all.php
    ├── BehavioralChecks.php
    ├── behavioral.php
    ├── PRODUCTION_MANIFEST.php
    ├── README.md
    ├── run.php
    └── StructuralChecks.php
docs/
├── ai-prompt-guide.md
├── architecture
│   ├── connector-contract-v1.md
│   ├── contract-versioning.md
│   ├── cross-tenant-view.md
│   ├── operational-runbook.md
│   ├── tenant-isolation.md
│   └── threat-model.md
├── ARCHITECTURE_CHECKPOINT.md
├── architecture.md
├── architecture.pdf
├── auth-charter.md
├── auth-mechanisms.md
├── CONFIGURATION.md
├── CONFIGURATION.pdf
├── connector-agent-charter.md
├── csv-templates
│   ├── employees.csv
│   ├── facilities.csv
│   ├── finance.csv
│   ├── food.csv
│   ├── gamingSLT.csv
│   ├── gamingTG.csv
│   ├── HR-IT-GA.csv
│   ├── job-codes.csv
│   ├── mark.csv
│   ├── p2e.csv
│   ├── README.md
│   ├── security.csv
│   ├── surv.csv
│   ├── trueup2.csv
│   ├── trueup3.csv
│   └── trueup.csv
├── governance-model.md
├── HR-QUICKSTART.md
├── HR-QUICKSTART.pdf
├── INSTALLATION.md
├── INSTALLATION.pdf
├── IT-QUICKSTART.md
├── IT-QUICKSTART.pdf
├── multi-tenancy-foundation.md
├── PILOT-GUIDE.md
├── PILOT-GUIDE.pdf
├── product-boundaries.md
├── saas-readiness-charter.md
├── security-charter.md
├── TROUBLESHOOTING.md
├── TROUBLESHOOTING.pdf
├── usage-awareness-charter.md
├── USER-ROLES.md
├── USER-ROLES.pdf
├── V1_COMPLETE.md
└── workflow-reference
    ├── compaction-recovery.md
    ├── project-state.md
    ├── tree.md
    └── v15-architecture.md
ai-workflow/
├── core-docs
│   ├── ACHITECTURE_CHECKPOINT.md
│   ├── ai-prompt-guide.md
│   ├── architecture.md
│   ├── governance-model.md
│   ├── product-boundaries.md
│   ├── PROJECT_CONTEXT.md
│   ├── README.md
│   └── tree.md
├── dreamer
│   ├── Dreamer.md
│   ├── inbox
│   ├── outbox
│   └── tree.md
├── engineer
│   ├── Engineer.md
│   ├── inbox
│   ├── outbox
│   │   ├── step-114-audit-readme-expand.md
│   │   ├── step-114-audit-readme-refresh.md
│   │   ├── step-115-storage-readme-expand.md
│   │   └── step-116-pd-pg-cases.md
│   └── tree.md
├── executor
│   ├── Executor.md
│   ├── inbox
│   ├── outbox
│   │   ├── decision-step-113-pd-pg-cases-absent.md
│   │   └── decision-step-114-audit-readme-already-acknowledged.md
│   ├── summaries
│   │   ├── step-114-audit-readme-expand.md
│   │   └── step-115-storage-readme-expand.md
│   └── tree.md
├── strategist
│   ├── inbox
│   │   └── post-v1-hardening-pd-pg-from-dreamer.md
│   ├── outbox
│   │   ├── step-115-storage-readme-expand.md
│   │   └── step-116-pd-pg-cases.md
│   ├── Strategist.md
│   └── tree.md
├── templates
├── verifier
│   ├── inbox
│   └── outbox
│       ├── step-114-verdict.md
│       └── step-115-verdict.md
└── WHERE_I_AM.md
.claude/
├── agents
│   ├── dreamer.md
│   ├── engineer.md
│   ├── executor.md
│   ├── strategist.md
│   └── verifier.md
├── settings.json
└── settings.local.json

48 directories, 178 files

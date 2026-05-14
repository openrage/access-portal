# Throughline – Architecture Checkpoint & Migration Plan
**Date:** May 10, 2026  
**Version:** 1.2  
**Status:** Pilot Launch + Major Architecture Overhaul Starting

## 1. Migration Philosophy
- The new architecture will **not** be constrained or handicapped for easier migration.
- Migration from the current pilot will be handled **after** the new system is complete using separate export/conversion scripts.
- Data retention during transition is **not critical** (this is our own property).

## 2. Current State
Single-tenant pilot running successfully for one property.  
Core capabilities: HR workflows, reconciliation engine, access matrix, audit log, alerts, leave management, configurable notifications.

## 3. Target Future Architecture (North Star)
- True multi-tenancy with strong tenant isolation
- Corporate/org-level view across tenants
- Universal Connector Agent (on-prem/hybrid, sanitized & encrypted data contract)
- Modern authentication (OAuth + Clerk + MFA)
- SaaS-ready design (encryption at rest/transit, scalability, usage tracking)

## 4. Pilot Launch Plan
Launch and expand the current single-tenant version across multiple properties while building the new architecture in parallel in the dev environment.

## 5. Migration Approach
Migration will be a separate post-overhaul project.  
Main data to migrate: Employees, Access Matrix, HR Requests, Audit Log.

## 6. Next Immediate Steps
1. Maintain isolated dev environment (port 8080)
2. Rebuild connector engine as universal agent-based framework — **DESIGNED** (2026-05-10)
3. Implement multi-tenancy + org view
4. Modern authentication
5. SaaS-ready security & encryption
6. Build migration tooling only after new architecture is stable

## 7. Dev Environment Configuration (Temporary)
- Dev runs on port 8080 over HTTP
- Uses separate session cookie (`KCCPORTALSESSID_DEV`)
- Secure cookie flag disabled only for dev
- Will be removed once proper HTTPS is added or full multi-tenancy is live

## 8. Architecture Design Complete (Phases 1–7)
The new SaaS architecture has been designed and documented.  
See:
- `docs/architecture/connector-contract-v1.md`
- `docs/architecture/tenant-isolation.md`
- `docs/architecture/contract-versioning.md`
- `docs/architecture/cross-tenant-view.md`
- `docs/architecture/threat-model.md`

### Phase 1 — Standardized Data Contract (SDC)
- `docs/architecture/connector-contract-v1.md`
- `schemas/connector-contract/v1/envelope.schema.json`
- `schemas/connector-contract/v1/record.schema.json`
- `docs/architecture/contract-versioning.md`

### Phase 2 — Tenant Isolation Primitives
- `src/Tenancy/TenantContext.php`
- `src/Tenancy/TenantContextProvider.php`
- `src/Tenancy/MissingTenantContextException.php`
- `src/Tenancy/TenantScopedRepository.php`
- `src/Tenancy/CrossTenantAccessException.php`
- `migrations/saas/001_row_level_security.sql`
- `docs/architecture/tenant-isolation.md`

### Phase 3 — On-Prem Universal Connector Agent
- `agent/composer.json`
- `agent/src/Sources/{SourceAdapterInterface, RawRecord, SourceCapabilities, HealthStatus, SourceConfig, ActiveDirectory/Adapter, Sql/Adapter, Csv/Adapter, Rest/Adapter}.php`
- `agent/src/Vault/{CredentialResolverInterface, ResolvedCredential, VaultWriterInterface}.php`
- `agent/src/Pipeline/{SdcRecord, SanitizerViolationException, Sanitizer, Envelope}.php`
- `agent/src/Transport/{GatewayEndpoint, SendReceipt, EncryptedTransport, DeadLetterQueue}.php`
- `agent/src/Scheduler/RunScheduler.php`
- `agent/src/Console/{RunCommand, EnrollCommand, HealthCommand}.php`
- `agent/config/agent.toml.example`
- `agent/docs/INSTALLATION.md`, `agent/docs/HARDENING.md`

### Phase 4 — Ingress Gateway
- `src/Ingress/{AgentAuthenticator, AuthenticatedAgent, AgentAuthenticationException}.php`
- `src/Ingress/{EnvelopeValidator, ValidatedEnvelope, EnvelopeValidationException}.php`
- `src/Ingress/{PayloadDecryptor, DecryptedPayload, DecryptionException}.php`
- `src/Ingress/Kms/{KmsAdapter, WrappedDataKey, TenantKeyBinding, TenantKeyBindingResolver, AwsKmsAdapter, AzureKeyVaultAdapter, LocalDevKmsAdapter}.php`
- `src/Ingress/{IngressController, IngressQueue, PostgresIngressQueue}.php`
- `src/Ingress/Enrollment/{EnrollmentController, CertificateAuthorityInterface, IssuedCertificate}.php`
- `migrations/saas/002_agent_registrations.sql`
- `migrations/saas/003_ingress_queue.sql`
- `migrations/saas/004_enrollment_tokens.sql`

### Phase 5 — SaaS-Side Normalization and Reconciliation
- `src/Connectors/Normalization/{SdcRecord, IdentityResolution, NormalizationResult, IdentityResolver, RecordNormalizer, IngressWorker}.php`
- `src/Logging/AuditLogger.php`
- `src/Repositories/{IdentityRepository, AccountRepository, EntitlementGrantRepository, IdentityMatchRulesRepository, AccessMatrixRepository}.php`
- `src/Services/Saas/{ReconciliationService, ReconciliationRunSummary}.php` (new SaaS implementation under `App\Services\Saas` namespace; pilot's `src/Services/ReconciliationService.php` left intact)
- `migrations/saas/005_identity_account_entitlement.sql`
- `migrations/saas/006_tenant_settings.sql`
- `migrations/saas/007_ingress_dead_letter.sql`

### Phase 6 — Org-Level View
- `src/Org/{OrgContext, OrgContextProvider, CrossTenantQueryService}.php`
- `src/Org/OrgAggregations/DriftSummary.php`
- `src/Controllers/OrgDashboardController.php`
- `templates/org/dashboard.php`
- `migrations/saas/008_org_membership.sql`
- `docs/architecture/cross-tenant-view.md`

### Phase 7 — Documentation Pass and Threat Model
- `docs/architecture.md` (rewritten Connector Framework section)
- This document
- `docs/architecture/threat-model.md`
- `docs/architecture/operational-runbook.md`
- `docs/governance-model.md` (Multi-Tenant Considerations section appended)
- `docs/product-boundaries.md` (Multi-Tenant Boundaries section appended)

**Approved By:** Bryan Kichler  
**Date:** May 10, 2026

## 9. V1 Foundation Closure

**Added 5/12/2026**

V1 foundation work is complete. The persistent SDC envelope ingestion 
foundation is built, all four boundaries are wired, the production 
composition ships durable substrates on four-PDO partitioning, and every 
named acceptance invariant has both production-code enforcement and 
behavioral-harness coverage. Charter mandate is covered per the 
Completion Assessment.

Authoritative closure record: `docs/V1_COMPLETE.md`.

Post-v1 hardening is a **separate workstream**, not a continuation of v1. 
It includes KMS-backed integrity key custody, live-Postgres PD coverage, 
substrate-level encryption at rest, row-level security policies, and 
SQLite substrate restoration. These items are listed as deferred in 
`/v1/INVARIANTS.md` and will be planned after a deliberate pause.

The pilot codebase remains unchanged throughout v1 development and 
continues to serve the existing single-tenant deployment.

---

**Approved By:** Bryan Kichler  
**Date:** [today]
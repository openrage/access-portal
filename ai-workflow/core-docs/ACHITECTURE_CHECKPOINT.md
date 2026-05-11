# Throughline – Architecture Checkpoint & Migration Plan
**Date:** May 10, 2026  
**Version:** 1.1  
**Status:** Pilot Launch + Major Architecture Overhaul Starting

## 1. Current Decision on Migration Philosophy
- We will **not** handicap or constrain the new architecture design to make migration easier.
- The new system will be built clean, modern, and future-proof.
- Migration from the current pilot will be handled **after** the new architecture is complete using separate export/conversion scripts.
- Because this is our own property, data retention is **not critical** during the transition. Leadership understands this is an evolving tool.

## 2. Current State (Single-Tenant Version)
- Fully functional single-tenant application
- Core data: Employees (including custom fields and job code history), Access Matrix, HR Requests, Audit Log
- Running successfully for one property

## 3. Target Future Architecture (Multi-Tenant SaaS)
- True multi-tenancy with strong tenant isolation
- Corporate/Org-level view across tenants
- Universal Connector Agent architecture (on-prem/hybrid)
- Standardized, sanitized, encrypted data contract
- Modern authentication (Clerk + OAuth + MFA)
- SaaS-ready security (encryption at rest & transit, etc.)

## 4. Pilot Launch Plan
We will launch the current single-tenant version as the official pilot (across multiple properties) while simultaneously building the new architecture in a separate development environment.

## 5. Migration Approach (Post-Overhaul)
- After the new multi-tenant system is stable, we will create dedicated **export scripts** from the old system and **import/conversion scripts** for the new system.
- Main data to migrate: Employees, Access Matrix, Requests, Audit Log.
- Migration will be treated as a separate project, not a design constraint on the new architecture.

## 6. Next Immediate Steps
1. Create separate dev/staging environment
2. Rebuild connector engine as universal agent-based framework (using Opus) — **DESIGNED** (2026-05-10). See [`docs/architecture.md`](architecture.md) and [`docs/architecture/connector-contract-v1.md`](architecture/connector-contract-v1.md). Implementation artifacts catalogued in Section 8.
3. Restructure core for multi-tenancy + org view
4. Implement modern authentication
5. Add SaaS-ready security
6. Build migration tooling only after new architecture is complete

---

**Approved By:** Bryan Kichler  
**Date:** May 10, 2026

---

Would you like me to commit this updated checkpoint document to the repo right now?

Once that’s done, we can immediately move to **Step 1**: spinning up a clean separate development environment.

Or if you prefer, we can jump straight to drafting the big Opus prompt for the new universal Connector Agent framework.

What would you like to do next?

7. Dev Environment Temporary Configuration
**Added May 10, 2026**

- Dev site runs on port 8080 over HTTP
- Uses separate session cookie name (`KCCPORTALSESSID_DEV`) to prevent conflict with production
- Secure cookie flag is disabled only on dev
- This is a **temporary** development convenience only
- Will be removed / replaced when we implement proper HTTPS on dev or move to full multi-tenant architecture

## 8. Architecture Design Complete (Phases 1–6)
**Added May 10, 2026**

The new SaaS architecture is fully designed and documented. The artifacts
below were produced across six phases. Implementation review, integration
testing, and the pre-onboarding security checklist (see
[`docs/architecture/threat-model.md`](architecture/threat-model.md)) remain
before any production tenant is onboarded. The pilot codebase
(`src/Connectors/`, `modules/`, `templates/`, and pilot
`src/Services/ReconciliationService.php`) is unchanged and continues to
serve the existing single-tenant deployment.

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
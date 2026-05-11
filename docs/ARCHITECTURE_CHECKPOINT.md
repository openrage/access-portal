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

**Approved By:** Bryan Kichler  
**Date:** May 10, 2026
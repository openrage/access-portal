# Governance Model & Product Philosophy

**Last Updated:** April 2026  
**Owner:** Bryan Kichler

## Core Purpose
This system provides **independent access governance** for complex environments with legacy systems, imperfect HR data, and high compliance requirements. It was built by an operator to solve real daily pain — not to become another HRIS.

## Fundamental Governance Principle

**HRIS = Source of Truth for Identity & Employment Status**  
**This System = Source of Truth for Access Rights & Entitlements**

We deliberately maintain separation of duties. This creates stronger controls and better audit outcomes.

- HRIS tells us **who** a person is and **what their status** is.
- This system decides **what access** they are approved to have and enforces it.

## Product Boundaries

### In Scope (Primary Focus)
- Configurable HR-triggered governance flows (Joiner, Mover, Leaver, and custom events)
- Dynamic Access Matrices
- Reconciliation across any system (modern or legacy)
- Connector framework (API → Database → CSV/file)
- Access certification campaigns
- Drift detection and alerting
- Audit evidence packages and compliance reporting
- Segregation of Duties (SoD) rules
- Governance-focused modules

### Out of Scope (Do Not Build)
- Core HRIS functionality (full employee records, self-service portals, etc.)
- **Performance / Employee Evaluations** — Even if a module feels easy, this belongs in HRIS or a dedicated performance tool.
- Time & attendance / scheduling
- Payroll (never)
- Discipline, reprimands, or corrective action tracking
- Document management (beyond access-related artifacts)

**Rule of Thumb:** If the feature primarily serves HR processes rather than access governance and compliance, it is out of scope.

## Handling Feature Temptation

**Example: Employee Evaluations**  
Yes, we could easily turn the ugly spreadsheet into a module.  
**We will not do this.**  
It would pull us into HR territory, increase liability, and dilute our core value proposition. If evaluations are needed, pull the final rating or status from HRIS via connector — do not build the evaluation workflow here.

## Decision Framework
Before adding any new feature, ask:
1. Does this strengthen access governance, reconciliation, or audit readiness?
2. Does this keep HRIS as the identity source of truth?
3. Would this make us compete with dedicated HRIS tools?
4. Can this be handled via a connector + simple module instead?

If the answer to #3 is yes → Reject or deprioritize heavily.

## Multi-Tenant Considerations

The new SaaS architecture extends this governance model to multiple
tenants without changing it. The governing principles below hold at
every tenant, independently:

### HRIS-per-tenant remains the source of truth for identity

Every tenant brings its own HRIS (or HRIS-equivalent). The SaaS does
not host identity records on behalf of tenants. The tenant's HRIS
tells the SaaS who a person is and what their employment status is;
the SaaS decides what access that person should have within that
tenant. There is no shared identity directory across tenants and no
central employee table.

If a corporate parent operates across many tenants and wants a
unified people view, the answer is **out of scope for this system**.
That parent should run an HRIS that consolidates across business
units; the SaaS continues to read from each tenant's HRIS.

### The SaaS Portal remains the source of truth for entitlements

Per tenant, the SaaS owns the access matrix, the reconciliation
results, and the entitlement-grant history. Each tenant's data lives
in tenant-scoped tables (`identities`, `accounts`,
`entitlement_grants`, `reconciliation_results`, etc.) protected by
PostgreSQL Row-Level Security per
[`docs/architecture/tenant-isolation.md`](architecture/tenant-isolation.md).

Decisions are not aggregated across tenants. A "ghost access" finding
in tenant A is not influenced by tenant B's matrix. A reconciliation
campaign run for tenant A reads only tenant A's data.

### Out-of-scope items still apply per tenant

The "Out of Scope" list above is enforced **per tenant**, not just
globally. We do not build payroll for tenant A even if tenant B has
asked for it. We do not store performance evaluations even when the
data is technically tenant-scoped. The temptation to make exceptions
"because it's just one tenant" is the temptation we deliberately
reject.

This is the multi-tenant restatement of the existing rule of thumb:
if a feature primarily serves HR processes rather than access
governance and compliance, it remains out of scope — at every
tenant.

### What multi-tenancy adds, not what it changes

Multi-tenancy adds operational and security obligations:

- Strict tenant isolation in the data path (three layers; see
  `tenant-isolation.md`).
- A hard trust boundary between on-prem Agents and the SaaS via
  the SDC contract (see
  [`docs/architecture/connector-contract-v1.md`](architecture/connector-contract-v1.md)).
- Cross-tenant org-level views as fan-out, never as single SQL
  statements (see
  [`docs/architecture/cross-tenant-view.md`](architecture/cross-tenant-view.md)).
- A per-tenant pre-onboarding security checklist (see
  [`docs/architecture/threat-model.md`](architecture/threat-model.md)).

It does not relax any prior product or governance boundary.

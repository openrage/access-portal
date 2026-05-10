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
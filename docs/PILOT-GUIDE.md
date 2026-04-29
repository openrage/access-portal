# KCC Access Portal — Pilot Guide

**Version:** 1.0  
**Last Updated:** April 2026  
**Owner:** Bryan Kichler

---

## What Is the KCC Access Portal?

The KCC Access Portal is an **access governance and compliance system** for Kansas Crossing Casino. It manages the full lifecycle of employee access rights — from first day to last — using HR events as triggers and Active Directory as the enforcement layer.

It is **not** an HRIS. It does not replace UKG, Kronos, or any core HR system. It sits between HR and IT to ensure that:

- New employees get the right access on day one
- Transfers receive updated access matching their new role
- Terminated employees have access removed within the compliance window
- Every action is logged with an immutable audit trail

---

## Pilot Goals

| Goal | Success Criterion |
|------|-------------------|
| HR can submit New Hire, Transfer, Termination, and Rehire requests without IT involvement | HR team completes first week without calling IT for form help |
| IT receives structured access requests via email and portal | Zero missed requests during pilot |
| Compliance dashboard shows termination SLA status in real time | All terminations visible within 2 hours of submission |
| Audit trail is exportable for compliance review | Admin can export full audit log covering pilot period |
| Ghost/orphan access identified via reconciliation | At least one reconciliation run completed and reviewed |

---

## Pilot Participants

| Role | Who | Responsibilities |
|------|-----|-----------------|
| **Admin** | IT / Portal Admin | Setup, AD sync, connector runs, reconciliation |
| **HR Users** | HR team members | New Hire, Transfer, Termination, Rehire submissions |
| **Reports** | Management / Compliance | Read-only access to reports and dashboards |

---

## Getting Started

### Step 1 — Log In

Navigate to the portal URL in your browser. Log in with your **Windows AD credentials** (same username and password you use to log into your computer).

> Your access level is determined automatically by your AD group membership. You do not need a separate portal account.

### Step 2 — Understand Your Dashboard

After login, you land on the **Dashboard** which shows:

- Recent HR activity summary
- Pending IT actions requiring response
- Compliance status indicators
- Quick-action links for your role

### Step 3 — Key Workflows by Role

**HR Users** — see [HR-QUICKSTART.md](HR-QUICKSTART.md)  
**IT / Admin Users** — see [IT-QUICKSTART.md](IT-QUICKSTART.md)  
**Role details** — see [USER-ROLES.md](USER-ROLES.md)

---

## Core Concepts

### HR Events → Access Changes
Every HR action in the portal triggers a structured notification to IT. IT uses the portal to acknowledge and log what was done (access granted, access removed, accounts created, etc.).

### Compliance Windows
- **Termination:** IT has **72 hours** from the termination effective date to remove access. After that, the request is flagged Out of Compliance.
- **Never Started:** If HR marks a new hire as Never Started, IT has **72 hours** to revoke any pre-provisioned access.

These windows are visible on the Compliance Dashboard at `/reports/compliance`.

### Access Control Matrix
The Access Control Matrix links **Job Codes** to **Systems**. When a new hire or transfer is submitted, the portal knows which systems they should have access to based on their job code(s). This matrix is maintained by the portal admin.

### Audit Trail
Every action — HR submissions, IT responses, admin changes — is recorded with a timestamp, user, and human-readable summary. This trail is exportable for audits and compliance evidence packages.

---

## URL Reference

| Page | URL | Access |
|------|-----|--------|
| Dashboard | `/` | All |
| New Hire Form | `/hr/new-hire` | HR, Admin |
| Transfer Form | `/hr/transfer` | HR, Admin |
| Termination Form | `/hr/termination` | HR, Admin |
| Rehire Form | `/hr/rehire` | HR, Admin |
| Audit Log | `/hr/audit-log` | HR, Admin |
| Compliance Dashboard | `/reports/compliance` | All |
| Ghost Access Report | `/reports/ghost-access` | Admin, Reports |
| Reconciliation | `/admin/reconciliation` | Admin |
| Access Matrix | `/admin/access-matrix` | Admin |
| User Management | `/admin/users` | Admin |
| Connectors | `/admin/connectors` | Admin |

---

## Pilot Feedback

During the pilot, please record issues and questions as they come up. Key things to flag:

- [ ] Anything confusing about the UI or workflow
- [ ] Missing access (wrong role assignment)
- [ ] Compliance window times that need adjustment
- [ ] Systems or job codes missing from the Access Matrix
- [ ] Email notifications that are unclear or misdirected

Contact the portal admin with any issues. All feedback will be reviewed before general rollout.

---

## Related Documentation

- [INSTALLATION.md](INSTALLATION.md) — Server setup and deployment
- [CONFIGURATION.md](CONFIGURATION.md) — All configurable settings
- [USER-ROLES.md](USER-ROLES.md) — Role permissions reference
- [HR-QUICKSTART.md](HR-QUICKSTART.md) — HR user quick guide
- [IT-QUICKSTART.md](IT-QUICKSTART.md) — IT user quick guide

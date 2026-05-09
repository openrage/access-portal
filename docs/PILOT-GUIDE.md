# KCC Access Portal — Pilot Guide

**Version:** 2.2  
**Last Updated:** April 2026  
**Owner:** Bryan Kichler  
**Pilot Duration:** 4–6 weeks

---

## What Is the KCC Access Portal?

The KCC Access Portal is an **access governance and compliance system** that bridges the gap between HR events and actual system access.

It is **not** an HRIS. It works alongside your existing HR system by:

- Receiving structured HR events (New Hire, Transfer, Termination, Rehire, Leave of Absence)
- Telling IT exactly what access to provision or revoke, based on the Access Control Matrix
- Tracking IT's actions with timestamps and compliance SLA windows
- Importing actual access data from real systems and surfacing drift, ghost accounts, and mismatches
- Firing compliance alerts automatically when thresholds are breached
- Producing exportable audit evidence for regulators and auditors

---

## What's New for the Pilot

The portal entered the pilot with a final round of polish:

- **Configurable email notifications** — every notification template (subject, body, recipients) is editable in the UI at `/admin/email-notifications`. No code or config edits required.
- **Multi-template per event** — one event (e.g., New Hire) can simultaneously send a detailed mail to Helpdesk and a one-line summary to Management, each with its own template and recipient list.
- **Module-defined email events** — modules (like Leave Management) register their own events, which appear in the same admin UI alongside core HR events.
- **Leave of Absence module** — full LOA governance workflow with system-by-system suspension/restore checklist and audit trail.
- **Polished UI/UX** — refined navigation, dashboard widgets, compliance badges, and consistent stat-card layout across reports.
- **Configurable debug logging** — admins can enable/disable verbose logging per environment via `config/debug.php`.

---

## Pilot Goals & Success Criteria

| Goal | Success Measure |
|------|-----------------|
| All HR events go through the portal | 100% of New Hire / Transfer / Termination / Rehire / LOA requests submitted via portal during pilot |
| IT receives clear, actionable notifications | Zero missed or ambiguous requests; templates approved by HR + IT |
| Termination compliance | All terminations completed (or documented) within 72-hour SLA |
| Reconciliation value proven | Minimum 4 full reconciliation runs completed with issues reviewed and actioned |
| Alert system in use | Alerts reviewed and acknowledged within 24 hours of generation |
| User adoption | HR and IT both report the portal is equal to or better than the previous process |
| Audit readiness | Full audit log exportable and understandable by a third party |

---

## Pilot Scope

**In Scope During Pilot**
- New Hire, Transfer, Termination, Rehire workflows
- Leave of Absence (LOA) governance via the Leave Management module
- IT Action Logging against each request
- Access Control Matrix (Job Code → System)
- Connector imports and Reconciliation
- Compliance Dashboard and 72-hour SLA tracking
- Compliance Alerting (Ghost Access, Overdue Terminations, Recon Drift)
- Configurable email notification system (multi-template, multi-recipient, admin-managed)
- Reporting Suite (Executive Summary, HR Activity, Turnover, Ghost Access, Audit Trail, Leave History) with Chart.js visual summaries
- Scheduled report exports via `bin/export-reports.php` (cron-ready)
- Full audit logging of all actions

**Out of Scope During Pilot**
- Performance evaluations (not an HRIS function — out of scope permanently)
- Discipline or corrective action tracking (out of scope permanently)
- Access Certification campaigns (planned future feature)
- Segregation of Duties rules engine (planned future feature)

---

## Pilot Participants

| Role | Team | Responsibilities During Pilot |
|------|------|-------------------------------|
| **Admin** | IT / Portal Admin | System configuration, matrix maintenance, connectors, reconciliation, alert monitoring, email template management |
| **HR Users** | HR Department | Submit all workforce events through the portal |
| **Reports** | Compliance / Management | Review reports, compliance dashboard, alert history |

---

## How the System Works — A Walkthrough

### 1. HR Submits a Request

HR navigates to the portal (Top Nav → HR) and submits a New Hire, Transfer, Termination, Rehire, or LOA event. The form captures employee details and job codes. Job codes are the link to the Access Control Matrix.

### 2. IT Is Notified by Email

Immediately after submission, the portal renders the appropriate email event from its admin-managed templates and sends one email per configured **template group** for that event. By default each event ships with a single "Helpdesk" template addressed to the helpdesk inbox; admins can add additional groups (e.g., Management, Compliance) at `/admin/email-notifications`.

A typical Helpdesk email contains:
- Employee name and badge number
- Request type and effective date
- The specific systems IT needs to act on (derived from job codes × Access Control Matrix)
- A direct link to the portal request

### 3. IT Logs Their Actions

IT opens the request in the portal, performs access changes in the real systems, then logs each action back in the portal:
- **Grant** — access provisioned
- **Revoke / Remove** — access removed
- **Note** — narrative note with no system change
- **System Note** — per-system status update

When all systems are handled, IT marks the request **Complete**.

### 4. Compliance Is Tracked Automatically

For terminations, the portal starts a **72-hour compliance clock** at the effective date. If the request is not marked complete within that window, it is automatically flagged **Out of Compliance**. The same 72-hour window applies to Never Started new hires.

Monitor compliance at **Reports → Ghost Compliance Dashboard** (`/reports/compliance`).

### 5. Connectors Import Actual Access Data

Nightly (or manually), connectors pull real account data from Active Directory, CMP, PKMS, and SDS into the portal's staging area. This raw data is never mixed with the HR-managed People table.

### 6. Reconciliation Detects Drift

Run **Reconciliation** (`/admin/reconciliation → Run Reconciliation`) to compare:
- **Expected access** — what the Access Control Matrix says each person should have given their job codes
- **Actual access** — what the connectors actually found

Results are classified as: Correct, Ghost Access, Missing Access, Extra Access, or Orphan Account.

#### Reviewing Reconciliation Results

| Finding | What It Means | Action |
|---------|--------------|--------|
| **Ghost Access** | Terminated person still has active accounts | Revoke immediately |
| **Missing Access** | Person should have access they don't | Provision or investigate |
| **Extra Access** | Person has access beyond their job code entitlements | Revoke or justify |
| **Orphan Account** | Account with no matching employee | Investigate — may be a ghost or service account |

For each result, you can:
- **Link** it to a person (resolves orphan accounts)
- **Mark as Service Account** (removes from active ghost list)
- **Leave it** for the next run if under active investigation

### 7. Alerts Fire Automatically

The alerting system monitors for compliance conditions and generates alerts when thresholds are breached:

| Alert Type | Trigger | Severity |
|------------|---------|----------|
| Ghost Access | Any terminated person with active connector accounts | Critical |
| Overdue Termination | Any request in Out of Compliance status | Critical |
| High Reconciliation Drift | Ghost % exceeds 10% in any source system | Warning |
| Never-Started New Hires | Any request in Never-Started status | Warning |
| High Manual Interventions | Manual links exceed threshold in 30-day window | Info |

Admins see unread alert counts in the nav badge and dashboard. Each alert can be **Acknowledged** once reviewed. Run detection manually at `/admin/alerts → Run Detection`, or configure a cron job for automatic nightly detection.

### 8. Leave of Absence Governance

Use the Leave Management module (HR → Leave of Absence) when an employee is going on leave and access should be **suspended** during that time. The module:
- Records who is on leave, the leave type, and the access action (Suspend / Revoke / No Change)
- Pulls the affected systems from the Access Matrix automatically
- Provides a per-system suspension and restoration checklist for IT
- Sends a configurable LOA email at submission and a separate "return" email when the employee comes back
- Closes the event with a full audit trail when access is restored

Leave Management is the canonical reference module — its email events appear at `/admin/email-notifications` alongside core HR events and are admin-editable.

---

## Week-by-Week Pilot Plan

### Week 0 — Preparation (Before Go-Live)
- [ ] Validate and complete the Access Control Matrix (all job codes mapped to correct systems)
- [ ] Run initial connector imports for all four systems
- [ ] Run baseline reconciliation — review and document initial findings
- [ ] Review every email event at `/admin/email-notifications` — confirm subjects, bodies, and recipients per template group
- [ ] Configure alert recipients in `config/alerts.php`
- [ ] Run alert detection — acknowledge pre-existing baseline alerts
- [ ] Send a test submission of each HR action and confirm the helpdesk receives the corresponding email
- [ ] HR & IT training session (45–60 minutes, use Quickstart guides)

### Week 1 — Go-Live
- [ ] All HR events submitted through portal (no parallel process except documented backup)
- [ ] IT logs all actions in the portal
- [ ] Daily check-in (10 minutes): any process friction? Email issues? Missing matrix entries?
- [ ] Run reconciliation at least twice this week
- [ ] Check and acknowledge alerts daily

### Weeks 2–3 — Stabilization
- [ ] Reduce check-ins to 3× per week
- [ ] Focus on SLA adherence (72-hour termination window)
- [ ] Review reconciliation results — begin resolving ghost accounts
- [ ] Tune email templates if recipients request wording or recipient changes (no deploys needed)
- [ ] Export the Audit Trail and verify it is understandable
- [ ] Gather feedback: what feels slow, missing, or confusing?

### Weeks 4–6 — Normal Operation
- [ ] Full normal operation without admin supervision
- [ ] Final reconciliation review — what percentage of findings have been resolved?
- [ ] Export compliance reports for review
- [ ] Gather final stakeholder feedback
- [ ] Decision: broader rollout or additional iteration?

---

## Pilot Checklist — Admin (IT)

**Pre-Pilot**
- [ ] All systems added to `/admin/systems`
- [ ] All job codes added to `/admin/job-codes`
- [ ] Access Control Matrix complete at `/admin/access-matrix`
- [ ] All four connectors configured and run successfully at `/admin/connectors`
- [ ] AD Group → Role mappings verified at `/admin/ad-sync`
- [ ] Email events reviewed at `/admin/email-notifications` — defaults seeded, recipients confirmed
- [ ] Helpdesk email confirmed working (submit a test request, verify email received)
- [ ] Alert recipients configured in `config/alerts.php`
- [ ] Leave Management module visible at `/m/leave-management` (loaded automatically on first boot)

**Ongoing (Weekly)**
- [ ] Run connectors (or confirm cron is running)
- [ ] Run reconciliation and review new findings
- [ ] Check alerts at `/admin/alerts` — acknowledge reviewed items
- [ ] Review Compliance Dashboard at `/reports/compliance`
- [ ] Review Executive Summary at `/reports/executive` — share with management
- [ ] Export HR Compliance report and share with management
- [ ] Confirm `bin/export-reports.php` cron is running and files are landing in `storage/reports/`

---

## Pilot Checklist — HR

**Pre-Pilot**
- [ ] Can log into the portal with Windows credentials
- [ ] Can submit a New Hire (test submission)
- [ ] Can find an employee in the People directory
- [ ] Knows where to find the Terminated People list (`/hr/terminated-people`)
- [ ] Knows where to submit an LOA (`/m/leave-management/new`)

**Ongoing**
- [ ] Every new hire submitted through portal before or on start date
- [ ] Every termination submitted on the effective date
- [ ] Every transfer submitted as soon as the role change is confirmed
- [ ] Every leave of absence submitted before the leave start date
- [ ] Never Started flagged in the portal on the day HR learns of it

---

## Risks & Known Limitations

- **Matrix accuracy is everything.** Reconciliation results are only as good as the Access Control Matrix. Expect some initial cleanup.
- **Connector imports must run before reconciliation.** Stale connector data means stale results. Run connectors at least nightly.
- **Alert dedup window is 24 hours by default.** A condition that resolves and recurs within the same day will not generate a second alert until the first is acknowledged.
- **Email defaults are seeded only on first boot.** After admin edits, redeploys never overwrite live templates — but a fresh database starts from the bundled defaults again.
- **This is a live system.** Do not use production badge numbers or employee data for testing in the production environment.

---

## Providing Feedback

Honest feedback improves the system. We want to know:
- What feels slow, confusing, or missing?
- What is working better than before?
- Are there workflows you wish the portal handled differently?
- Are the email templates clear, or do they need rewording?

**Feedback channels:**
1. Reply to the weekly pilot check-in email
2. Message Bryan Kichler directly
3. Note it in the portal request comments (admin can review)

---

## Support During Pilot

- **Primary Contact:** Bryan Kichler
- **Urgent issues** (termination not triggering notification, email not sending): contact immediately — do not wait for the next check-in
- **Backup process:** The old manual process may be used as fallback **during Week 1 only**, and only if documented

---

## Related Documents

- [HR-QUICKSTART.md](HR-QUICKSTART.md) — Step-by-step guide for HR staff
- [IT-QUICKSTART.md](IT-QUICKSTART.md) — Step-by-step guide for IT staff / admins
- [USER-ROLES.md](USER-ROLES.md) — Role permissions reference
- [governance-model.md](governance-model.md) — Product philosophy and scope boundaries
- [TROUBLESHOOTING.md](TROUBLESHOOTING.md) — CLI log commands, debug logging, and common issue diagnostics
- [CONFIGURATION.md](CONFIGURATION.md) — Config file reference
- [architecture.md](architecture.md) — System architecture and Module Engine overview
- [../modules/README.md](../modules/README.md) — Module authoring guide

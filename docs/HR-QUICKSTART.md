# KCC Access Portal — HR Quick Start Guide

**Version:** 2.5  
**Last Updated:** May 2026  
**Role:** HR Staff

---

## Logging In

1. Open your browser and navigate to the portal URL
2. Enter your **Windows username** (e.g., `jsmith`) and your **Windows password**
3. Click **Log In**

> You use the same credentials as your computer login — no separate portal password.

If you see **"Access Denied,"** contact IT. Your account may not be in the HR portal group yet.

---

## Your Dashboard

After login, your dashboard shows:

- **Active Employee count** — total people currently marked active
- **Recent HR Activity** — your recent submissions with their current status
- **Module widgets** — quick stats for any installed modules (e.g., Leave of Absence)
- **Quick links** — New Hire, People Directory, All HR Requests

The top navigation gives you access to **HR**, **Reports**, and (if you have admin rights) **Admin**.

---

## Submitting a New Hire

Use this when a **new employee is starting for the first time**.

**Navigation:** Top menu → HR → New Hire

### What You'll Fill In

| Field | Notes |
|-------|-------|
| First Name / Last Name | As it appears in your HRIS |
| Badge Number | Physical badge number — must be unique, 4–6 digits |
| Prox Card Number | Optional; must be unique if provided |
| Employee Type | Regular, Seasonal, Contractor, Temporary, etc. |
| Department | Select from the list |
| Start Date | Official first day of employment |
| Job Code(s) | Select 1–3; these determine exactly what IT will provision |
| Notes for IT | Optional — include anything IT needs to know |

### What Happens After You Submit

1. The portal records the request with status **Submitted**
2. IT (and any additional configured recipients — e.g., Management) receive an email immediately, listing the employee, start date, and the exact systems to provision (based on job codes)
3. IT logs their provisioning actions in the portal
4. Status changes to **In Progress** once IT starts, then **Complete** when done

> Email content and the recipient list for each event are admin-configurable. If a notification needs to go to additional people, ask your portal admin to add a template group at `/admin/email-notifications` — no code change required.

---

## Submitting a Transfer

Use this when an **existing employee changes roles, departments, or job codes**.

**Navigation:** Top menu → HR → Transfer *(accessible from the HR dropdown)*

1. Search for the employee by name or badge number
2. Select them — the form pre-fills with their current information
3. Update their **job codes** (add new access, remove old access)
4. Update their **department**, **title**, or **prox card** if those changed
5. Add any notes for IT explaining the change
6. Submit

> A transfer notifies IT of both what access to **remove** (old job codes) and what to **add** (new job codes). IT handles both sides.

---

## Submitting a Termination

Use this when an **employee is leaving** — voluntary resignation, retirement, involuntary termination, or any other separation.

**Navigation:** Top menu → HR → Termination *(accessible from the HR dropdown)*

1. Search for the active employee
2. Set the **effective date** (their last day)
3. Select the termination reason
4. Add any notes for IT
5. Submit

### The 72-Hour Compliance Clock

The moment you submit a termination, a **72-hour compliance window** starts (measured from the effective date). IT must log all access removals and mark the request Complete within that window.

- If the 72-hour window passes without completion, the request is automatically flagged **Out of Compliance**
- You can monitor status on the **Compliance Dashboard** (Reports → Ghost Compliance Dashboard)
- If you see Out of Compliance entries, follow up with IT immediately and reference the request ID

> **Important:** Submit terminations on or before the effective date — not days later. Late submissions reduce IT's compliance window.

---

## Never Started — When a New Hire Doesn't Show Up

If a new hire never arrives for their first day, you need to flag them so IT can revoke any pre-provisioned access.

1. Go to **HR → HR Requests** and find the new hire request
2. Open the request detail by clicking on it
3. Click **Mark as Never Started**
4. IT is notified and has 72 hours to revoke any access that was already granted

Do this as soon as you know the employee will not be starting. Do not wait.

---

## Submitting a Rehire

Use this when a **previously terminated employee is returning**.

**Navigation:** Top menu → HR → Terminated *(then click Rehire)*

1. Go to **Terminated People** (`/hr/terminated-people`)
2. Find the employee (search by name or badge number)
3. Click **Rehire** next to their name
4. The form pre-fills with their previous information — review and update as needed
5. Set their new **start date** and **job codes** (these may differ from before)
6. Update their **prox card** if it changed
7. Submit

> The system reuses the employee's original badge number. Do **not** issue a new badge number for a rehire — this prevents duplicate records and confusion in access systems.

---

## Leave of Absence (LOA)

Use this when an employee is going on leave and their system access needs to be suspended or revoked during that time.

> **Governance scope:** This module tracks *access impact* only — it does not manage leave balances, accruals, or scheduling. Those live in your HRIS. Use this when you need an audit trail showing that access was properly suspended during a leave and restored on return.

**Navigation:** Top menu → HR → Leave of Absence, or go directly to `/m/leave-management`

---

### Creating a New LOA Event

1. Go to **HR → Leave of Absence → New LOA Event**
2. **Step 1 — Look Up Employee:** enter the employee's badge number and click **Look Up Employee**
   - The portal confirms the employee's name and employment status
   - It also shows which systems will be affected (pulled from the Access Matrix based on the employee's current job codes)
3. **Step 2 — Leave Details:** fill in:

| Field | Notes |
|-------|-------|
| Leave Type | Medical, FMLA, Parental, Military, Personal, or Other |
| Access Action | **Suspend** (recommended — preserves entitlements for easy restore), **Revoke** (for indefinite leave), or **No Change** (short-term or remote-eligible roles) |
| Leave Start Date | First day of leave |
| Expected Return Date | Optional — leave blank if unknown |
| Notes | Internal context: HR contact, manager, reason for governance event |

4. Click **Submit LOA Event** — the event is created and the configured LOA email is sent to the helpdesk (and any additional configured groups)

---

### LOA Workflow

| Status | Meaning | Action Required |
|--------|---------|-----------------|
| **Submitted** | Event recorded — access action pending IT confirmation | IT works the suspension checklist; HR confirms once access is suspended |
| **On Leave** | Employee is currently on leave, access suspended | Record Return when employee comes back |
| **Returned** | Employee returned — access should be restored | No action needed; event is closed |
| **Cancelled** | Event cancelled before leave began | — |

**To confirm leave has started:** once you have verified access has been suspended in the affected systems, open the event and click **Confirm Leave Started**. The audit trail records who confirmed and when.

**To record a return:** click **Record Return**, enter the actual return date, and confirm. This closes the event and triggers the configured return email so IT can restore access.

---

### Viewing Active and Past LOA Events

| View | URL | What It Shows |
|------|-----|---------------|
| Active Events | `/m/leave-management` | Pending, Approved, and On Leave events with stat cards |
| Full History | `/m/leave-management/history` | All events, filterable and exportable |

The history view supports filtering by status, leave type, date range, and free-text search. Use **Export CSV** to pull data for audits or compliance reviews.

---

## Working with Data Tables

People, HR Requests, Terminated Employees, and Leave History all load **every
matching record in one shot** (no pagination), then let you slice them in the
browser:

- **Global filter** — toolbar above the table; matches anywhere in the row.
  Type to filter, click the **×** to clear; **Esc** also clears.
- **Per-column filter** — slim "Filter…" input under each header; matches
  only that column. Per-column filters compose with the global one (AND).
- **Click any header** to sort ascending; click again for descending.
  Sort arrows (▲ / ▼) show the current sort.
- **Search position** — global search and per-column filters both persist
  for the session, so navigating away and back keeps your view.

This is the same UX everywhere a `data-table` appears, including admin lists
and the reconciliation grid.

---

## Finding and Reviewing Requests

**All HR Requests:** Top menu → HR → HR Requests

The full list loads at once. Use the toolbar search to narrow by anything
visible (name, badge, type, status, submitter), or use a per-column filter to
target one field. Click headers to sort by ID, effective date, IT deadline,
etc.

Click any request to open its **detail view**, which shows:
- All the submitted employee details
- The full IT action log — every system-level action IT has taken, with timestamps and the person who logged it
- Any notes added by HR or IT

---

## Understanding Request Statuses

| Status | Meaning |
|--------|---------|
| **Submitted** | HR done; IT notified and has not yet started |
| **In Progress** | IT has logged at least one action; work underway |
| **Complete** | IT has finished and marked the request done |
| **Out of Compliance** | 72-hour termination window passed without IT completion |
| **Never Started** | You flagged this new hire as a no-show; IT revocation pending |
| **Cancelled** | Request voided by admin |

---

## Reporting

**Navigation:** Top menu → Reports

### Reports Available to HR

| Report | What It Shows | Path |
|--------|--------------|------|
| **Executive Summary** | One-page KPI dashboard with charts — headcount, turnover, compliance, ghost accounts | `/reports/executive` |
| HR Activity | Counts, monthly trend chart, and details of all HR requests | `/reports/hr-activity` |
| Employee Movement | Filterable list of all hires, transfers, terminations; date quick-picks (30d / 90d / YTD) | `/reports/employee-movement` |
| Turnover | Hires vs. terminations by period and department with monthly bar chart | `/reports/turnover` |
| Service Anniversaries | Upcoming and milestone anniversaries — covers BOTH employees with HR-submitted hire history and employees seeded via the bulk roster import | `/reports/anniversaries` |
| HR Compliance | SLA status, missing data, out-of-compliance requests | `/reports/hr-compliance` |
| **Leave History** | All LOA governance events — access suspensions, approvals, and returns | `/m/leave-management/history` |
| Audit Trail | Complete log of every action in the portal | `/reports/audit-trail` |
| Ghost Compliance Dashboard | Terminated employees still with active access | `/reports/compliance` |

All reports have an **Export CSV** button. Exports include a metadata header (report name, filters applied, generated date, exported by).

**Start with the Executive Summary** (`/reports/executive` or Reports → Executive Summary in the top nav) for a quick read on the current state of the workforce and compliance before drilling into individual reports.

### HR Compliance Report — Tabs Explained

| Tab | What You See |
|-----|-------------|
| Out of Compliance | Terminations past the 72-hour IT window |
| Never Started | New hires flagged as no-shows, revocation pending |
| Pending | All requests with no IT completion yet |
| No Job Codes | Active employees with no job codes assigned |
| No Prox Card | Active employees with no prox card on file |
| No Department | Active employees not assigned to a department |

---

## Exporting Data

Every major list and report has an **Export CSV** button. Use it to pull data into Excel for internal reporting, audits, or compliance reviews.

Key exports:
- **People list** — full active employee roster (`/people/export`)
- **HR Compliance report** — per-tab exports for each compliance category
- **Audit Trail** — complete, filterable record of all portal actions
- **Turnover report** — by period and by department
- **Leave History** — all LOA events
- **Scheduled exports** — IT can configure `bin/export-reports.php` to run nightly and deposit CSVs in `storage/reports/` automatically (see IT Quick Start)

---

## Frequently Asked Questions

**Q: I submitted a termination but the status is still "Submitted." Is that normal?**  
A: Yes. "Submitted" means HR has completed their part and IT has been notified. It changes to "In Progress" once IT logs their first action, and to "Complete" when they finish.

**Q: The employee I'm trying to terminate or transfer isn't showing up in the search.**  
A: Only **active** employees appear in the termination and transfer search. Check the Terminated People list if you think they may have already been terminated. If they should be active, contact the portal admin.

**Q: I made a mistake on a submission — can I edit it?**  
A: Submissions cannot be edited after saving (this preserves the audit trail). Contact the portal admin to add a correction note or cancel the request if it hasn't been actioned yet. Then re-submit with the correct information.

**Q: Can I see what access IT actually granted or removed?**  
A: Yes. Open the request detail and scroll to the **IT Actions** section. Every action IT logs — grant, revoke, note — appears there with a timestamp and the person who logged it.

**Q: How do I know if a termination is at risk of going out of compliance?**  
A: Check **Reports → HR Compliance** (the "Pending" and "Out of Compliance" tabs) or the **Compliance Dashboard** (`/reports/compliance`). Out of Compliance entries show how many hours past the deadline the request is.

**Q: A rehired employee says they can't get into a system. What do I do?**  
A: Check the rehire request in the portal. If IT has marked it complete but the employee still lacks access, contact IT and reference the request ID. The issue is in the actual system provisioning, not the portal record.

**Q: The email I received looks wrong / is missing a recipient.**  
A: Email subjects, bodies, and recipient lists are admin-managed at `/admin/email-notifications`. Ask your portal admin to update the template group — changes take effect immediately, no deploy needed.

**Q: Do I need to submit an LOA event for every leave?**  
A: Submit one when there is an access governance consequence — i.e., the employee should not have access to systems during their leave. For very short leaves (a day or two) or roles where remote access is expected, the **No Access Change** option records the governance decision without requiring IT action.

**Q: When I record a return in the LOA module, does access get automatically restored?**  
A: No. Recording the return closes the governance event and triggers the configured return email to IT. You (or IT) must still restore access in the actual systems. For **Suspend** events, the employee's entitlements are preserved in the Access Matrix — IT re-provisions from the same job code mappings. For **Revoke** events, submit a new request (e.g., a Transfer or note in the LOA detail) to re-establish the correct access.

**Q: The employee's affected systems list on the LOA form is empty. Why?**  
A: The system pulls affected systems from the Access Matrix based on the employee's current job code assignments. If the list is empty, the employee may not have any active job code → system mappings. You can still submit the LOA event — contact IT to verify access separately.

---

## Getting Help

Contact your portal admin with:
- Your username
- The employee name and request type
- The portal Request ID (visible in the request detail URL)
- A brief description of the problem

**For urgent compliance issues** (e.g., a termination is Out of Compliance): contact IT directly and reference the portal Request ID. Do not wait for email.

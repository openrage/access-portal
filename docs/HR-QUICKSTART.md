# KCC Access Portal — HR Quick Start Guide

**Version:** 1.0  
**Last Updated:** April 2026

---

## Logging In

1. Open your browser and navigate to the portal URL
2. Enter your **Windows username** (e.g., `jsmith`) and your **Windows password**
3. Click **Log In**

> You use the same credentials as your computer login. There is no separate portal password.

If you see "Access Denied," contact IT — your account may not be assigned to the HR portal group yet.

---

## Your Dashboard

After login, your dashboard shows:

- **Recent activity** — your recent HR submissions
- **Pending IT actions** — requests waiting for IT to confirm access changes
- **Compliance alerts** — any requests approaching or past the SLA window

---

## New Hire

Use this when a **new employee is starting**.

**Path:** Top navigation → HR → New Hire (or go to `/hr/new-hire`)

### What You'll Fill In

| Field | Notes |
|-------|-------|
| First Name / Last Name | As it appears in your HRIS |
| Badge Number | Physical badge number — must be unique |
| Prox Card Number | Must be unique if provided |
| Employee Type | Regular, Seasonal, Contractor, etc. |
| Department | Select from the dropdown |
| Hire Date | Official start date |
| Job Code(s) | Select all that apply — these drive what systems IT provisions |

### After Submission

- IT receives an email notification automatically
- The request appears in the portal with status **Submitted**
- IT logs their access provisioning actions against the request
- When complete, status changes to **Complete**

---

## Transfer

Use this when an **existing employee changes roles, departments, or job codes**.

**Path:** HR → Transfer (or `/hr/transfer`)

1. Search for the employee by name or badge number
2. Select them from the results
3. Update their job codes — add new ones, remove old ones
4. Update prox card if it changed
5. Add any notes for IT
6. Submit

> A transfer does not create a new employee record. It updates the existing one and notifies IT of what access needs to change.

---

## Termination

Use this when an **employee is leaving** (voluntary, involuntary, retirement, etc.).

**Path:** HR → Termination (or `/hr/termination`)

1. Search for and select the active employee
2. Set the **effective date** (the last day of employment)
3. Select the termination type
4. Submit

### What Happens Next

- IT is notified immediately
- The **72-hour compliance clock starts** from the effective date
- IT must confirm access removal within 72 hours or the request is flagged Out of Compliance
- You can track status on the **Compliance Dashboard** (`/reports/compliance`)

### Never Started

If a new hire never shows up for their first day:

1. Find their request in the HR requests list
2. Click **Mark as Never Started**
3. IT is notified to revoke any pre-provisioned access (72-hour window applies)

---

## Rehire

Use this when a **previously terminated employee is returning**.

**Path:** HR → Terminated (or `/hr/terminated-people`)

1. Go to **Terminated People** (`/hr/terminated-people`) to find the employee
2. Click **Rehire** next to their name
3. The form pre-fills with their previous information
4. Update prox card and job codes as needed for the new role
5. Set the new hire date
6. Submit

> The system reuses the employee's original badge number to prevent duplicate badge conflicts.

---

## Reviewing Requests

**All HR requests** are visible at the HR dashboard. You can filter by:

- Status (Submitted, In Progress, Complete, Out of Compliance)
- Type (New Hire, Transfer, Termination, Rehire)
- Date range
- Employee name

Click any request to see the full detail view, including IT's logged actions and timestamps.

---

## Exporting Data

Most lists and reports have a **Export CSV** button. Use this to pull data into Excel for reporting or audits.

Key exports:
- **People list** — full active employee list with hire dates
- **Audit Log** — complete record of all HR actions
- **Compliance report** — termination SLA status

---

## Compliance Dashboard

**Path:** Reports → Compliance Dashboard (`/reports/compliance`)

This shows you:

| Status | Meaning |
|--------|---------|
| In Progress | IT is working on it, within the 72-hour window |
| Complete | Access removed, IT confirmed |
| Out of Compliance | 72-hour window passed without IT confirmation |
| Never Started | HR flagged; IT revocation pending |

> If you see Out of Compliance entries, follow up with IT immediately.

---

## Frequently Asked Questions

**Q: I submitted a termination but the status is still "Submitted" — is that normal?**  
A: Yes. "Submitted" means HR has completed their part and IT has been notified. Once IT begins working it changes to "In Progress," and to "Complete" when done.

**Q: The employee I'm trying to transfer isn't showing up in the search.**  
A: They may be inactive or terminated. Check the Terminated People list. If they should be active, contact the portal admin.

**Q: I made a mistake on a submission — can I edit it?**  
A: Submissions cannot be edited after saving (to preserve the audit trail). Contact the portal admin to add a correction note or void the request if necessary.

**Q: Can I see what access IT actually granted or removed?**  
A: Yes — click on the request and scroll to the **IT Actions** section. Each action IT logs is shown with a timestamp and description.

---

## Getting Help

Contact your portal admin with:
- Your username
- The employee name and request type
- A brief description of the issue

For urgent compliance issues (e.g., a termination out of compliance), contact IT directly and reference the portal request ID.

# KCC Access Portal — IT Quick Start Guide

**Version:** 1.0  
**Last Updated:** April 2026

---

## Overview

As an IT user with the `admin` role, you use the portal to:

1. Receive structured HR event notifications (New Hire, Transfer, Termination, Rehire)
2. Log the access changes you make in response to those events
3. Monitor compliance status for termination SLA windows
4. Run connectors and reconciliation to detect drift and ghost access
5. Maintain the Access Control Matrix, job codes, departments, and systems

---

## Logging In

Navigate to the portal URL and log in with your Windows credentials. As an admin, you have access to everything.

---

## Responding to HR Requests

### How You Get Notified

Every time HR submits a New Hire, Transfer, Termination, or Rehire, the portal sends an email to `helpdesk@kansascrossingcasino.com`. The email contains:

- Employee name and badge number
- Request type and effective date
- Job codes (which drive expected system access per the Access Control Matrix)
- A direct link to the request in the portal

### Processing a Request

1. Click the link in the email, or go to the portal dashboard and find the request
2. Review the details and the **Expected Systems** section (derived from job codes + Access Control Matrix)
3. Make the access changes in the actual systems (AD, CMP, PKMS, SDS, etc.)
4. Return to the portal and **log each action** you took:
   - Click **Log Action** on the request
   - Select the system, action type (Grant, Revoke, Modify, etc.), and enter notes
5. When all access changes are complete, mark the request **Complete**

### Bulk Actions

For requests affecting multiple systems, use **Bulk Log System Actions** to record several system changes in one step.

---

## Compliance SLA Monitoring

### Termination Window

When HR submits a termination, a **72-hour clock** starts from the effective date. You must mark the request complete within that window.

**Compliance Dashboard:** `/reports/compliance`

| Status | Meaning |
|--------|---------|
| In Progress | Clock is running — you have time remaining |
| Complete | Done, within window — compliant |
| Out of Compliance | Clock expired before completion — escalate and document |

> Check the Compliance Dashboard at the start and end of each shift. Out of Compliance entries require immediate attention and documentation.

### Never Started

When HR marks a new hire as Never Started, a separate 72-hour window opens. Revoke any pre-provisioned access and log it against the request.

---

## Access Control Matrix

The Access Control Matrix maps **Job Codes → Systems**. This tells the portal (and IT) which systems each job code should have access to.

**Manage at:** `/admin/access-matrix` or `/admin/edit-access-matrix`

### Keep It Current

The matrix is only as useful as its accuracy. When a new system is deployed or a job code's access requirements change:

1. Go to `/admin/systems` and add the system if it's new
2. Go to `/admin/access-matrix` and update the mappings
3. Re-run reconciliation to see the impact

---

## Connectors

Connectors import raw access data from external systems for reconciliation comparison.

**Manage at:** `/admin/connectors`

| Connector | What It Imports |
|-----------|-----------------|
| ActiveDirectory | AD user accounts and group memberships |
| CMP | Casino Management Platform users |
| PKMS | Physical key management system users |
| SDS | Surveillance system users |

### Running a Connector

1. Go to `/admin/connectors`
2. Click the connector name
3. Click **Run Now**
4. Review the run log for errors or warnings
5. After a successful import, review new imports at `/admin/connector-imports`

### Scheduling Connector Runs

Configure a cron job on the server to run connectors automatically:

```bash
# Example: run ActiveDirectory connector nightly at 2am
0 2 * * * www-data php /var/www/access-portal/bin/run-connector.php ActiveDirectory
```

---

## Reconciliation

Reconciliation compares:

- **Expected access** — what the Access Control Matrix says a person should have (based on their job codes)
- **Actual access** — what the connectors found in real systems

**Run at:** `/admin/reconciliation` → **Run Reconciliation**

### Reading Results

| Issue Type | Meaning | Action |
|------------|---------|--------|
| Missing Access | Person should have access but doesn't | Provision it or investigate |
| Extra Access | Person has access they shouldn't | Revoke it or link it to a legitimate reason |
| Orphan Account | Account exists with no matching employee | Review — likely ghost access |

### Linking Results

When you review a reconciliation result and determine it's expected (e.g., a shared service account), click **Mark as Service Account** or **Link** it to the appropriate person. This removes it from the active issue list for future runs.

### Ghost Access Report

`/reports/ghost-access` — shows accounts found by connectors that have no match in the portal people database. These are your highest-risk items. Review and action promptly.

---

## Managing Job Codes, Departments, and Systems

| Task | Where |
|------|-------|
| Add / edit job codes | `/admin/job-codes` |
| Add / edit departments | `/admin/departments` |
| Add / edit systems | `/admin/systems` |
| Update access matrix | `/admin/access-matrix` |
| Manage custom fields on people records | `/admin/custom-fields` |

---

## User & Role Management

### Adding a New Portal User

**Option 1 (Preferred):** Add the user to the appropriate AD group in Active Directory. They can log in immediately.

- `WebAdmins` → `admin` role
- `WebHRUsers` → `hr` role
- `WebMktUsers` → `reports` role

**Option 2 (Override):** Create a portal user record at `/admin/users` → **New User**.

### AD Group Role Mappings

For flexible role assignment without editing config files, go to `/admin/users` → **AD Group Role Mappings** and add group DN → role pairs.

---

## Audit Log

Every action in the portal — HR submissions, IT logs, admin changes — is recorded in the audit log.

- **View:** `/hr/audit-log`
- **Export:** `/hr/audit-log/export` (CSV, full history)
- **Report view:** `/reports/audit-trail` (filterable, exportable)

The audit log is append-only and cannot be edited or deleted through the portal UI.

---

## Running Database Migrations

After a code update, always run migrations before restarting:

```bash
cd /var/www/access-portal
php bin/migrate.php
```

This is safe to run multiple times — already-applied migrations are skipped.

---

## Health Checks

| Check | URL | Expected |
|-------|-----|---------|
| App alive | `/health` | `200 OK` |
| Database connected | `/dbcheck` | `200 OK` |

If `/dbcheck` fails, check PostgreSQL is running and the credentials in `config/database.php` are correct.

---

## Common Issues

**Problem:** Users log in but get "Access Denied"  
**Fix:** Verify they are in one of the three AD role groups. Check the LDAP service account can query group memberships (`php bin/test-ad.php` if available, or check AD directly).

**Problem:** Helpdesk emails are not arriving  
**Fix:** Check the SMTP relay (`config/email.php`). Verify the relay at `10.65.200.25:25` is reachable from the web server. Review `logs/` for mail errors.

**Problem:** Reconciliation shows many false positives  
**Fix:** The Access Control Matrix may be incomplete. Review job code → system mappings and add missing relationships. Also map AD groups to systems at `/admin/connector-mappings` for accurate comparison.

**Problem:** Compliance clock is wrong  
**Fix:** Check `config/compliance.php`. Verify server time zone matches your expected timezone (`date_default_timezone_set` in `php.ini` or the app bootstrap).

---

## Getting Help

For portal issues, contact the portal admin (Bryan Kichler) with:
- The affected URL
- The error message or unexpected behavior
- The username and approximate time
- Any relevant request IDs

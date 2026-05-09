# KCC Access Portal — User Roles & Permissions

**Version:** 1.4  
**Last Updated:** April 2026

---

## Overview

Portal roles are assigned automatically based on Active Directory group membership. There are no separate portal passwords — users log in with their existing Windows credentials.

Role assignment happens at login. If a user's AD group membership changes, the change takes effect on their next login.

---

## Role Summary

| Role | AD Group | Primary Users |
|------|----------|---------------|
| `admin` | `WebAdmins` | IT administrators, portal operators |
| `hr` | `WebHRUsers` | HR specialists, HR managers |
| `reports` | `WebMktUsers` | Management, compliance, auditors |
| *(no group)* | N/A | Access denied — login redirected |

---

## Role: `admin`

Full access to all portal functionality.

### HR Workflows
- Submit New Hire, Transfer, Termination, Rehire requests
- View all HR requests and their history
- Mark IT actions as complete
- Mark requests Out of Compliance
- Mark new hires as Never Started

### Administration
- Manage Job Codes (`/admin/job-codes`)
- Manage Departments (`/admin/departments`)
- Manage Systems (`/admin/systems`)
- Edit Access Control Matrix (`/admin/access-matrix`)
- Manage Custom Fields (`/admin/custom-fields`)
- Configure and run Connectors (`/admin/connectors`)
- Manage Connector Group → System Mappings (`/admin/connector-mappings`)
- Run Reconciliation (`/admin/reconciliation`)
- Link/unlink reconciliation results
- Mark accounts as service accounts
- Manage Portal Users (`/admin/users`)
- Manage AD Group → Role Mappings (`/admin/ad-sync`)
- Manage Email Events, Templates, and Recipients (`/admin/email-notifications`) — including module-defined events
- Manage Alerts (`/admin/alerts`) — view, acknowledge, run detection

### Reports
- Access all reports and export all data
- **Executive Summary Dashboard** (`/reports/executive`)
- Compliance Dashboard
- Ghost Access Report
- Reconciliation Report
- Audit Trail Report
- All HR reports (turnover, anniversaries, HR activity, employee movement)
- Leave History (`/m/leave-management/history`)

### Audit Log
- View and export full audit log (`/hr/audit-log`)

---

## Role: `hr`

Focused on day-to-day HR workflow operations.

### HR Workflows
- Submit New Hire requests (`/hr/new-hire`)
- Submit Transfer requests (`/hr/transfer`)
- Submit Termination requests (`/hr/termination`)
- Submit Rehire requests (`/hr/rehire`)
- View terminated employees list (`/hr/terminated-people`)
- Log IT action completions on requests
- Mark new hires as Never Started
- View request history and details

### Leave Management (LOA Module)
- Submit LOA events (`/m/leave-management/new`)
- Confirm leave started and cancel LOA events
- Record employee returns
- View active LOA dashboard (`/m/leave-management`)
- View full LOA history and export (`/m/leave-management/history`)

### Reports
All HR reports and compliance dashboards are available to the `hr` role:
- **Executive Summary Dashboard** (`/reports/executive`)
- HR Activity Report (`/reports/hr-activity`)
- Employee Movement Report (`/reports/employee-movement`)
- Turnover Report (`/reports/turnover`)
- Service Anniversaries (`/reports/anniversaries`)
- HR Compliance Report (`/reports/hr-compliance`)
- Leave History Report (`/m/leave-management/history`)
- Ghost Compliance Dashboard (`/reports/compliance`)
- Audit Trail Report (`/reports/audit-trail`)
- Audit Log — view only (`/hr/audit-log`)

### Not Available to HR
- Admin configuration pages
- Access Control Matrix editing
- Connector management
- Reconciliation engine
- User and role management
- Email notification template management
- Ghost access report

---

## Role: `reports`

Read-only access to reporting and dashboards. No ability to submit or modify data.

### Reports Available
- **Executive Summary Dashboard** (`/reports/executive`)
- Turnover Report (`/reports/turnover`)
- Anniversaries Report (`/reports/anniversaries`)
- HR Activity Report (`/reports/hr-activity`)
- Employee Movement Report (`/reports/employee-movement`)
- HR Compliance Report (`/reports/hr-compliance`)
- Reconciliation Report (`/reports/reconciliation`)
- Ghost Access Report (`/reports/ghost-access`)
- Access Matrix Report (`/reports/access-matrix`)
- Audit Trail Report (`/reports/audit-trail`)
- Compliance Dashboard (`/reports/compliance`)

### CSV Exports
All reports include a CSV export button available to the `reports` role.

### Not Available to Reports Role
- Any HR workflow submission
- Any admin configuration (including email notifications)
- Audit log viewer (full audit log — use Audit Trail report instead)

---

## Module Role Gating

Modules declare a `requires_role` in their `module.json`. Module menu items, dashboard widgets, and report cards are filtered against this role automatically. Module routes must additionally enforce role checks in their handlers (typically with `requireHrOrAdmin()`).

| Module | Required Role |
|--------|---------------|
| Leave Management | `hr` (admins also have access via role precedence) |

---

## Multi-Role Users

A user can belong to multiple AD groups. If a user is in both `WebAdmins` and `WebHRUsers`, they receive the highest-privilege matching role (`admin`).

Role precedence (highest to lowest):

1. `admin`
2. `hr`
3. `reports`

---

## Adding a User to the Portal

### Via AD Group (Standard Method)

1. Open Active Directory Users and Computers (ADUC)
2. Find the user's account
3. Add them to the appropriate AD group:
   - `WebAdmins` → admin access
   - `WebHRUsers` → HR access
   - `WebMktUsers` → reports-only access
4. The user can log in immediately after group replication

### Via Portal Override (Admin Only)

For testing or exceptions, an admin can create a portal-local user override:

1. Go to `/admin/users` → **New User**
2. Enter the user's AD username (without domain suffix)
3. Select the role
4. Save

Portal user records override AD-group-based role assignment for that account.

---

## Removing Portal Access

Remove the user from their AD group in ADUC. Their next login attempt will be denied. Active sessions expire based on the session timeout (default: PHP session lifetime).

To immediately invalidate an active session, the admin must clear server-side session storage or ask the user to log out.

---

## AD Group → Role Mappings (Advanced)

For environments with many AD groups, admins can define flexible mappings in the portal without editing `config/ad.php`:

1. Go to `/admin/ad-sync` → **AD Group Role Mappings**
2. Enter the full AD group DN and select the target portal role
3. Save

This is useful when delegating access to specific operational groups (e.g., mapping a Compliance team's existing AD group to the `reports` role).

---

## Audit of Role Changes

All portal user record changes and AD sync events are recorded in `ad_sync_log` and visible in the Audit Trail Report at `/reports/audit-trail`.

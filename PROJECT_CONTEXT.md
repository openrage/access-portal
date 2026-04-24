# KCC Access Portal - Project Context

## Core Information
- PHP 8.3+ with `strict_types=1`
- PostgreSQL database
- Custom lightweight Router + Response + Flash system
- Controllers extend `BaseController`
- Repository pattern
- Full audit logging

## Major Features Completed
- New Hire, Transfer, Termination, Rehire workflows
- CSRF protection on all forms
- Field-level validation with error display and form repopulation
- BaseController architecture (reduced duplication)
- Access Control Matrix (Systems ↔ Job Codes) with admin management
- Audit Logging + Viewer page (`/hr/audit-log`)
- Search + Pagination on all major lists
- CSV Export (with Hire Date on People)
- Email notifications to helpdesk after HR actions
- Clean, consistent navigation with HR and Admin dropdowns

## Important Patterns
- Always extend `BaseController`
- Use `$this->render()`, `$this->checkCsrfToken()`, `$this->logAction()`
- Use validation helpers from BaseController
- Log all HR actions
- After significant features, update documentation
- User session now includes `displayname`
- Welcome messages should use `$user['displayname']`

## Current Phase
**Phase 2 & 3** — Largely Complete

**Next Priorities**:
- Reporting Dashboard
- Further UI/UX polish
- Email formatting refinements for helpdesk

When asking for help, specify:
- Current file
- Specific task
- "Follow existing patterns strictly"

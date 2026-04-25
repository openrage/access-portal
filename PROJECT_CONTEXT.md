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
- **Reconciliation Engine**: Person-centric access reconciliation using Access Control Matrix as source of truth
  - Compares HR job codes against actual AD access via group-to-system mappings
  - Flags missing/extra access issues with confidence scoring
  - Admin UI with filtering, search, and detailed issue reporting
  - Import-time system mapping for accurate comparisons
  - Connector group mappings management with duplicate prevention

## Important Patterns
- Always extend `BaseController`
- Use `$this->render()`, `$this->checkCsrfToken()`, `$this->logAction()`
- Use validation helpers from BaseController
- Log all HR actions
- After significant features, update documentation
- User session now includes `displayname`
- Welcome messages should use `$user['displayname']`
- Reconciliation uses Access Control Matrix as authoritative source for expected access
- Person-centric processing: for each person → job codes → expected systems → compare with actual

## Current Phase
**Phase 2 & 3** — Complete

**Reconciliation Engine** — Complete
- Person-centric reconciliation with Access Control Matrix as source of truth
- Import-time AD group to system mapping
- Comprehensive admin UI with issue filtering and reporting
- Audit logging for all reconciliation and mapping changes

**Next Priorities**:
- Reporting Dashboard
- Further UI/UX polish
- Email formatting refinements for helpdesk

When asking for help, specify:
- Current file
- Specific task
- "Follow existing patterns strictly"

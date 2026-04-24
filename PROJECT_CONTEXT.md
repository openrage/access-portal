# KCC Access Portal - Project Context

## Core Information
- **Project Name**: KCC Access Portal
- **Purpose**: Secure HR workflow portal for New Hire, Transfer, Termination, and Rehire
- **Tech Stack**: PHP 8.3+ with `strict_types=1`, PostgreSQL, Custom lightweight Router + Response + Flash system
- **Authentication**: Active Directory (AD groups → roles: hr, admin, etc.)

## Current Architecture
- Controllers extend `BaseController` (`src/Controllers/BaseController.php`)
- Repository pattern in `src/Repositories/`
- Templates in `templates/` with shared layout (`layout/header.php`, `footer.php`)
- Clean navigation with HR and Admin dropdowns
- Full audit logging

## Major Features Completed
- **HR Workflows**: New Hire, Transfer, Termination, **Rehire**
- **Security**: CSRF protection on all forms, field-level validation + form repopulation
- **Architecture**: BaseController refactor (reduced duplication)
- **Logging**: Full audit logging + viewer page (`/hr/audit-log`)
- **Usability**: Search + Pagination on all major lists
- **Export**: CSV export on HR Requests, People, and Audit Log
- **Access Control**: Complete Access Matrix (Systems ↔ Job Codes) with admin management
- **Notifications**: Email notifications to helpdesk after every HR action

## Important Patterns to Follow
- Always extend `BaseController`
- Use `$this->render('template-name', $data)`
- Use `$this->checkCsrfToken('/redirect-url')`
- Use validation helpers from BaseController
- Log actions with `$this->logAction('action_name', $details)`
- Use permission helpers (`requireHr()`, `requireAdmin()`, etc.)
- After major features, update README.md and PROJECT_CONTEXT.md

## Current Phase
**Phase 2 & 3** — Largely Complete  
**Next Priorities**: Reporting Dashboard, Mobile Polish, Email Formatting Refinements

When asking for help, always include:
- Current file
- Specific task
- "Follow existing patterns strictly"

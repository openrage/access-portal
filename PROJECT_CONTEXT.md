# KCC Access Portal - Project Context

## Core Information
- PHP 8.3+ with strict_types
- PostgreSQL database
- Custom lightweight Router + Response + Flash system
- Active Directory authentication (groups → roles: hr, admin, etc.)

## Current Architecture
- Controllers extend `BaseController` (`src/Controllers/BaseController.php`)
- Repository pattern in `src/Repositories/`
- Templates in `templates/` with shared layout
- Audit logging for all HR actions

## Key Features Completed
- CSRF protection on all forms
- Field-level validation + form repopulation
- BaseController (common logic)
- Audit Logging + Viewer (`/hr/audit-log`)

## Important Patterns
- Use `$this->render('template', $data)`
- Use `$this->checkCsrfToken('/redirect-url')`
- Use validation helpers from BaseController
- Log actions using `$this->logAction('action_name', $details)`
- Pass `'errors'` and `'old'` to templates on validation failure

## Current Phase
**Phase 2: Security & Reliability** → Mostly Complete  
**Next Focus**: Rehire workflow and Phase 3 features

When asking for help, always specify:
- Current file
- Clear task
- "Follow existing patterns strictly"
EOF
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
- **New Hire workflow** (`/hr/new-hire`)
- **Transfer workflow** (`/hr/transfer`)
- **Termination workflow** (`/hr/termination`)
- **Rehire workflow** (`/hr/rehire`, `/hr/terminated-people`)

## Important Patterns
- Use `$this->render('template', $data)`
- Use `$this->checkCsrfToken('/redirect-url')`
- Use validation helpers from BaseController
- Log actions using `$this->logAction('action_name', $details)`
- Pass `'errors'` and `'old'` to templates on validation failure

## Rehire Workflow Details
**Routes**: `/hr/terminated-people`, `/hr/rehire`, `/hr/rehire-submit` (POST)

**Key Implementation Points**:
1. Badge number is **reused** - no duplicate badge numbers created
2. Uses `PersonRepository::upsertActive()` with same badge to reactivate
3. Shows employee's **previous positions** from `PersonJobCodeRepository` for reference
4. For terminated employees, position query includes end_date records (SQL CASE in `listByStatusWithPositions()`)
5. Creates HR request with `request_type = 'rehire'`
6. Full transaction with commit/rollback on error

**Files Modified/Created**:
- `src/Controllers/HrController.php`: `terminatedPeople()`, `rehireForm()`, `rehireSubmit()` methods
- `templates/hr/rehire.php`: Form with pre-filled person data and previous positions reference
- `templates/hr/terminated-people.php`: Table of terminated employees with Rehire buttons
- `src/Repositories/PersonRepository.php`: Updated `listByStatusWithPositions()` to show terminated positions
- `public/index.php`: Added routes for terminated-people and rehire endpoints
- `public/assets/app.css`: Added `.btn-rehire` styling (matches Transfer button)
- `templates/people/index.php`: Added link to terminated employees list

## Current Phase
**Phase 3: Core Features** → **COMPLETE** ✓  
All HR workflows (New Hire, Transfer, Termination, Rehire) implemented with full CSRF, validation, and audit logging.

**Next Focus**: Phase 4 features (pagination, search/filter, export, reporting)

When asking for help, always specify:
- Current file
- Clear task
- "Follow existing patterns strictly"
EOF
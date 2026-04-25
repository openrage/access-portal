# KCC Access Portal

A secure, database-backed HR workflow portal for **New Hire**, **Transfer**, **Termination**, and **Rehire** processes.

## Overall Goal

- Authenticate users via **Active Directory** (AD groups → portal roles: `hr`, `admin`, etc.)
- Store all HR requests in **PostgreSQL** with full audit trail
- Maintain a **current-state People model** to support complex access control operations
- Eventually support reporting, evidence trails, and access reconciliation

## Current Status

The application has been successfully refactored into a clean, maintainable structure:
- MVC-style architecture with `BaseController`
- Modern, consistent UI with shared layout and professional styling
- Full support for New Hire, Transfer, Termination, and Rehire workflows
- CSRF protection, field-level validation, and audit logging

## Key Features

- Active Directory authentication with role-based access
- Dashboard with summary statistics
- Full HR workflows with validation and CSRF protection
- Access Control Matrix (Systems linked to Job Codes)
- **New Hire**: Onboard new employees with badge, prox card, and job codes
- **Transfer**: Update employee positions and prox card details
- **Termination**: Safely terminate employees and archive their positions
- **Rehire**: Reactivate terminated employees with original badge numbers and updated details
- Comprehensive audit logging (`/hr/audit-log`)
- Clean form validation with error display and form repopulation
- Terminated employees list with rehire actions
- Search, pagination, and CSV export on major lists
- Email notifications to helpdesk after every HR action

## Development Roadmap

### Phase 1: Foundation (Completed)
- [x] Refactor to Controllers + Templates + BaseController
- [x] Modern UI styling and layout
- [x] Dashboard with key metrics
- [x] Flash message system

### Phase 2: Security & Reliability (Mostly Complete)
- [x] CSRF protection on all forms
- [x] Field-level validation with specific error messages
- [x] BaseController refactor (reduced duplication)
- [x] Audit logging for all HR actions + viewer page (`/hr/audit-log`)

### Phase 3: Core Features (Complete)
- [x] Implement **Rehire** workflow
- [x] Pagination and search/filter on lists
- [x] Export functionality (CSV/PDF)
- [x] Access Control Matrix
- [x] Email notifications to helpdesk
- [x] Role-based access control improvements
- [ ] Basic reporting dashboard

### Phase 4: Advanced / Nice-to-have
- [ ] Mobile responsiveness enhancements
- [ ] Advanced reporting and reconciliation tools

## Technical Architecture Overview

- **Routing**: Custom lightweight Router in `src/Http/Router.php`
- **Controllers**: Extend `BaseController` (in `src/Controllers/`)
- **Views**: PHP templates in `templates/` with shared `layout/header.php` and `footer.php`
- **Data Access**: Repository pattern in `src/Repositories/`
- **Database**: PostgreSQL via PDO
- **Security**: CSRF protection, role checks, audit logging
- **Connector Framework**: Self-contained connectors in `src/Connectors/`, discovered automatically and manageable from `/admin/connectors`

## Connector Framework

The connector framework is built for easy third-party integration. Each connector lives inside its own folder below `src/Connectors/` and includes:

- `Connector` code implementing `App\Connectors\ConnectorInterface`
- `config.php` with default values and admin schema
- `README.md` with connector-specific documentation
- `migrations/` for connector-specific SQL
Connectors import raw discoveries into a staging table (`connector_imports`) so the master `people` table remains HR-managed and reconciliation-ready.
### Adding a new connector

1. Create a folder under `src/Connectors/YourConnector/`.
2. Add `YourConnectorConnector.php` implementing `App\Connectors\ConnectorInterface`.
3. Add `config.php` with `default` values and `schema` fields.
4. Add connector migrations under `src/Connectors/YourConnector/migrations/`.
5. Run `php bin/migrate.php` to apply the new connector SQL.
6. Configure and run from `/admin/connectors`.

### How the manager works

- `ConnectorManager` scans `src/Connectors/*` for valid connector folders.
- `ConnectorConfigRepository` persists connector settings.
- `ConnectorRunRepository` stores history for manual or scheduled runs.
- Connector execution is audit-logged and surfaced in the admin UI.

## HR Workflows

### New Hire (`/hr/new-hire`)
- Create a new employee record with badge number, prox card, name, and initial job codes
- Sets employee status to **active**
- Creates HR request of type `new_hire`

### Transfer (`/hr/transfer`)
- Update an active employee's job codes, prox card, or other details
- Tracks which positions are being added/removed
- Maintains full audit trail of position changes
- Creates HR request of type `transfer`

### Termination (`/hr/termination`)
- Terminate an active employee
- Automatically ends all active job code assignments with effective date
- Sets employee status to **terminated**
- Creates HR request of type `termination`

### Rehire (`/hr/rehire`)
- Reactivate a previously terminated employee
- Reuses original badge number (prevents duplicate badge numbers)
- Updates prox card and job codes as needed
- Shows employee's previous positions for reference
- Sets employee status back to **active**
- Creates HR request of type `rehire`
- Access terminated employees list via `/hr/terminated-people`

**Directory Structure**
public/                 # Web root (only index.php exposed)
src/
├── Controllers/        # HrController, AuthController, BaseController, etc.
├── Http/               # Router, Response, Flash
├── Repositories/       # Data access layer
├── Security/           # Session management
├── Views/              # Template renderer
├── Database/           # Connection
└── ...
templates/              # All view files
migrations/             # Numbered SQL migrations
config/                 # Configuration


## Prompts for LLM / Copilot

**Base Context Prompt (use at the start of new sessions):**
You are helping build the KCC Access Portal.Project Context:PHP 8.3+ with declare(strict_types=1)
PostgreSQL database
Custom lightweight Router + Response + Flash system
Controllers extend BaseController in src/Controllers/
Templates in templates/ using layout/header.php and layout/footer.php
Full audit logging and email notifications
Access Matrix for Systems  Job Codes
Use $this->render(), $this->checkCsrfToken(), and validation helpers from BaseController
Audit logging via $this->logAction()

Current file: [filename]
Task: [your task]Follow existing patterns strictly. Keep code clean, secure, and maintainable.
After major features, update documentation.

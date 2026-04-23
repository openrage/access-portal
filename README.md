# KCC Access Portal

## Overall Goal

Build a secure, DB-backed HR workflow portal for **New Hire / Transfer / Termination / Rehire** with the following core requirements:

- Authenticate users via **Active Directory** (AD groups → portal roles: `hr`, `admin`, etc.)
- Store all HR requests in **PostgreSQL** with proper audit-friendly retention
- Maintain a **current-state People model** to support access control operations:
  - **Transfer**: Remove from old positions + add to new positions
  - **Termination**: Remove all current positions
  - **Rehire**: Allow reuse of original badge number (terminated employees can return)
- Eventually support reporting, evidence trails, and access reconciliation

## Current Status

The application has been successfully refactored into a clean, maintainable structure:
- MVC-style architecture with Controllers and Templates
- Modern, consistent UI with shared layout and professional styling
- Dashboard with summary statistics
- Full support for New Hire, Transfer, and Termination workflows
- Flash messaging and improved UX

## Development Roadmap

### Phase 1: Foundation (Completed)
- [x] Refactor from monolithic file to Controllers + Templates
- [x] Modern UI styling and layout
- [x] Dashboard with key metrics
- [x] Flash message system
- [x] Clean People, HR Requests, and form pages

### Phase 2: Security & Reliability (Next)
- [x] Add **CSRF protection** on all forms
- [x] Field-level validation with specific error messages
- [x] BaseController refactor
- [ ] Proper error handling and user-friendly error pages
- [ ] Input sanitization and security hardening
- [ ] Logging of all HR actions (audit trail)

### Phase 3: Core Features
- [ ] Implement **Rehire** workflow
- [ ] Add pagination and search/filter on HR Requests and People lists
- [ ] Export functionality (CSV/PDF) for requests and people
- [ ] Basic reporting dashboard

### Phase 4: Advanced / Nice-to-have
- [ ] Role-based access control improvements
- [ ] Mobile responsiveness enhancements
- [ ] Dark mode support
- [ ] Email notifications for HR actions
- [ ] Advanced reporting and reconciliation tools

## Prompts for LLM / Copilot (Recommended)

When working with GitHub Copilot, Claude, or any LLM, use these context prompts at the start of new sessions:

### Base Context Prompt (use often):

Technical ArchitectureOverview
The KCC Access Portal is a lightweight PHP application following a simplified MVC pattern designed for maintainability and security.Core ComponentsRouting: Custom Router class in src/Http/Router.php that supports both closures and controller arrays ([Controller::class, 'method'])
Controllers: All business logic lives in src/Controllers/AuthController – Login, logout, AD authentication
HomeController – Dashboard and summary stats
HrController – New Hire, Transfer, Termination workflows
PersonController – People listing and actions

Views: Simple template system in src/Views/View.php using PHP files with extract() for data passing
Layout: Shared header/footer in templates/layout/ for consistent UI
Models/Repositories: Data access layer in src/Repositories/ (Person, HrRequest, JobCode, etc.)
Flash Messages: src/Http/Flash.php for user feedback after form submissions
Database: PostgreSQL with raw PDO queries through repositories
Authentication: Active Directory integration via AdAuth class + session management

Key Design DecisionsKeep it lightweight (no heavy framework like Laravel/Symfony)
Server-side rendered HTML (no frontend JS framework yet)
Strict type declarations and clean separation of concerns
PostgreSQL-specific queries where needed
All forms post to their own route for clear request handling

Directory Structure

public/                 ← Web root (only index.php exposed)
src/
├── Controllers/        ← Business logic
├── Http/               ← Router, Response, Flash
├── Views/              ← Template renderer
├── Repositories/       ← Data access
├── Database/           ← Connection
└── Security/           ← Session & AD Auth
templates/              ← All .php view files
config/                 ← Configuration files
migrations/             ← Database schema changes


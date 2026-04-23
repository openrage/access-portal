# KCC Access Portal - Project Context

## Core Information
- **Project Name**: KCC Access Portal
- **Purpose**: Secure HR workflow portal for New Hire / Transfer / Termination / Rehire processes
- **Tech Stack**: PHP 8.3+ with `declare(strict_types=1)`, PostgreSQL, Custom lightweight Router + Response + Flash system
- **Authentication**: Active Directory (AD groups map to portal roles: hr, admin, etc.)
- **Architecture**: MVC-style — Controllers handle logic, Templates render views

## Current Status (Updated)
- CSRF protection implemented on all forms
- Field-level validation with error messages and form repopulation implemented
- Clean MVC-style architecture (Controllers + Templates)

## Folder Structure (Important)
access-portal/
├── public/                 # Web root
│   ├── index.php
│   └── assets/app.css
├── src/
│   ├── Controllers/        # AuthController, HomeController, HrController, PersonController, etc.
│   ├── Http/               # Router, Response, Flash
│   ├── Repositories/
│   ├── Database/
│   ├── Security/
│   └── Views/View.php
├── templates/
│   ├── layout/             # header.php, footer.php
│   ├── home/, hr/, people/
├── config/
├── migrations/
├── composer.json
└── bin/migrate.php


## Coding Standards & Patterns
- Use strict types
- Follow existing patterns in Controllers and Templates strictly
- Use shared `layout/header.php` and `layout/footer.php`
- Use Flash messages for user feedback
- Keep code clean, secure, and maintainable

## Git Workflow
- Always work on branches: `feature/*`, `bugfix/*`, `refactor/*`
- Commit messages must follow Conventional Commits:
  - `feat:`, `fix:`, `refactor:`, `docs:`, `chore:`, `security:`
- Before committing: run `composer dump-autoload`


## Current Architecture
- **BaseController** in `src/Controllers/BaseController.php` (common logic)
- Controllers extend `BaseController` (`HrController`, `AuthController`, etc.)
- Templates in `templates/` with layout system
- Validation uses `$errors` and `$old` arrays
- CSRF protection active on all forms

## Key Patterns to Follow
- Extend `BaseController` for new controllers
- Use `$this->render('template-name', $data)`
- Use `$this->checkCsrfToken('/redirect/url')`
- Use validation helpers: `validateRequiredString()`, `validateRequiredDigits()`, etc.
- Pass `'errors' => $errors, 'old' => $old` to templates on validation failure

## Current Phase
**Phase 2: Security & Reliability** — Mostly Complete
- [x] CSRF Protection
- [x] Field-level validation + form repopulation
- [x] BaseController refactor

Next priorities: Audit logging, Rehire workflow, reporting, etc.
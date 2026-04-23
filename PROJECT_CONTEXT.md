# KCC Access Portal - Project Context

## Core Information
- **Project Name**: KCC Access Portal
- **Purpose**: Secure HR workflow portal for New Hire / Transfer / Termination / Rehire processes
- **Tech Stack**: PHP 8.3+ with `declare(strict_types=1)`, PostgreSQL, Custom lightweight Router + Response + Flash system
- **Authentication**: Active Directory (AD groups map to portal roles: hr, admin, etc.)
- **Architecture**: MVC-style — Controllers handle logic, Templates render views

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

## Current Development Phase
**Phase 2: Security & Reliability**
- Priority: Add CSRF protection on all forms
- Next: Field-level validation, proper error handling, audit logging

## How to Ask for Help
When asking for code changes:
- Specify the current file: `[filename]`
- Describe the task clearly
- Always say "follow existing patterns in the project"

Current main branch is up to date.
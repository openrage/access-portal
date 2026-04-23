# Contributing / Development Guide

## Git Workflow (GitHub Flow)

Always work on feature branches:

```bash
git checkout -b feature/csrf-protection
# or
git checkout -b bugfix/login-error
git checkout -b refactor/controller-base
Branch Naming Conventionsfeature/* – New features
bugfix/*  – Bug fixes
refactor/* – Code improvements
docs/*    – Documentation only
chore/*   – Maintenance tasks

Commit Message Convention (Conventional Commits)
feat:      New feature or functionality
fix:       Bug fix
refactor:  Code restructuring without behavior change
style:     Styling or formatting changes
docs:      Documentation updates
chore:     Maintenance / build / CI tasks
security:  Security improvements

Examples:
git commit -m "feat: add CSRF protection to new hire form"
git commit -m "fix: prevent duplicate badge numbers on rehire"
git commit -m "refactor: extract BaseController to reduce duplication"

Before Committing
composer dump-autoload
# Test major flows: Login → Dashboard → New Hire → Transfer → Termination


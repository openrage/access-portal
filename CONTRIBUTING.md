markdown

# Contributing to KCC Access Portal

Thank you for contributing to the KCC Access Portal!

## Development Setup

1. Clone the repository
2. Install dependencies:
   ```bash
   composer install

Copy and configure the config files:bash

cp config/database.example.php config/database.php
cp config/ad.example.php config/ad.php
# ... edit with your credentials

Run database migrations:bash

php bin/migrate.php

Point your web server document root to the /public directory.

Git WorkflowWe follow a simple GitHub Flow:Branch Namingfeature/*     – New features (e.g. feature/csrf-protection)
bugfix/*      – Bug fixes
refactor/*    – Code improvements without changing behavior
docs/*        – Documentation changes
chore/*       – Maintenance, dependencies, etc.

Creating a Branchbash

git checkout main
git pull origin main
git checkout -b feature/csrf-protection

Commit Message Convention (Conventional Commits)Use these prefixes:Prefix
When to use
feat:
New feature or functionality
fix:
Bug fix
refactor:
Code restructuring (no behavior change)
style:
Formatting, whitespace, missing semicolons
docs:
Documentation only changes
chore:
Maintenance, build, CI, dependencies
security:
Security improvements

Examples:bash

git commit -m "feat: add CSRF protection to new hire and transfer forms"
git commit -m "fix: prevent duplicate badge numbers on rehire"
git commit -m "refactor: extract BaseController to reduce duplication"
git commit -m "docs: update README with new setup instructions"

Before Committingbash

composer dump-autoload
# Manually test:
# - Login
# - Dashboard
# - New Hire flow
# - Transfer flow
# - Termination flow

After pushing your branch, open a Pull Request on GitHub.


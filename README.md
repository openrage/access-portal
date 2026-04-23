# KCC Access Portal

A secure, database-backed HR workflow portal for **New Hire**, **Transfer**, **Termination**, and **Rehire** processes.

### Key Features
- Active Directory authentication with role mapping (`hr`, `admin`, etc.)
- PostgreSQL backend with audit-friendly data model
- Maintains current-state "People" records to support complex HR operations
- Clean, professional UI with consistent layout and flash messaging

## Tech Stack
- **PHP 8.3+** with `strict_types`
- **PostgreSQL**
- Custom lightweight Router + Response + Flash system
- PSR-4 autoloading via Composer
- Active Directory integration

## Project Structure
access-portal/
├── public/                 # Web root (point your web server here)
│   ├── index.php
│   └── assets/app.css
├── src/
│   ├── Controllers/        # AuthController, HomeController, HrController, PersonController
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
└── composer.json


## Development Setup

1. Clone the repository
2. Install dependencies:
   ```bash
   composer install
3. Configure files in config/ (database.php, ad.php, session.php)
4. Run database migrations
  php bin/migrate.php
5. Point your web server document root to the public/ directory

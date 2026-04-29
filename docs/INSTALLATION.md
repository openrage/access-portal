# KCC Access Portal — Installation & Setup Guide

**Version:** 1.0  
**Last Updated:** April 2026

---

## Prerequisites

| Requirement | Version / Notes |
|-------------|-----------------|
| PHP | 8.3+ with `pdo_pgsql`, `ldap`, `openssl` extensions |
| PostgreSQL | 14+ |
| Web Server | Apache 2.4+ or Nginx |
| Composer | 2.x |
| PHP mail / SMTP relay | Internal relay at port 25 (no auth required) |
| Active Directory | Windows Server 2016+ with LDAP on port 389 or LDAPS on 636 |

---

## 1. Clone / Deploy the Application

```bash
cd /var/www
git clone <repository-url> access-portal
cd access-portal
composer install --no-dev --optimize-autoloader
```

Set correct ownership:

```bash
chown -R www-data:www-data /var/www/access-portal
chmod -R 755 /var/www/access-portal
chmod -R 775 /var/www/access-portal/storage
chmod -R 775 /var/www/access-portal/logs
```

---

## 2. Configure the Web Server

### Apache (Recommended)

Create `/etc/apache2/sites-available/access-portal.conf`:

```apache
<VirtualHost *:443>
    ServerName portal.kansascrossingcasino.com
    DocumentRoot /var/www/access-portal/public

    SSLEngine on
    SSLCertificateFile    /etc/ssl/certs/portal.crt
    SSLCertificateKeyFile /etc/ssl/private/portal.key

    <Directory /var/www/access-portal/public>
        AllowOverride All
        Require all granted
        Options -Indexes
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/access-portal-error.log
    CustomLog ${APACHE_LOG_DIR}/access-portal-access.log combined
</VirtualHost>

# Redirect HTTP to HTTPS
<VirtualHost *:80>
    ServerName portal.kansascrossingcasino.com
    Redirect permanent / https://portal.kansascrossingcasino.com/
</VirtualHost>
```

```bash
a2enmod rewrite ssl
a2ensite access-portal
systemctl reload apache2
```

Ensure `public/.htaccess` exists with:

```apache
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^ index.php [QSA,L]
```

### Nginx (Alternative)

```nginx
server {
    listen 443 ssl;
    server_name portal.kansascrossingcasino.com;
    root /var/www/access-portal/public;
    index index.php;

    ssl_certificate     /etc/ssl/certs/portal.crt;
    ssl_certificate_key /etc/ssl/private/portal.key;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

---

## 3. Create the PostgreSQL Database

```sql
-- Run as postgres superuser
CREATE USER portal_app WITH PASSWORD 'your-secure-password';
CREATE DATABASE access_portal OWNER portal_app;
GRANT ALL PRIVILEGES ON DATABASE access_portal TO portal_app;
```

---

## 4. Configure the Application

Copy and edit each config file in `config/`:

```bash
# Files to review and update:
config/database.php    # PostgreSQL DSN, user, password
config/ad.php          # LDAP server, base DN, role groups
config/email.php       # SMTP relay, from/to addresses
config/compliance.php  # Termination SLA window (hours)
config/session.php     # Session cookie settings
```

See [CONFIGURATION.md](CONFIGURATION.md) for all options and descriptions.

---

## 5. Run Database Migrations

```bash
cd /var/www/access-portal
php bin/migrate.php
```

This applies all numbered SQL migrations from `migrations/` in order. Running it again is safe — it skips already-applied migrations.

Verify:

```bash
# Should output "OK" with no errors
curl -s https://portal.kansascrossingcasino.com/health
```

---

## 6. Verify Active Directory Connectivity

```bash
php -r "
require 'vendor/autoload.php';
\$cfg = require 'config/ad.php';
\$conn = ldap_connect(\$cfg['ldap_url']);
ldap_set_option(\$conn, LDAP_OPT_PROTOCOL_VERSION, 3);
\$bind = @ldap_bind(\$conn, \$cfg['service_bind_dn'], \$cfg['service_bind_password']);
echo \$bind ? 'AD bind OK' : 'AD bind FAILED';
"
```

---

## 7. Verify Email

```bash
php -r "
require 'vendor/autoload.php';
require 'config/email.php';
// Send a test using PHPMailer or the app's mailer helper
echo 'Check helpdesk inbox for test message';
"
```

Or submit a test New Hire request and confirm the helpdesk email arrives.

---

## 8. Create the First Admin User

Admin access is controlled via AD group membership. Add the admin's AD account to the group mapped to the `admin` role in `config/ad.php` (`role_groups.admin`).

If you need to create a local portal user override (e.g., for testing before AD sync):

```bash
# Navigate to the portal after logging in as an AD admin
# Go to: /admin/users → New User
```

See [USER-ROLES.md](USER-ROLES.md) for role definitions.

---

## 9. Configure AD Group → Role Sync

If your environment uses AD group sync rather than direct group membership for portal roles, configure group mappings via:

```
/admin/users → AD Group Role Mappings
```

This allows mapping specific AD groups to portal roles without editing config files.

---

## 10. Run the First Connector Import (Optional)

If you have connectors configured (Active Directory, PKMS, SDS, CMP), run an initial import to populate reconciliation data:

```
/admin/connectors → [Select connector] → Run Now
```

After import, run reconciliation:

```
/admin/reconciliation → Run Reconciliation
```

---

## Health Checks

| Check | URL |
|-------|-----|
| App liveness | `/health` → `200 OK` |
| Database check | `/dbcheck` → `200 OK` |

---

## File Permissions Summary

```
/var/www/access-portal/
├── public/          755  (web root, www-data readable)
├── src/             755
├── config/          640  (sensitive — restrict read access)
├── storage/         775  (writable by www-data)
├── logs/            775  (writable by www-data)
├── vendor/          755
└── migrations/      644
```

> **Security note:** The `config/` directory contains credentials. Ensure it is not web-accessible and restrict OS-level read permissions to `www-data` and the deploy user only.

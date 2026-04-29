# KCC Access Portal — Configuration Reference

**Version:** 1.0  
**Last Updated:** April 2026

All configuration files live in `config/`. Changes take effect on the next request — no restart required.

---

## config/database.php

```php
return [
    'dsn'      => 'pgsql:host=localhost;port=5432;dbname=access_portal',
    'user'     => 'portal_app',
    'password' => 'your-secure-password',
];
```

| Key | Description |
|-----|-------------|
| `dsn` | PDO connection string. Supports `host`, `port`, `dbname`. Change `host` if PostgreSQL runs on a separate server. |
| `user` | PostgreSQL user. Must have `CONNECT`, `SELECT`, `INSERT`, `UPDATE`, `DELETE` on all portal tables. |
| `password` | PostgreSQL password. Use a strong, unique value. |

---

## config/ad.php

```php
return [
    'ldap_url'              => 'ldap://kcc-dc01.ad.kansascrossingcasino.com:389',
    'starttls'              => false,
    'base_dn'               => 'OU=KCC - Accounts,DC=ad,DC=kansascrossingcasino,DC=com',
    'upn_suffix'            => 'ad.kansascrossingcasino.com',
    'service_bind_dn'       => 'CN=KCC Portal Service,OU=Service Accounts,...',
    'service_bind_password' => 'your-service-account-password',
    'role_groups' => [
        'admin'   => 'CN=WebAdmins,OU=Groups,...',
        'hr'      => 'CN=WebHRUsers,OU=Groups,...',
        'reports' => 'CN=WebMktUsers,OU=Groups,...',
    ],
];
```

| Key | Description |
|-----|-------------|
| `ldap_url` | Full LDAP URL including protocol and port. Use `ldap://` for port 389 or `ldaps://` for port 636. |
| `starttls` | Set `true` to upgrade the LDAP connection with STARTTLS. Requires DC support. Ignored when using `ldaps://`. |
| `base_dn` | The OU to search for user accounts. Must contain all accounts that will use the portal. |
| `upn_suffix` | UPN domain suffix appended to the username at login (e.g., `jdoe` → `jdoe@ad.kansascrossingcasino.com`). |
| `service_bind_dn` | Full DN of a service account used for group membership lookups. Requires read access to the directory. |
| `service_bind_password` | Password for the service account. Store securely; do not commit to source control. |
| `role_groups.admin` | Full DN of the AD group whose members receive the `admin` role. |
| `role_groups.hr` | Full DN of the AD group whose members receive the `hr` role. |
| `role_groups.reports` | Full DN of the AD group whose members receive the `reports` (read-only) role. |

### Using LDAPS (Recommended for Production)

```php
'ldap_url' => 'ldaps://kcc-dc01.ad.kansascrossingcasino.com:636',
'starttls'  => false,
```

Ensure the DC's SSL certificate is trusted by the PHP server. For self-signed certs, add to `/etc/ldap/ldap.conf`:

```
TLS_REQCERT never
```

### Adding More Role Groups

Additional roles can be mapped via the portal UI at `/admin/users` → **AD Group Role Mappings**, without editing `config/ad.php`. This is the preferred method during operation.

---

## config/email.php

```php
return [
    'smtp_host'         => '10.65.200.25',
    'smtp_port'         => 25,
    'smtp_secure'       => false,
    'smtp_auth'         => false,
    'from_email'        => 'hr@kansascrossingcasino.com',
    'from_name'         => 'KCC Access Portal',
    'helpdesk_email'    => 'helpdesk@kansascrossingcasino.com',
    'message_id_domain' => 'kansascrossingcasino.com',
];
```

| Key | Description |
|-----|-------------|
| `smtp_host` | IP or hostname of the internal SMTP relay. |
| `smtp_port` | SMTP port. `25` for internal relay (no TLS). Use `587` for STARTTLS, `465` for SMTPS. |
| `smtp_secure` | `false` for plain SMTP. Set to `'tls'` for STARTTLS or `'ssl'` for SMTPS. |
| `smtp_auth` | `false` if the relay accepts unauthenticated connections (typical for internal relays). Set to `true` and add `smtp_user`/`smtp_password` keys if auth is required. |
| `from_email` | The From address on all portal-generated emails. |
| `from_name` | The display name shown in email clients. |
| `helpdesk_email` | Destination for all IT action notifications (New Hire, Transfer, Termination, Rehire). |
| `message_id_domain` | Domain used to construct `Message-ID` headers. Should match your mail domain. |

### Changing the Helpdesk Recipient

To redirect IT notifications to a different address (e.g., a ticketing system email address):

```php
'helpdesk_email' => 'tickets@kansascrossingcasino.com',
```

### Adding SMTP Authentication

If your relay requires credentials:

```php
'smtp_auth'     => true,
'smtp_user'     => 'portal-mailer@kansascrossingcasino.com',
'smtp_password' => 'your-smtp-password',
```

---

## config/compliance.php

```php
return [
    'termination_window_hours'   => 72,
    'never_started_window_hours' => 72,
];
```

| Key | Default | Description |
|-----|---------|-------------|
| `termination_window_hours` | `72` | Hours IT has to complete access removal after a termination's effective date before the request is marked **Out of Compliance** on the dashboard. |
| `never_started_window_hours` | `72` | Hours IT has to revoke pre-provisioned access after HR marks a new hire as **Never Started**. |

### Adjusting Compliance Windows

If your organization has a stricter SLA (e.g., 24 hours for privileged roles):

```php
'termination_window_hours' => 24,
```

These values drive the color coding and status labels on `/reports/compliance`. Existing records are re-evaluated on each page load using the current configured values.

---

## config/session.php

```php
return [
    'cookie_secure'   => true,
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'name'            => 'KCCPORTALSESSID',
];
```

| Key | Description |
|-----|-------------|
| `cookie_secure` | Require HTTPS for the session cookie. Set `false` only in local dev environments without TLS. |
| `cookie_httponly` | Prevent JavaScript from reading the session cookie. Always leave `true`. |
| `cookie_samesite` | CSRF mitigation. `'Lax'` is the safe default. `'Strict'` is more restrictive but may break some redirect flows. |
| `name` | Session cookie name. Changing this logs out all active sessions. |

---

## Admin-Managed Configuration (Portal UI)

The following settings are configured through the portal interface, not config files:

| Setting | Location |
|---------|----------|
| Job Codes | `/admin/job-codes` |
| Departments | `/admin/departments` |
| Systems | `/admin/systems` |
| Access Control Matrix (Job Code → System mappings) | `/admin/access-matrix` |
| Custom Fields | `/admin/custom-fields` |
| Connector Settings (credentials, schedules) | `/admin/connectors → Edit` |
| Connector Group → System Mappings | `/admin/connector-mappings` |
| AD Group → Role Mappings | `/admin/users → AD Group Role Mappings` |

---

## Connector Configuration

Connectors are configured individually through the portal. Navigate to `/admin/connectors`, select a connector, and click **Edit Config**. Each connector has its own schema — see the connector's `README.md` in `src/Connectors/<ConnectorName>/` for field descriptions.

Available connectors:

| Connector | Folder | Purpose |
|-----------|--------|---------|
| Active Directory | `src/Connectors/ActiveDirectory/` | Import AD users and group memberships for reconciliation |
| CMP | `src/Connectors/CMP/` | Casino Management Platform access data |
| PKMS | `src/Connectors/PKMS/` | Physical key management system |
| SDS | `src/Connectors/SDS/` | Surveillance / security system data |

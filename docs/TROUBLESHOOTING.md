# KCC Access Portal — Troubleshooting Guide

**Last Updated:** April 2026  
**Owner:** Bryan Kichler

---

## Getting Comfortable with CLI Troubleshooting

Most portal problems leave a trace in the PHP-FPM log. You don't need to be a developer to read these logs — you need three commands: `tail`, `grep`, and occasionally `less`. This guide gives you the exact commands to run.

The default log file is: `/var/log/php8.3-fpm.log`

If a custom debug log path is configured (`config/debug.php` → `log_path`), portal-tagged entries land there instead. Check that file first when debug mode is on.

All portal log entries are prefixed consistently so you can search for them without reading thousands of unrelated lines.

**Three commands you'll use constantly:**

```bash
# Watch the log live as events happen
sudo tail -f /var/log/php8.3-fpm.log

# Search for all portal entries in the last 500 lines
sudo tail -500 /var/log/php8.3-fpm.log | grep "\[KCC-PORTAL\]"

# Search for a specific topic
sudo tail -1000 /var/log/php8.3-fpm.log | grep "=== EMAIL"
```

If the log file grows large, use `less` with search:

```bash
sudo less /var/log/php8.3-fpm.log
# Inside less: press / then type your search term, press Enter
# n = next match, N = previous match, q = quit
```

---

## Enabling / Disabling Debug Logging

Debug logging is **off by default**. It is intended for diagnosing specific problems, not for continuous use in production.

**To enable:**

```bash
sudo nano /var/www/access-portal/config/debug.php
```

Set:

```php
'debug_enabled' => true,
'log_level'     => 'debug',   // error | warning | info | debug
```

**To disable** (put back when done):

```php
'debug_enabled' => false,
```

**Log levels** — only messages at or below the configured level are written:

| Level   | What gets logged |
|---------|-----------------|
| `error` | Errors only |
| `warning` | Errors + warnings |
| `info` | Errors + warnings + informational events |
| `debug` | Everything (verbose — use temporarily) |

**Custom log path** — if you want portal debug output in a separate file:

```php
'log_path' => '/var/log/kcc-portal-debug.log',
```

Make sure the `www-data` user has write permission to that file:

```bash
sudo touch /var/log/kcc-portal-debug.log
sudo chown www-data:www-data /var/log/kcc-portal-debug.log
```

Config is read per-request — no PHP-FPM restart required.

> **Tip:** Leave `log_level` at `error` in production and bump to `debug` only when actively diagnosing. Verbose debug output across all requests can grow logs quickly.

---

## Useful CLI Commands

### Watch the log live

```bash
sudo tail -f /var/log/php8.3-fpm.log
```

### Last N lines

```bash
sudo tail -200 /var/log/php8.3-fpm.log
sudo tail -500 /var/log/php8.3-fpm.log
```

### All portal entries (last 1000 lines)

```bash
sudo tail -1000 /var/log/php8.3-fpm.log | grep "\[KCC-PORTAL\]"
```

### All errors (last 1000 lines)

```bash
sudo tail -1000 /var/log/php8.3-fpm.log | grep -i "error"
```

### Entries from the last hour (approximate)

```bash
sudo grep "$(date +'%d-%b-%Y %H')" /var/log/php8.3-fpm.log | grep "\[KCC-PORTAL\]"
```

### Count occurrences of a search term

```bash
sudo grep -c "=== EMAIL ERROR" /var/log/php8.3-fpm.log
```

### Show context lines around a match (5 lines before and after)

```bash
sudo grep -A5 -B5 "=== EMAIL ERROR" /var/log/php8.3-fpm.log | tail -100
```

### Search across a date range (pipe through grep twice)

```bash
sudo grep "29-Apr-2026" /var/log/php8.3-fpm.log | grep "=== RECONCILIATION"
```

### Rotate / clear the log (only if it's unmanageably large and you've already captured what you need)

```bash
sudo logrotate -f /etc/logrotate.d/php8.3-fpm
```

---

## Debug Log Dictionary

These are the log prefixes used throughout the portal. Search for them exactly as shown.

| Prefix | Where it comes from | What it means |
|--------|--------------------|-----------------------------|
| `[KCC-PORTAL][DEBUG]` | BaseController::debugLog() | General debug output from any controller |
| `=== EMAIL ERROR` | EmailNotificationService / BaseController | Email send failed (PHPMailer or native mail) |
| `=== EMAIL` | EmailNotificationService | Any email-related log entry (broad search) |
| `=== EMAIL: unknown event` | EmailNotificationService | A `dispatch()` was called for an event key that is not registered |
| `=== EMAIL: event '...' has no enabled template groups` | EmailNotificationService | Event exists but every template group is disabled |
| `=== RECONCILIATION` | ReconciliationService | Reconciliation run started, completed, or errored |
| `=== LOA` | LeaveManagementController | Leave of absence submitted, returned, or IT action taken |
| `=== ALERT` | AlertService | Alert evaluated, fired, suppressed, or acknowledged |
| `=== CONNECTOR` | Connector classes (AD, CMP, PKMS, SDS) | Import run events, row counts, failures |
| `Audit log failed` | BaseController::logAction() | Audit log write failed (non-fatal — main action still completed) |
| `PHP Fatal error` | PHP runtime | Fatal error (unhandled exception, out-of-memory, etc.) |
| `PHP Warning` | PHP runtime | Non-fatal PHP warning |

---

## Common Issues & How to Diagnose Them

### Session / Login Problems

**Symptom:** Users are unexpectedly logged out, or login succeeds but the portal immediately redirects back to `/login`.

**Check:**

```bash
# Look for session-related errors
sudo tail -200 /var/log/php8.3-fpm.log | grep -i "session"

# Check session config
cat /var/www/access-portal/config/session.php
```

**Things to verify:**
- `session.save_path` is writable by `www-data`
- Session lifetime matches expectations
- The portal domain and cookie settings align (especially behind a reverse proxy)
- CSRF token errors appear as `Invalid session token` in flash messages — if these are frequent, the session may be expiring too quickly

```bash
# Session save path permissions
ls -la /var/lib/php/sessions/
```

---

### Email Not Sending

**Symptom:** HR submits a request but helpdesk receives no email notification.

**Search terms:**

```bash
sudo tail -500 /var/log/php8.3-fpm.log | grep "=== EMAIL"
sudo tail -500 /var/log/php8.3-fpm.log | grep "=== EMAIL ERROR"
```

**What to look for:**
- `unknown event` → A controller dispatched an event key that was never registered. Check the module's `register()` method.
- `has no enabled template groups` → The event exists but every template group is disabled at `/admin/email-notifications`. Re-enable at least one group.
- `PHPMailer failed` → SMTP credentials, host, or port problem
- `falling back to native mail()` → PHPMailer tried and failed; native mail was used as fallback
- `native mail() returned false` → The system `mail()` function is broken or `sendmail` is not configured
- `No email transport available` → Neither PHPMailer nor `mail()` worked

**Verify the template is configured:**
1. Navigate to `/admin/email-notifications`
2. Confirm the event is **Enabled**
3. Confirm at least one template group has a non-empty subject, body, and at least one recipient
4. Click **Send Test** if available, or submit a test HR action of the matching type

**Config to check:**

```bash
cat /var/www/access-portal/config/email.php
```

**Test SMTP connectivity:**

```bash
# Can the server reach the SMTP host?
telnet <smtp_host> <smtp_port>
# Or with nc if telnet is not installed:
nc -zv <smtp_host> <smtp_port>
```

---

### Email Sending But Wrong Content / Wrong Recipients

**Symptom:** Emails arrive but the wording, subject, or distribution list is wrong.

This is almost always a template configuration issue — not a code issue.

1. Go to `/admin/email-notifications`
2. Open the event in question
3. Inspect each template group:
   - Subject template (uses `{{placeholder}}` syntax)
   - Body template
   - Recipient list (To / CC / BCC)
4. Edit and save — changes take effect on the next event dispatch (no deploy required)

The list of available `{{placeholders}}` is shown on the edit page for each event.

If the template uses `{{#if some_field}}…{{/if}}` blocks, the conditional is true only when `some_field` is non-empty.

---

### Reconciliation Problems

**Symptom:** Reconciliation shows unexpected results, fails silently, or the run completes but findings seem wrong.

**Search terms:**

```bash
sudo tail -1000 /var/log/php8.3-fpm.log | grep "=== RECONCILIATION"
```

**Manual run (with output visible):**

```bash
sudo -u www-data php /var/www/access-portal/bin/reconcile.php
```

**What to check:**
- Connector data freshness: when did the last import run? Check `/admin/connectors`
- If a connector failed, reconciliation will work with stale or missing data — check `=== CONNECTOR` entries
- The People table is the authority for badge numbers — if a badge number doesn't exist in People, records won't link

```bash
# Connector import logs
sudo tail -500 /var/log/php8.3-fpm.log | grep "=== CONNECTOR"
```

---

### Connector Import Failures

**Symptom:** Connector data appears stale; manual runs from `/admin/connectors` show errors or zero rows imported.

**Search terms:**

```bash
sudo tail -500 /var/log/php8.3-fpm.log | grep "=== CONNECTOR"
```

**Common causes:**
- AD connector: LDAP bind credentials expired or domain controller unreachable
- CMP/PKMS/SDS: CSV file missing, wrong path, or permission denied
- Database connector: credentials rotated in the upstream system

**Check connector config:**

```bash
cat /var/www/access-portal/config/ad.php
# Connector-specific configs are typically in modules/<connector>/config.php
```

**Test AD connectivity:**

```bash
# Can the server reach the domain controller?
ldapsearch -H ldap://<dc_host> -x -b "" -s base "(objectClass=*)" 2>&1 | head -5
```

---

### Module / Leave Management Issues

**Symptom:** LOA submissions don't appear in the queue; IT actions aren't saving; email notifications not firing for LOA events.

**Search terms:**

```bash
sudo tail -500 /var/log/php8.3-fpm.log | grep "=== LOA"
sudo tail -500 /var/log/php8.3-fpm.log | grep "=== EMAIL" | grep -i "loa"
```

**Check the module is registered:**

```bash
ls /var/www/access-portal/modules/leave-management/
cat /var/www/access-portal/modules/leave-management/module.json
```

**Module config:**

```bash
cat /var/www/access-portal/modules/leave-management/config.php
```

**Confirm LOA email events were seeded:**

The events `loa_submitted` and `loa_returned` should appear at `/admin/email-notifications`. If they are missing, the module's `register()` did not run. Check the PHP-FPM log for `Module …` errors during boot.

**Database check — pending LOA records:**

```bash
sudo -u www-data php -r "
\$cfg = require '/var/www/access-portal/config/database.php';
\$pdo = new PDO('pgsql:host='.\$cfg['host'].';dbname='.\$cfg['dbname'], \$cfg['user'], \$cfg['password']);
\$rows = \$pdo->query('SELECT id, employee_name, status, created_at FROM loa_events ORDER BY created_at DESC LIMIT 10')->fetchAll(PDO::FETCH_ASSOC);
foreach(\$rows as \$r) print_r(\$r);
"
```

---

### Alert System Issues

**Symptom:** Expected alerts are not firing; alerts firing too frequently; acknowledgements not saving.

**Search terms:**

```bash
sudo tail -500 /var/log/php8.3-fpm.log | grep "=== ALERT"
```

**Alert config:**

```bash
cat /var/www/access-portal/config/alerts.php
```

**Key things to check:**
- `dedup_hours` — an alert won't re-fire within this window even if the condition is still true
- `email_enabled` — if false, alerts fire and persist in the DB but no email is sent
- Recipient address in `recipient_email`
- Alert rules may be disabled individually — check `/admin/alerts` in the UI

**Manually trigger alert evaluation:**

```bash
sudo -u www-data php /var/www/access-portal/bin/run-alerts.php

# Force-fire all rules ignoring the dedup window (testing only)
sudo -u www-data php /var/www/access-portal/bin/run-alerts.php --force
```

---

### Database Connection Errors

**Symptom:** Blank pages, 500 errors, or "could not connect to server" messages.

**Search terms:**

```bash
sudo tail -200 /var/log/php8.3-fpm.log | grep -i "pdo\|postgres\|connection"
```

**Config:**

```bash
cat /var/www/access-portal/config/database.php
```

**Test connection directly:**

```bash
sudo -u www-data psql -h <host> -U <user> -d <dbname> -c "\conninfo"
```

**Check PostgreSQL service:**

```bash
sudo systemctl status postgresql
sudo journalctl -u postgresql --since "1 hour ago"
```

---

## What Information to Provide When Asking for Help

When reporting a problem, include the following so it can be diagnosed without back-and-forth:

1. **What you were doing** — e.g., "HR submitted a termination for badge 12345 at 2:15 PM"
2. **What you expected to happen** — e.g., "helpdesk should have received an email"
3. **What actually happened** — e.g., "no email arrived, no error shown in the portal"
4. **Relevant log output** — run the appropriate `grep` command and paste the results:

```bash
# Grab the last 100 portal-tagged entries
sudo tail -2000 /var/log/php8.3-fpm.log | grep "\[KCC-PORTAL\]\|=== EMAIL\|=== RECONCILIATION\|=== LOA\|=== ALERT\|=== CONNECTOR" | tail -100
```

5. **The portal URL / page** where the issue occurred
6. **The portal version** (check `git log --oneline -1` in `/var/www/access-portal` if you have access)
7. **Any recent changes** — config edits, PHP-FPM restarts, email template edits, system updates, cron changes

The more of this you can provide upfront, the faster the diagnosis.

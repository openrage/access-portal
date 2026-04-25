# Active Directory Connector

This connector demonstrates the new modular Connector Framework for the Access Governance platform.

## What is included

- `ActiveDirectoryConnector.php` — the connector implementation.
- `config.php` — configuration defaults and admin schema.
- `README.md` — connector-specific documentation.
- `migrations/001_initial.sql` — connector-specific database objects.

## Purpose

The connector imports staged Active Directory user records from the `ad_users` table into a dedicated `connector_imports` staging table.
This keeps the master `people` table separate and preserves the connector discovery/audit trail before HR reconciliation.

## Configuration

The connector exposes these configuration values:

- `ldap_host` — Active Directory server address
- `base_dn` — base distinguished name for AD queries
- `bind_dn` — service account bind DN
- `bind_password` — service account password
- `default_status` — imported person status (`active` or `terminated`)

## Running the connector

1. Configure the connector from `/admin/connectors`.
2. Click **Run now** to execute the import.
3. The connector will mark imported AD staging rows and insert matching `people` records.

## Adding a new connector

- Copy the connector folder into `src/Connectors/`.
- Implement `ConnectorInterface` in `YourConnector/YourConnectorConnector.php`.
- Provide `config.php` with a schema and default values.
- Add any connector-specific SQL under `YourConnector/migrations/`.
- `bin/migrate.php` now scans and applies connector migrations automatically.

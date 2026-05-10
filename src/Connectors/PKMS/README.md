# PKMS Connector

Imports user records from the PKMS (ASP.NET Membership) database into the connector staging ledger.  

**Major change from badge-based connectors**:  
Matching is now done using the **full `login` value** (first initial + lastname, e.g. `bkichler` for Bryan Kichler).  
The reconciliation engine will match directly on this username field.

## Module structure
PKMS/
├── PKMSConnector.php          — connector implementation
├── config.php                 — configuration defaults and admin-form schema
├── README.md                  — this file
└── migrations/
    └── 001_initial.sql        — placeholder (no connector-specific tables needed)


## Configuration

| Field              | Description |
|--------------------|-----------|
| `dsn`              | PDO Data Source Name for the PKMS database |
| `db_username`      | Database login username (optional) |
| `db_password`      | Database login password (optional) |
| `sql_query`        | SQL that returns `login`, `firstname`, `lastname` columns |
| `system`           | Which system this connector audits |

**Note**: `badge_match_digits` is still present in the schema for compatibility but is ignored by this connector.

### DSN examples

| Driver                  | Example DSN |
|-------------------------|-----------|
| SQL Server (sqlsrv)     | `sqlsrv:Server=myserver,1433;Database=mydb` |
| SQL Server (ODBC)       | `odbc:Driver={ODBC Driver 17 for SQL Server};Server=myserver;Database=mydb` |
| SQL Server (FreeTDS)    | `dblib:host=myserver:1433;dbname=mydb` |

### Default query (included in config.php)

The query extracts `UserName`, `FirstName`, and `LastName` from the ASP.NET Profile table.

The query **must** return at minimum:

- `login` — username (first initial + lastname)
- `firstname` — given name  
- `lastname` — family name  

Column name casing does not matter; the connector normalises to lowercase internally.

---

## Matching Logic (Username-based)

- The `login` column from PKMS is used **directly** as the matching key.
- `badge_suffix_4` and `badge_suffix_5` are stored as `null` (not applicable).
- The reconciliation engine matches this `login` value against the master HR record’s username field.

Example:

| PKMS `login` | Matching Value Used |
|--------------|---------------------|
| `bkichler`   | `bkichler`          |
| `jsmith`     | `jsmith`            |

---

## Running the connector

1. Navigate to **Admin → Connectors** and open **PKMS**.  
2. Fill in the DSN, credentials, SQL query (if overriding), and system.  
3. Click **Test Connection** to verify the DSN is reachable.  
4. Click **Run now** to execute the import.  
5. Imported records appear in **Connector Imports** and are available for reconciliation.

---

## Notes

- This connector is designed to be fully plug-and-play with the existing reconciliation engine.
- Only active/approved users (`mem.IsApproved = 1`) are imported.
- Lowercase normalization and trimming are applied consistently with other connectors.
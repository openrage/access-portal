# CMP Connector

Imports user records from the CMP SQL database into the connector staging ledger.  
Matching against master HR records is done by comparing the **last 4 or last 5 numeric digits** of the source login value against the HR badge number.

## Module structure

```
CMP/
├── CMPConnector.php           — connector implementation
├── config.php                 — configuration defaults and admin-form schema
├── README.md                  — this file
└── migrations/
    └── 001_initial.sql        — placeholder (no connector-specific tables needed)
```

## Configuration

| Field | Description |
|---|---|
| `dsn` | PDO Data Source Name for the CMP database |
| `db_username` | Database login username (optional) |
| `db_password` | Database login password (optional) |
| `sql_query` | SQL that returns `login`, `firstname`, `lastname` columns |
| `badge_match_digits` | `4` or `5` — how many trailing digits to extract for badge matching |
| `system` | Which system this connector audits |

### DSN examples

| Driver | Example DSN |
|---|---|
| SQL Server (sqlsrv) | `sqlsrv:Server=myserver,1433;Database=mydb` |
| SQL Server (ODBC) | `odbc:Driver={ODBC Driver 17 for SQL Server};Server=myserver;Database=mydb` |
| PostgreSQL | `pgsql:host=localhost;port=5432;dbname=mydb` |
| MySQL/MariaDB | `mysql:host=localhost;dbname=mydb;charset=utf8mb4` |

### Default query

```sql
select em.login, em.firstname, em.lastname, em.IsInactive
from temp em
where em.IsInactive = 0
```

The query **must** return at minimum:

- `login` — unique login / badge identifier in CMP  
- `firstname` — given name  
- `lastname` — family name  

Column name casing does not matter; the connector normalises to lowercase internally.

---

## Badge number matching logic

The CMP `login` value is treated as the badge/employee number. The connector extracts the trailing numeric digits and stores them in `raw_data` as:

- `badge_suffix_4` — last 4 numeric digits
- `badge_suffix_5` — last 5 numeric digits

The reconciliation engine compares these suffixes against the HR master badge number.  
Select **Last 4 digits** or **Last 5 digits** in the connector configuration to match your badge format.

### Example

| CMP login | `badge_suffix_4` | `badge_suffix_5` |
|---|---|---|
| `00456789` | `6789` | `56789` |
| `EMP456789` | `6789` | `56789` |
| `56789` | `6789` | `56789` |
| `1234` | `1234` | null |

---

## Running the connector

1. Navigate to **Admin → Connectors** and open **CMP**.  
2. Fill in the DSN, credentials, SQL query, badge match digits, and system.  
3. Click **Test Connection** to verify the DSN is reachable.  
4. Click **Run now** to execute the import.  
5. Imported records appear in **Connector Imports** and are available for reconciliation.

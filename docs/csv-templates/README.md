# CSV Import Templates

Sample files for the bulk-import scripts in `bin/`. Copy and edit before
importing — the headers (case-insensitive, order-independent) must match
exactly; sample data rows are illustrative and should be replaced.

| Template | Used by | Notes |
| --- | --- | --- |
| [`employees.csv`](employees.csv) | `bin/import-employees.php` | Active + terminated roster. `department`, `departments`, and `job_codes` are comma-separated (quote the field if it contains commas). `term_date` non-empty forces `terminated`. License level: 1, 2, or 3. |
| [`job-codes.csv`](job-codes.csv) | `bin/import-job-codes.php` | Departments and their job codes. Auto-creates both. |

## Quick reference

```bash
# Always dry-run first.
php bin/import-job-codes.php  --file=docs/csv-templates/job-codes.csv  --dry-run
php bin/import-employees.php  --file=docs/csv-templates/employees.csv  --dry-run

# Live, with interactive confirmation.
php bin/import-job-codes.php  --file=/path/to/your/job-codes.csv
php bin/import-employees.php  --file=/path/to/your/employees.csv

# Live, no prompt (cron / automation).
php bin/import-employees.php  --file=/path/to/roster.csv  --yes
```

### Job codes (employees.csv)

The `job_codes` column accepts a comma-separated list. Quote the field if it
contains commas (CSV requirement). Each code is auto-created in the
`job_codes` table if it doesn't already exist, and the employee is linked
to all of them via `person_job_codes` with `start_date = hire_date`.

```
"IT-DIR,HR-SUP,SEC-OFF"
```

### Departments (employees.csv)

`department` and `departments` are both accepted. Either may contain a
single value or a comma-separated list, and values from the two columns
are merged + deduped. The first listed department becomes the
employee's primary (`people.department_id`); the full list is also saved
on the `departments` custom field for reference.

```
department         departments
Administration     "Administration,IT,Security"
"Compliance,Legal" (empty — primary = Compliance)
```

### Status values (employees.csv)

| CSV value | Mapped `people.status` |
| --- | --- |
| `active` | `active` |
| `active - rehire` | `active` (logged as a rehire when the row was previously terminated) |
| `voluntary`, `involuntary`, `released`, `resigned` | `terminated` |
| _(any value with a non-empty `term_date`)_ | `terminated` |

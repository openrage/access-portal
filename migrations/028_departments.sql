-- 028_departments.sql
-- Convert people.department text field to a managed departments table

CREATE TABLE IF NOT EXISTS departments (
  department_id   BIGSERIAL PRIMARY KEY,
  department_name TEXT NOT NULL UNIQUE,
  description     TEXT,
  active          BOOLEAN NOT NULL DEFAULT TRUE,
  created_at      TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- Migrate existing department text values into departments table
INSERT INTO departments (department_name)
SELECT DISTINCT TRIM(department)
FROM people
WHERE department IS NOT NULL AND TRIM(department) <> ''
ON CONFLICT (department_name) DO NOTHING;

-- Add FK column to people
ALTER TABLE people ADD COLUMN IF NOT EXISTS department_id BIGINT REFERENCES departments(department_id);

-- Populate FK from existing text values
UPDATE people p
SET department_id = d.department_id
FROM departments d
WHERE TRIM(p.department) = d.department_name
  AND p.department IS NOT NULL
  AND TRIM(p.department) <> '';

-- Drop the old text column
ALTER TABLE people DROP COLUMN IF EXISTS department;

-- 035_job_code_is_management.sql
-- Mark job codes as "management" so person-type custom fields named
-- "manager" can be filtered to people who currently hold a management role
-- (at least one active person_job_codes row pointing at a management JC).

ALTER TABLE job_codes
    ADD COLUMN IF NOT EXISTS is_management BOOLEAN NOT NULL DEFAULT FALSE;

-- Partial index supports the manager-dropdown query without slowing down
-- the much larger non-management lookups.
CREATE INDEX IF NOT EXISTS idx_job_codes_is_management
    ON job_codes (job_code_id)
    WHERE is_management = TRUE;

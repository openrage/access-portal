-- 037_hr_requests_apply_tracking.sql
-- Effective-dating support for HR requests:
--   • applied_at   — NULL means the request hasn't yet mutated people / person_job_codes.
--                    Set when a request is "applied" — either at submit (today-or-past
--                    effective dates, preserving the existing legacy behavior) or by
--                    bin/apply-pending-hr-requests.php (for future-dated completed
--                    requests once their effective date arrives).
--   • department_id — replay support: the legacy 'department' text column doesn't
--                    carry the FK we need to set people.department_id at apply time.
--
-- Cancelled and never_started requests stay applied_at = NULL forever, so they
-- never mutate state and the person's prior record is preserved. Idempotent.

ALTER TABLE hr_requests
    ADD COLUMN IF NOT EXISTS applied_at    TIMESTAMPTZ NULL,
    ADD COLUMN IF NOT EXISTS department_id BIGINT NULL REFERENCES departments(department_id) ON DELETE SET NULL;

-- Backfill: every existing request was eager-applied at submit time, so mark
-- them as applied. This avoids the cron retroactively re-applying historical
-- requests on first run.
UPDATE hr_requests
   SET applied_at = COALESCE(it_completed_at, submitted_at, now())
 WHERE applied_at IS NULL
   AND status NOT IN ('cancelled', 'never_started');

CREATE INDEX IF NOT EXISTS idx_hr_requests_ready_to_apply
    ON hr_requests (start_or_effective_date)
    WHERE applied_at IS NULL AND status = 'completed';

-- 005_hr_request_enhancements.sql
-- Effective-date-driven workflow, configurable compliance, IT action log

-- Add rehire to request type enum (if not already present)
DO $$ BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_enum WHERE enumlabel = 'rehire'
                   AND enumtypid = 'hr_request_type'::regtype) THEN
        ALTER TYPE hr_request_type ADD VALUE 'rehire';
    END IF;
END $$;

-- Add new status values
DO $$ BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_enum WHERE enumlabel = 'never_started'
                   AND enumtypid = 'hr_request_status'::regtype) THEN
        ALTER TYPE hr_request_status ADD VALUE 'never_started';
    END IF;
END $$;

DO $$ BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_enum WHERE enumlabel = 'out_of_compliance'
                   AND enumtypid = 'hr_request_status'::regtype) THEN
        ALTER TYPE hr_request_status ADD VALUE 'out_of_compliance';
    END IF;
END $$;

-- Compliance and workflow columns on hr_requests
ALTER TABLE hr_requests
    ADD COLUMN IF NOT EXISTS it_action_due_at      TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS compliance_flagged_at  TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS it_completed_at        TIMESTAMPTZ;

-- IT action log: threaded audit trail per request
CREATE TABLE IF NOT EXISTS hr_request_actions (
    action_id    BIGSERIAL PRIMARY KEY,
    request_id   BIGINT NOT NULL REFERENCES hr_requests(request_id) ON DELETE CASCADE,
    actor        TEXT NOT NULL,
    action_type  TEXT NOT NULL
        CHECK (action_type IN (
            'note',
            'access_granted',
            'access_removed',
            'access_revoked',
            'status_change',
            'never_started',
            'compliance_flagged',
            'system_note'
        )),
    notes        TEXT,
    performed_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS idx_hr_request_actions_request_id
    ON hr_request_actions(request_id);

CREATE INDEX IF NOT EXISTS idx_hr_requests_compliance
    ON hr_requests(it_action_due_at, status)
    WHERE it_action_due_at IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_hr_requests_type_status
    ON hr_requests(request_type, status);

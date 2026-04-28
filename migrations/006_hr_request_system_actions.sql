-- 006_hr_request_system_actions.sql
-- Per-system action log for HR request workflow

CREATE TABLE IF NOT EXISTS hr_request_system_actions (
    id           BIGSERIAL PRIMARY KEY,
    request_id   BIGINT NOT NULL REFERENCES hr_requests(request_id) ON DELETE CASCADE,
    system_id    BIGINT NOT NULL REFERENCES systems(system_id) ON DELETE CASCADE,
    action       TEXT NOT NULL
        CHECK (action IN ('access_added', 'access_removed', 'no_access_needed', 'other')),
    notes        TEXT,
    actor        TEXT NOT NULL,
    performed_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS idx_hr_req_sys_actions_req
    ON hr_request_system_actions(request_id, system_id, performed_at DESC);

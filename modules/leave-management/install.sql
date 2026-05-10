CREATE TABLE IF NOT EXISTS loa_events (
    id               SERIAL       PRIMARY KEY,
    badge_number     VARCHAR(20)  NOT NULL,
    employee_name    VARCHAR(200) NOT NULL DEFAULT '',
    leave_type       VARCHAR(50)  NOT NULL DEFAULT 'personal',
    leave_start      DATE         NOT NULL,
    expected_return  DATE,
    actual_return    DATE,
    status           VARCHAR(30)  NOT NULL DEFAULT 'pending',
    access_action    VARCHAR(30)  NOT NULL DEFAULT 'suspend',
    affected_systems TEXT         NOT NULL DEFAULT '[]',
    notes            TEXT         NOT NULL DEFAULT '',
    submitted_by     VARCHAR(100) NOT NULL,
    approved_by      VARCHAR(100),
    approved_at      TIMESTAMPTZ,
    started_by       VARCHAR(100),
    started_at       TIMESTAMPTZ,
    returned_by      VARCHAR(100),
    returned_at      TIMESTAMPTZ,
    created_at       TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    updated_at       TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS loa_events_badge_idx  ON loa_events(badge_number);
CREATE INDEX IF NOT EXISTS loa_events_status_idx ON loa_events(status);
CREATE INDEX IF NOT EXISTS loa_events_start_idx  ON loa_events(leave_start DESC);

-- Idempotent column additions for existing installs
ALTER TABLE loa_events ADD COLUMN IF NOT EXISTS started_by  VARCHAR(100);
ALTER TABLE loa_events ADD COLUMN IF NOT EXISTS started_at  TIMESTAMPTZ;
ALTER TABLE loa_events ADD COLUMN IF NOT EXISTS returned_by VARCHAR(100);

-- Per-system IT action log (suspend / restore checklist)
CREATE TABLE IF NOT EXISTS loa_system_actions (
    id           SERIAL       PRIMARY KEY,
    loa_id       INT          NOT NULL,
    system_id    INT          NOT NULL,
    system_name  VARCHAR(200) NOT NULL DEFAULT '',
    phase        VARCHAR(20)  NOT NULL,
    action       VARCHAR(50)  NOT NULL,
    actor        VARCHAR(100) NOT NULL,
    notes        TEXT         NOT NULL DEFAULT '',
    performed_at TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS loa_system_actions_loa_idx ON loa_system_actions(loa_id);

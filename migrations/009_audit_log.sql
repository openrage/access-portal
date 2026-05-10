-- 009_audit_log.sql

CREATE TABLE IF NOT EXISTS hr_audit_log (
  id              BIGSERIAL PRIMARY KEY,
  username        TEXT NOT NULL,           -- who performed the action
  action          TEXT NOT NULL,           -- e.g. 'new_hire', 'transfer', 'termination'
  badge_number    TEXT,                    -- affected person
  details         JSONB,                   -- extra info as JSON
  ip_address      TEXT,                    -- IP address of the user
  created_at      TIMESTAMPTZ NOT NULL DEFAULT now()
);
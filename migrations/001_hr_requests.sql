-- 001_hr_requests.sql

CREATE TABLE IF NOT EXISTS job_codes (
  job_code_id   BIGSERIAL PRIMARY KEY,
  job_code      TEXT NOT NULL UNIQUE,
  description   TEXT,
  active        BOOLEAN NOT NULL DEFAULT TRUE,
  created_at    TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TYPE hr_request_type AS ENUM ('new_hire','transfer','termination');
CREATE TYPE hr_request_status AS ENUM ('submitted','in_progress','completed','cancelled');

CREATE TABLE IF NOT EXISTS hr_requests (
  request_id        BIGSERIAL PRIMARY KEY,
  request_type      hr_request_type NOT NULL,
  status            hr_request_status NOT NULL DEFAULT 'submitted',

  -- employee fields (v1: store snapshot as submitted)
  first_name        TEXT NOT NULL,
  last_name         TEXT NOT NULL,
  badge_number      TEXT,
  start_or_effective_date DATE,
  department        TEXT,
  title             TEXT,

  -- metadata
  submitted_by      TEXT NOT NULL,          -- AD username from session
  submitted_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
  notes             TEXT,

  -- optional: later link to canonical person_id when you build identity layer
  person_id         BIGINT NULL
);

CREATE TABLE IF NOT EXISTS hr_request_jobcodes (
  request_id   BIGINT NOT NULL REFERENCES hr_requests(request_id) ON DELETE CASCADE,
  job_code_id  BIGINT NOT NULL REFERENCES job_codes(job_code_id) ON DELETE RESTRICT,
  sort_order   SMALLINT NOT NULL DEFAULT 1,
  PRIMARY KEY (request_id, job_code_id)
);

-- Optional: track expected systems at time of request.
-- (You can fill this later based on your job code access matrix.)
CREATE TABLE IF NOT EXISTS hr_request_systems (
  request_id   BIGINT NOT NULL REFERENCES hr_requests(request_id) ON DELETE CASCADE,
  system_name  TEXT NOT NULL,
  action       TEXT NOT NULL CHECK (action IN ('add','remove')),
  PRIMARY KEY (request_id, system_name, action)
);

-- Minimal audit log (optional but recommended)
CREATE TABLE IF NOT EXISTS audit_log (
  audit_id     BIGSERIAL PRIMARY KEY,
  actor        TEXT NOT NULL,
  event_type   TEXT NOT NULL,
  occurred_at  TIMESTAMPTZ NOT NULL DEFAULT now(),
  entity_type  TEXT,
  entity_id    TEXT,
  details      JSONB NOT NULL DEFAULT '{}'::jsonb
);

CREATE INDEX IF NOT EXISTS idx_hr_requests_status ON hr_requests(status);
CREATE INDEX IF NOT EXISTS idx_hr_requests_submitted_at ON hr_requests(submitted_at);
